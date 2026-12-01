<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * ซิงก์รายชื่อพนักงานจากฐานหลัก (bitlogin / ระบบเช่า) เข้าตาราง `employee` ของ maintenance
 * — ใช้ในหน้า staff_profiles ปุ่ม「ซิงก์รายชื่อพนักงาน」
 *
 * แหล่งค่าเริ่มต้น: ตาราง `tbl_employee` ในฐาน `biton_leasing` (อ่านผ่านบล็อก `customer_mysql` ใน env.local.php
 *   เหมือนการค้นหาลูกค้า — บน server มักเป็นฐานเดียวกับ bitlogin)
 *
 * กฎ:
 * - เพิ่มพนักงานใหม่ + อัปเดตชื่อ / ตำแหน่ง / รหัสล็อกอิน (emp_password) ของคนเดิม
 * - ไม่ลบแถวใน employee (โปรไฟล์ cl_staff_profile ยังผูก emp_id เดิม)
 * - ซิงก์เฉพาะคนที่ emp_status = active (หรือว่าง)
 *
 * ตัวอย่าง: list($ok, $msg, $stat) = mn_employee_sync_pull($connect);
 */

// ────────────────────────────────────────────────────────────────────────────────
// ค่าคงที่
// ────────────────────────────────────────────────────────────────────────────────

if (!defined('MN_EMP_SYNC_TABLE')) {
    define('MN_EMP_SYNC_TABLE', 'tbl_employee');
}
if (!defined('MN_EMP_SYNC_DB_KEY')) {
    define('MN_EMP_SYNC_DB_KEY', 'customer_mysql');
}
if (!defined('MN_EMP_SYNC_DEFAULT_DB')) {
    define('MN_EMP_SYNC_DEFAULT_DB', 'biton_leasing');
}

// ────────────────────────────────────────────────────────────────────────────────
// helpers
// ────────────────────────────────────────────────────────────────────────────────

/**
 * Purpose:
 * ขยายคอลัมน์ emp_password ใน maintenance.employee ให้รองรับรหัสล็อกอินแบบ bitlogin (ยาวกว่า 10 ตัว)
 * เรียกครั้งเดียวต่อ request (idempotent)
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
 * ตรวจว่าอ่านตารางแหล่งได้หรือไม่ — ใช้แสดงปุ่มซิงก์ / ข้อความช่วยเหลือ
 *
 * Return value:
 * - array{ok:bool, label:string, note:string} label = ชื่อฐานที่ใช้จริง
 */
if (!function_exists('mn_employee_sync_status')) {
    function mn_employee_sync_status($connect)
    {
        if (!function_exists('mn_bds_db')) {
            require_once __DIR__ . '/buy_date_suggest_helpers.php';
        }
        list($db, $prefix) = mn_bds_db($connect, MN_EMP_SYNC_DB_KEY, MN_EMP_SYNC_DEFAULT_DB);
        $table = MN_EMP_SYNC_TABLE;
        $local = function_exists('maintenance_new_env_local_config') ? maintenance_new_env_local_config() : array();
        $dbName = MN_EMP_SYNC_DEFAULT_DB;
        if (isset($local[MN_EMP_SYNC_DB_KEY]['name']) && trim((string) $local[MN_EMP_SYNC_DB_KEY]['name']) !== '') {
            $dbName = (string) $local[MN_EMP_SYNC_DB_KEY]['name'];
        }
        if (!$db) {
            return array(
                'ok' => false,
                'label' => $dbName,
                'note' => 'เชื่อมฐานแหล่งไม่ได้ ตรวจบล็อก ' . MN_EMP_SYNC_DB_KEY . ' ใน env.local.php',
            );
        }
        $chk = @mysqli_query($db, 'SELECT 1 FROM ' . $prefix . '`' . $table . '` LIMIT 1');
        if (!$chk) {
            return array(
                'ok' => false,
                'label' => $dbName,
                'note' => 'อ่านตาราง ' . $table . ' ไม่ได้ (สิทธิ์หรือไม่มีตาราง)',
            );
        }
        mysqli_free_result($chk);

        return array('ok' => true, 'label' => $dbName, 'note' => '');
    }
}

/**
 * Purpose:
 * หา emp_id ใน maintenance.employee ที่ตรงกับแถวแหล่ง — จับคู่ตาม emp_password ก่อน แล้ว emp_name
 *
 * Parameters สำคัญ:
 * - $src: แถวจาก tbl_employee
 *
 * Return value:
 * - int emp_id หรือ 0 เมื่อไม่พบ
 */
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

/**
 * Purpose:
 * ดึงรายชื่อจาก tbl_employee แล้ว merge เข้า maintenance.employee
 *
 * Return value:
 * - array{0:bool,1:string,2:array|null} [สำเร็จ, ข้อความ, สถิติ added/updated/skipped_source]
 */
if (!function_exists('mn_employee_sync_pull')) {
    function mn_employee_sync_pull($connect)
    {
        if (!function_exists('mn_bds_db')) {
            require_once __DIR__ . '/buy_date_suggest_helpers.php';
        }
        mn_employee_sync_ensure_local($connect);
        $stat = mn_employee_sync_status($connect);
        if (!$stat['ok']) {
            return array(false, $stat['note'], null);
        }
        list($db, $prefix) = mn_bds_db($connect, MN_EMP_SYNC_DB_KEY, MN_EMP_SYNC_DEFAULT_DB);
        $table = MN_EMP_SYNC_TABLE;
        $sql = 'SELECT emp_id, emp_name, emp_position, emp_password, emp_status FROM ' . $prefix . '`' . $table . '`'
            . " WHERE emp_name IS NOT NULL AND TRIM(emp_name) <> '' ORDER BY emp_name";
        $res = mysqli_query($db, $sql);
        if ($res === false) {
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
            if ($res) {
                mysqli_free_result($res);
            }

            return array(false, 'เตรียมคำสั่งฐานข้อมูลไม่ได้', null);
        }
        while ($row = mysqli_fetch_assoc($res)) {
            $status = strtolower(trim((string) (isset($row['emp_status']) ? $row['emp_status'] : '')));
            if ($status !== '' && $status !== 'active') {
                $skipped++;
                continue;
            }
            $name = function_exists('mn_staff_txt') ? mn_staff_txt($row['emp_name'], 50) : mb_substr(trim((string) $row['emp_name']), 0, 50, 'UTF-8');
            $pos = function_exists('mn_staff_txt') ? mn_staff_txt(isset($row['emp_position']) ? $row['emp_position'] : '', 20) : mb_substr(trim((string) $row['emp_position']), 0, 20, 'UTF-8');
            $pass = trim((string) (isset($row['emp_password']) ? $row['emp_password'] : ''));
            if ($pass === '') {
                $passVal = null;
            } else {
                $passVal = function_exists('mn_staff_txt') ? mn_staff_txt($pass, 100) : mb_substr($pass, 0, 100, 'UTF-8');
            }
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
        $msg = sprintf(
            'ซิงก์จาก %s.%s แล้ว — เพิ่ม %d คน อัปเดต %d คน%s',
            $stat['label'],
            $table,
            $added,
            $updated,
            $skipped > 0 ? ' (ข้ามสถานะไม่ active ' . $skipped . ' คน)' : ''
        );

        return array(true, $msg, array('added' => $added, 'updated' => $updated, 'skipped' => $skipped));
    }
}