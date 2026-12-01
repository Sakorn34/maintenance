<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * ซิงก์รายชื่อพนักงานจากฐานหลัก (bitlogin / tbl_employee) เข้าตาราง `employee` ของ maintenance
 * — ใช้ในหน้า staff_profiles ปุ่ม「ซิงก์รายชื่อพนักงาน」
 *
 * แหล่ง (ลำดับลอง):
 * 1) mysqli จาก config/customer_mysql.php (บัญชี biton_leasing — เหมือนค้นหาลูกค้า)
 * 2) บล็อก env `employee_sync_mysql` (ถ้าตารางอยู่คนละฐานกับลูกค้า)
 * 3) อ่านข้ามฐานผ่านการเชื่อมต่อหลัก maintenance (`biton_leasing`.tbl_employee)
 *
 * กฎ merge: เพิ่มคนใหม่ + อัปเดตชื่อ/ตำแหน่ง/รหัสล็อกอิน — ไม่ลบ employee / ไม่แตะ cl_staff_profile
 *
 * ตัวอย่าง: list($ok, $msg, $stat) = mn_employee_sync_pull($connect);
 */

// ────────────────────────────────────────────────────────────────────────────────
// ค่าเริ่มต้น (override ได้ใน env.local ภายใต้คีย์ employee_sync)
// ────────────────────────────────────────────────────────────────────────────────

if (!function_exists('mn_employee_sync_cfg')) {
    /**
     * Purpose:
     * อ่านค่าตั้งซิงก์จาก env.local — คีย์ย่อย table / db_key / default_db
     *
     * Return value:
     * - array คีย์ table, db_key, default_db
     */
    function mn_employee_sync_cfg()
    {
        static $cfg = null;
        if ($cfg !== null) {
            return $cfg;
        }
        $def = array(
            'table' => 'tbl_employee',
            'db_key' => 'employee_sync_mysql',
            'default_db' => 'biton_leasing',
            'tables_try' => array('tbl_employee', 'employee'),
        );
        $local = function_exists('maintenance_new_env_local_config') ? maintenance_new_env_local_config() : array();
        $block = (isset($local['employee_sync']) && is_array($local['employee_sync'])) ? $local['employee_sync'] : array();
        if (isset($block['table']) && trim((string) $block['table']) !== '') {
            $def['table'] = trim((string) $block['table']);
            $def['tables_try'] = array($def['table']);
        }
        if (isset($block['db_key']) && trim((string) $block['db_key']) !== '') {
            $def['db_key'] = trim((string) $block['db_key']);
        }
        if (isset($block['default_db']) && trim((string) $block['default_db']) !== '') {
            $def['default_db'] = trim((string) $block['default_db']);
        }
        $cfg = $def;

        return $cfg;
    }
}

// ────────────────────────────────────────────────────────────────────────────────
// helpers
// ────────────────────────────────────────────────────────────────────────────────

/**
 * Purpose:
 * ขยาย emp_password ใน maintenance.employee ให้รองรับรหัส bitlogin (idempotent)
 */
if (!function_exists('mn_employee_sync_ensure_local')) {
    function mn_employee_sync_ensure_local($connect)
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        @mysqli_query($connect, 'ALTER TABLE `employee` MODIFY `emp_password` VARCHAR(100) NULL DEFAULT NULL');
    }
}

/**
 * Purpose:
 * ตรวจว่าตารางอ่านได้บน connection นี้
 *
 * Return value:
 * - bool
 */
if (!function_exists('mn_employee_sync_table_readable')) {
    function mn_employee_sync_table_readable($db, $table, $prefix)
    {
        if (!($db instanceof mysqli) || !preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            return false;
        }
        $sql = 'SELECT 1 FROM ' . $prefix . '`' . $table . '` LIMIT 1';
        $chk = @mysqli_query($db, $sql);

        return $chk !== false;
    }
}

/**
 * Purpose:
 * เปิดแหล่งข้อมูล + หาชื่อตารางที่อ่านได้ — คืนข้อมูลสำหรับ SELECT รายชื่อ
 *
 * Return value:
 * - array|null [mysqli $db, string $prefix, string $dbLabel, string $table, bool $ownConn]
 *   $ownConn = true เมื่อต้อง mysqli_close หลังใช้ (customer_mysql / employee_sync_mysql)
 */
if (!function_exists('mn_employee_sync_resolve_source')) {
    function mn_employee_sync_resolve_source($connect)
    {
        $cfg = mn_employee_sync_cfg();
        $tables = $cfg['tables_try'];
        $tried = array();

        // 1) customer_mysql (production ใช้บัญชี biton_leasing โดยตรง — ไม่พึ่งข้ามฐาน)
        if (!function_exists('maintenance_new_customer_mysqli_connect')) {
            require_once __DIR__ . '/../config/customer_mysql.php';
        }
        if (function_exists('maintenance_new_customer_mysqli_connect')) {
            $cust = maintenance_new_customer_mysqli_connect();
            if ($cust) {
                $cRow = maintenance_new_customer_mysql_config_row();
                $dbLabel = isset($cRow['name']) ? (string) $cRow['name'] : 'biton_leasing';
                foreach ($tables as $table) {
                    if (mn_employee_sync_table_readable($cust, $table, '')) {
                        return array($cust, '', $dbLabel, $table, true);
                    }
                }
                $tried[] = $dbLabel . ' (customer_mysql): ไม่พบตาราง ' . implode(' / ', $tables);
                mysqli_close($cust);
            } else {
                $tried[] = 'customer_mysql: เชื่อมต่อไม่ได้';
            }
        }

        // 2) employee_sync_mysql ใน env.local
        if (!function_exists('mn_bds_db')) {
            require_once __DIR__ . '/buy_date_suggest_helpers.php';
        }
        $local = function_exists('maintenance_new_env_local_config') ? maintenance_new_env_local_config() : array();
        $syncKey = $cfg['db_key'];
        if (isset($local[$syncKey]['user']) && trim((string) $local[$syncKey]['user']) !== '' && (string) $local[$syncKey]['user'] !== 'CHANGE_ME') {
            list($db, $prefix) = mn_bds_db($connect, $syncKey, $cfg['default_db']);
            $dbName = isset($local[$syncKey]['name']) && trim((string) $local[$syncKey]['name']) !== ''
                ? (string) $local[$syncKey]['name'] : $cfg['default_db'];
            if ($db) {
                foreach ($tables as $table) {
                    if (mn_employee_sync_table_readable($db, $table, $prefix)) {
                        $own = $prefix === '' && $db !== $connect;

                        return array($db, $prefix, $dbName, $table, $own);
                    }
                }
                $tried[] = $dbName . ' (' . $syncKey . '): ไม่พบตาราง';
            } else {
                $tried[] = $syncKey . ': เชื่อมต่อไม่ได้';
            }
        }

        // 3) ข้ามฐานจาก connection หลัก
        list($db, $prefix) = mn_bds_db($connect, 'customer_mysql', $cfg['default_db']);
        $dbName = $cfg['default_db'];
        if (isset($local['customer_mysql']['name']) && trim((string) $local['customer_mysql']['name']) !== '') {
            $dbName = (string) $local['customer_mysql']['name'];
        }
        foreach ($tables as $table) {
            if (mn_employee_sync_table_readable($db, $table, $prefix)) {
                return array($db, $prefix, $dbName, $table, false);
            }
        }
        $tried[] = $dbName . ' (ข้ามฐานจากบัญชี maintenance): ไม่พบตารางหรือไม่มีสิทธิ์ SELECT';

        return null;
    }
}

/**
 * Purpose:
 * ตรวจสถานะแสดงปุ่มซิงก์
 *
 * Return value:
 * - array{ok:bool, label:string, table:string, note:string}
 */
if (!function_exists('mn_employee_sync_status')) {
    function mn_employee_sync_status($connect)
    {
        $src = mn_employee_sync_resolve_source($connect);
        if ($src === null) {
            return array(
                'ok' => false,
                'label' => mn_employee_sync_cfg()['default_db'],
                'table' => mn_employee_sync_cfg()['table'],
                'note' => 'อ่านตารางพนักงานจากแหล่งหลักไม่ได้ — ตรวจว่า customer_mysql ใน config/customer_mysql.php ใช้ค้นหาลูกค้าได้'
                    . ' หรือตั้งบล็อก employee_sync_mysql ใน env.local.php ให้ชี้ฐาน bitlogin',
            );
        }
        if ($src[4]) {
            mysqli_close($src[0]);
        }

        return array(
            'ok' => true,
            'label' => $src[2],
            'table' => $src[3],
            'note' => '',
        );
    }
}

if (!function_exists('mn_employee_sync_match_id')) {
    function mn_employee_sync_match_id($connect, array $src)
    {
        $name = trim((string) (isset($src['emp_name']) ? $src['emp_name'] : ''));
        $pass = trim((string) (isset($src['emp_password']) ? $src['emp_password'] : ''));
        if ($pass !== '') {
            $st = mysqli_prepare($connect, 'SELECT emp_id FROM employee WHERE emp_password IS NOT NULL AND TRIM(emp_password) = TRIM(?) ORDER BY emp_id ASC LIMIT 1');
            if ($st) {
                mysqli_stmt_bind_param($st, 's', $pass);
                mysqli_stmt_execute($st);
                $res = mysqli_stmt_get_result($st);
                $row = $res ? mysqli_fetch_assoc($res) : null;
                if ($res) {
                    mysqli_free_result($res);
                }
                mysqli_stmt_close($st);
                if ($row) {
                    return (int) $row['emp_id'];
                }
            }
        }
        if ($name === '') {
            return 0;
        }
        $st = mysqli_prepare($connect, 'SELECT emp_id FROM employee WHERE TRIM(emp_name) = TRIM(?) ORDER BY emp_id ASC LIMIT 1');
        if (!$st) {
            return 0;
        }
        mysqli_stmt_bind_param($st, 's', $name);
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        if ($res) {
            mysqli_free_result($res);
        }
        mysqli_stmt_close($st);

        return $row ? (int) $row['emp_id'] : 0;
    }
}

if (!function_exists('mn_employee_sync_pull')) {
    function mn_employee_sync_pull($connect)
    {
        mn_employee_sync_ensure_local($connect);
        $statUi = mn_employee_sync_status($connect);
        if (!$statUi['ok']) {
            return array(false, $statUi['note'], null);
        }
        $src = mn_employee_sync_resolve_source($connect);
        if ($src === null) {
            return array(false, $statUi['note'], null);
        }
        list($db, $prefix, $dbLabel, $table, $ownConn) = $src;

        $cols = 'emp_id, emp_name, emp_position, emp_password';
        $statusProbe = @mysqli_query($db, 'SHOW COLUMNS FROM ' . $prefix . '`' . $table . '` LIKE \'emp_status\'');
        if ($statusProbe && mysqli_num_rows($statusProbe) > 0) {
            $cols .= ', emp_status';
        }
        if ($statusProbe) {
            mysqli_free_result($statusProbe);
        }

        $sql = 'SELECT ' . $cols . ' FROM ' . $prefix . '`' . $table . '`'
            . " WHERE emp_name IS NOT NULL AND TRIM(emp_name) <> '' ORDER BY emp_name";
        $res = mysqli_query($db, $sql);
        if ($res === false) {
            if ($ownConn) {
                mysqli_close($db);
            }

            return array(false, 'อ่านรายชื่อจากแหล่งไม่ได้', null);
        }
        $added = 0;
        $updated = 0;
        $skipped = 0;
        $stUp = mysqli_prepare($connect, 'UPDATE employee SET emp_name = ?, emp_position = ? WHERE emp_id = ?');
        $stUpPass = mysqli_prepare($connect, 'UPDATE employee SET emp_name = ?, emp_position = ?, emp_password = ? WHERE emp_id = ?');
        $stIn = mysqli_prepare($connect, 'INSERT INTO employee (emp_name, emp_position, emp_password) VALUES (?, ?, ?)');
        $stInNoPass = mysqli_prepare($connect, 'INSERT INTO employee (emp_name, emp_position) VALUES (?, ?)');
        if (!$stUp || !$stUpPass || !$stIn || !$stInNoPass) {
            mysqli_free_result($res);
            if ($ownConn) {
                mysqli_close($db);
            }

            return array(false, 'เตรียมคำสั่งฐานข้อมูลไม่ได้', null);
        }
        while ($row = mysqli_fetch_assoc($res)) {
            if (isset($row['emp_status'])) {
                $status = strtolower(trim((string) $row['emp_status']));
                if ($status !== '' && $status !== 'active') {
                    $skipped++;
                    continue;
                }
            }
            $name = function_exists('mn_staff_txt') ? mn_staff_txt($row['emp_name'], 50) : mb_substr(trim((string) $row['emp_name']), 0, 50, 'UTF-8');
            $pos = function_exists('mn_staff_txt') ? mn_staff_txt(isset($row['emp_position']) ? $row['emp_position'] : '', 20) : mb_substr(trim((string) $row['emp_position']), 0, 20, 'UTF-8');
            $pass = trim((string) (isset($row['emp_password']) ? $row['emp_password'] : ''));
            $passVal = ($pass === '') ? null : (function_exists('mn_staff_txt') ? mn_staff_txt($pass, 100) : mb_substr($pass, 0, 100, 'UTF-8'));
            $empId = mn_employee_sync_match_id($connect, $row);
            if ($empId > 0) {
                $okRow = false;
                if ($passVal !== null && $passVal !== '') {
                    mysqli_stmt_bind_param($stUpPass, 'sssi', $name, $pos, $passVal, $empId);
                    $okRow = mysqli_stmt_execute($stUpPass);
                } else {
                    mysqli_stmt_bind_param($stUp, 'ssi', $name, $pos, $empId);
                    $okRow = mysqli_stmt_execute($stUp);
                }
                if ($okRow) {
                    $updated++;
                }
            } else {
                $okRow = false;
                if ($passVal !== null && $passVal !== '') {
                    mysqli_stmt_bind_param($stIn, 'sss', $name, $pos, $passVal);
                    $okRow = mysqli_stmt_execute($stIn);
                } else {
                    mysqli_stmt_bind_param($stInNoPass, 'ss', $name, $pos);
                    $okRow = mysqli_stmt_execute($stInNoPass);
                }
                if ($okRow) {
                    $added++;
                }
            }
        }
        mysqli_free_result($res);
        mysqli_stmt_close($stUp);
        mysqli_stmt_close($stUpPass);
        mysqli_stmt_close($stIn);
        mysqli_stmt_close($stInNoPass);
        if ($ownConn) {
            mysqli_close($db);
        }
        $msg = sprintf(
            'ซิงก์จาก %s.%s แล้ว — เพิ่ม %d คน อัปเดต %d คน%s',
            $dbLabel,
            $table,
            $added,
            $updated,
            $skipped > 0 ? ' (ข้ามสถานะไม่ active ' . $skipped . ' คน)' : ''
        );

        return array(true, $msg, array('added' => $added, 'updated' => $updated, 'skipped' => $skipped));
    }
}