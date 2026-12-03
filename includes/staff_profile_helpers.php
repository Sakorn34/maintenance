<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * โปรไฟล์พนักงาน (หน้า staff_profiles ในตั้งค่าระบบหลังบ้าน) — ชื่อ-นามสกุล / ชื่อเล่น ไทย-อังกฤษ + รูปลายเซ็น
 * ผูกกับตาราง employee เดิมด้วย emp_id (emp_name = ชื่อที่ระบบบันทึกเป็นผู้ทำรายการทุกหน้า เช่น Max)
 *
 * ตาราง cl_staff_profile (สร้างเองเมื่อใช้ครั้งแรก) — ลายเซ็นเก็บเป็น PNG ในฐาน (MEDIUMBLOB)
 * ไม่ต้องซิงก์ไฟล์ระหว่างเครื่อง และสำรองไปพร้อมฐานข้อมูล
 * รูปลายเซ็นเปิดดูได้เฉพาะหลังปลดล็อกหน้าตั้งค่า (staff_profiles?sign=) — ลายเซ็นเป็นข้อมูลอ่อนไหว
 */

if (!defined('MN_STAFF_SIGN_MAX_BYTES')) { define('MN_STAFF_SIGN_MAX_BYTES', 400 * 1024); }

if (!function_exists('mn_staff_ensure')) {
    function mn_staff_ensure($connect)
    {
        static $done = false;
        if ($done) { return; }
        $done = true;
        @mysqli_query($connect, 'CREATE TABLE IF NOT EXISTS `cl_staff_profile` ('
            . '`sp_emp_id` INT NOT NULL,'
            . '`sp_name_th` VARCHAR(150) NOT NULL DEFAULT \'\','
            . '`sp_name_en` VARCHAR(150) NOT NULL DEFAULT \'\','
            . '`sp_nick_th` VARCHAR(50) NOT NULL DEFAULT \'\','
            . '`sp_nick_en` VARCHAR(50) NOT NULL DEFAULT \'\','
            . '`sp_department` VARCHAR(32) NOT NULL DEFAULT \'\','
            . '`sp_role` VARCHAR(32) NOT NULL DEFAULT \'\','
            . '`sp_sign` MEDIUMBLOB NULL,'
            . '`sp_sign_at` DATETIME NULL,'
            . '`sp_updated_at` DATETIME NULL,'
            . '`sp_updated_by` VARCHAR(100) NOT NULL DEFAULT \'\','
            . 'PRIMARY KEY (`sp_emp_id`)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $col = function ($name) use ($connect) {
            $st = mysqli_prepare($connect,
                'SELECT COUNT(*) AS n FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
            );
            if (!$st) { return false; }
            $tbl = 'cl_staff_profile';
            mysqli_stmt_bind_param($st, 'ss', $tbl, $name);
            mysqli_stmt_execute($st);
            $res = mysqli_stmt_get_result($st);
            $row = $res ? mysqli_fetch_assoc($res) : null;
            mysqli_stmt_close($st);
            return $row && (int) $row['n'] > 0;
        };
        if (!$col('sp_department')) {
            @mysqli_query($connect, 'ALTER TABLE `cl_staff_profile` ADD COLUMN `sp_department` VARCHAR(32) NOT NULL DEFAULT \'\' AFTER `sp_nick_en`');
        }
        if (!$col('sp_role')) {
            @mysqli_query($connect, 'ALTER TABLE `cl_staff_profile` ADD COLUMN `sp_role` VARCHAR(32) NOT NULL DEFAULT \'\' AFTER `sp_department`');
        }
    }
}

/**
 * แผนก / บทบาทที่เลือกได้ในโปรไฟล์พนักงาน (คีย์เก็บใน sp_department, sp_role)
 *
 * @return array<string, string>
 */
if (!function_exists('mn_staff_departments')) {
    function mn_staff_departments()
    {
        return array(
            'accounting'  => 'Accounting Officer',
            'technician'  => 'Technician',
            'it_support'  => 'IT Support',
        );
    }
}

/** @return array<string, string> */
if (!function_exists('mn_staff_roles')) {
    function mn_staff_roles()
    {
        return array(
            'manager' => 'Manager',
            'admin'   => 'Admin',
            'user'    => 'User',
        );
    }
}

/**
 * คืนป้ายแผนกจากคีย์ — คีย์ไม่ถูกต้อง = ''
 */
if (!function_exists('mn_staff_department_label')) {
    function mn_staff_department_label($key)
    {
        $key = trim((string) $key);
        $map = mn_staff_departments();
        return isset($map[$key]) ? $map[$key] : '';
    }
}

/** @return string */
if (!function_exists('mn_staff_role_label')) {
    function mn_staff_role_label($key)
    {
        $key = trim((string) $key);
        $map = mn_staff_roles();
        return isset($map[$key]) ? $map[$key] : '';
    }
}

/** ข้อความสั้นตัดช่องว่างซ้ำ */
if (!function_exists('mn_staff_txt')) {
    function mn_staff_txt($v, $max)
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $v)), 0, $max, 'UTF-8');
    }
}

/**
 * รายชื่อพนักงานทั้งหมด + โปรไฟล์ (ถ้ามี) เรียงตามชื่อ
 * @return array<int, array{emp_id:int, emp_name:string, emp_position:string, name_th:string, name_en:string, nick_th:string, nick_en:string, has_sign:bool, sign_at:string, updated_at:string, updated_by:string, missing:int}>
 */
if (!function_exists('mn_staff_list')) {
    function mn_staff_list($connect)
    {
        mn_staff_ensure($connect);
        $out = array();
        $res = mysqli_query($connect, 'SELECT e.emp_id, e.emp_name, e.emp_position, p.sp_name_th, p.sp_name_en, p.sp_nick_th, p.sp_nick_en,'
            . ' p.sp_department, p.sp_role,'
            . ' (p.sp_sign IS NOT NULL AND LENGTH(p.sp_sign) > 0) AS has_sign, p.sp_sign_at, p.sp_updated_at, p.sp_updated_by'
            . ' FROM employee e LEFT JOIN cl_staff_profile p ON p.sp_emp_id = e.emp_id ORDER BY e.emp_name');
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $row = mn_staff_row($r);
            $out[] = $row;
        }
        return $out;
    }
}

if (!function_exists('mn_staff_row')) {
    function mn_staff_row(array $r)
    {
        $tx = function ($k) use ($r) {
            $v = isset($r[$k]) ? (string) $r[$k] : '';
            return function_exists('maintenance_flow_db_text_to_utf8') ? trim(maintenance_flow_db_text_to_utf8($v)) : trim($v);
        };
        $row = array(
            'emp_id' => (int) $r['emp_id'],
            'emp_name' => $tx('emp_name'),
            'emp_position' => $tx('emp_position'),
            'name_th' => $tx('sp_name_th'),
            'name_en' => $tx('sp_name_en'),
            'nick_th' => $tx('sp_nick_th'),
            'nick_en' => $tx('sp_nick_en'),
            'department' => $tx('sp_department'),
            'role' => $tx('sp_role'),
            'department_label' => mn_staff_department_label($tx('sp_department')),
            'role_label' => mn_staff_role_label($tx('sp_role')),
            'has_sign' => !empty($r['has_sign']),
            'sign_at' => $tx('sp_sign_at'),
            'updated_at' => $tx('sp_updated_at'),
            'updated_by' => $tx('sp_updated_by'),
        );
        $missing = 0;
        foreach (array('name_th', 'name_en', 'nick_th', 'nick_en') as $k) { if ($row[$k] === '') { $missing++; } }
        if ($row['department'] === '') { $missing++; }
        if ($row['role'] === '') { $missing++; }
        if (!$row['has_sign']) { $missing++; }
        $row['missing'] = $missing;
        return $row;
    }
}

/**
 * ลำดับเรียงบทบาทในรายชื่อ — Manager ก่อน Admin ก่อน User
 *
 * @param string $role_key คีย์ sp_role
 * @return int
 */
if (!function_exists('mn_staff_role_sort_rank')) {
    function mn_staff_role_sort_rank($role_key)
    {
        $role_key = trim((string) $role_key);
        $order = array('manager' => 0, 'admin' => 1, 'user' => 2);

        return isset($order[$role_key]) ? $order[$role_key] : 99;
    }
}

/**
 * จัดรายชื่อเป็นคอลัมน์ตามแผนก — ภายในคอลัมน์เรียงบทบาท Manager → Admin → User → ยังไม่ตั้ง แล้วตามชื่อ
 *
 * @param array<int, array<string, mixed>> $rows ผลจาก mn_staff_list
 * @return array<int, array{key: string, label: string, rows: array<int, array<string, mixed>>}>
 */
if (!function_exists('mn_staff_list_grouped_by_department')) {
    function mn_staff_list_grouped_by_department(array $rows)
    {
        $columns = array();
        foreach (mn_staff_departments() as $key => $label) {
            $columns[$key] = array('key' => $key, 'label' => $label, 'rows' => array());
        }
        $columns[''] = array('key' => '', 'label' => 'ยังไม่กำหนดแผนก', 'rows' => array());
        foreach ($rows as $r) {
            $d = isset($r['department']) ? trim((string) $r['department']) : '';
            if ($d === '' || !isset($columns[$d])) {
                $columns['']['rows'][] = $r;
            } else {
                $columns[$d]['rows'][] = $r;
            }
        }
        foreach ($columns as &$col) {
            usort($col['rows'], function ($a, $b) {
                $ra = mn_staff_role_sort_rank(isset($a['role']) ? $a['role'] : '');
                $rb = mn_staff_role_sort_rank(isset($b['role']) ? $b['role'] : '');
                if ($ra !== $rb) {
                    return $ra - $rb;
                }

                return strcasecmp(
                    isset($a['emp_name']) ? (string) $a['emp_name'] : '',
                    isset($b['emp_name']) ? (string) $b['emp_name'] : ''
                );
            });
        }
        unset($col);
        $out = array();
        foreach (mn_staff_departments() as $key => $label) {
            $out[] = $columns[$key];
        }
        $out[] = $columns[''];

        return $out;
    }
}

/** พนักงาน 1 คน (null = ไม่มีใน employee) */
if (!function_exists('mn_staff_get')) {
    function mn_staff_get($connect, $emp_id)
    {
        mn_staff_ensure($connect);
        $emp_id = (int) $emp_id;
        $st = mysqli_prepare($connect, 'SELECT e.emp_id, e.emp_name, e.emp_position, p.sp_name_th, p.sp_name_en, p.sp_nick_th, p.sp_nick_en,'
            . ' p.sp_department, p.sp_role,'
            . ' (p.sp_sign IS NOT NULL AND LENGTH(p.sp_sign) > 0) AS has_sign, p.sp_sign_at, p.sp_updated_at, p.sp_updated_by'
            . ' FROM employee e LEFT JOIN cl_staff_profile p ON p.sp_emp_id = e.emp_id WHERE e.emp_id = ? LIMIT 1');
        if (!$st) { return null; }
        mysqli_stmt_bind_param($st, 'i', $emp_id);
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        $r = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($st);
        return $r ? mn_staff_row($r) : null;
    }
}

/** โปรไฟล์จากชื่อผู้ทำรายการ (emp_name เช่น Max) — ใช้ต่อในเอกสาร/ลายเซ็น */
if (!function_exists('mn_staff_by_name')) {
    function mn_staff_by_name($connect, $emp_name)
    {
        mn_staff_ensure($connect);
        $emp_name = trim((string) $emp_name);
        if ($emp_name === '') { return null; }
        $st = mysqli_prepare($connect, 'SELECT emp_id FROM employee WHERE emp_name = ? LIMIT 1');
        if (!$st) { return null; }
        mysqli_stmt_bind_param($st, 's', $emp_name);
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        $r = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($st);
        return $r ? mn_staff_get($connect, (int) $r['emp_id']) : null;
    }
}

/**
 * ชื่อจริงไม่เอานามสกุล (ตัดคำนำหน้า นาย/นาง/นางสาว/น.ส./Mr./Ms. ออก) — ใช้บนเอกสาร เช่น ผู้ประเมินในใบประเมิน
 * $lang = 'th' | 'en' ไม่มีชื่อภาษานั้น = ''
 */
if (!function_exists('mn_staff_first_name')) {
    function mn_staff_first_name($profile, $lang = 'th')
    {
        if (!is_array($profile)) { return ''; }
        $full = trim((string) ($lang === 'en' ? $profile['name_en'] : $profile['name_th']));
        $full = preg_replace('/^(นางสาว|นาง|นาย|น\.ส\.|ว่าที่\s*ร\.?ต\.?|Mr\.?|Mrs\.?|Ms\.?|Miss)\s*/iu', '', $full);
        $parts = preg_split('/\s+/u', trim($full));
        return $parts && $parts[0] !== '' ? $parts[0] : '';
    }
}

/**
 * ชื่อที่ใช้บนใบประเมิน/PDF: ชื่อจริงภาษาไทย (ไม่รวมนามสกุล) หรือชื่อเล่นไทย ถ้ายังไม่กรอกชื่อ-นามสกุลไทย
 */
if (!function_exists('mn_staff_pdf_given_name')) {
    function mn_staff_pdf_given_name($profile)
    {
        if (!is_array($profile)) { return ''; }
        $first = mn_staff_first_name($profile, 'th');
        if ($first !== '') { return $first; }
        $nick = trim((string) (isset($profile['nick_th']) ? $profile['nick_th'] : ''));
        return $nick !== '' ? $nick : '';
    }
}

/**
 * ชื่อผู้ประเมินสำหรับเอกสารจากชื่อผู้ทำรายการในระบบ (emp_name)
 */
if (!function_exists('mn_staff_pdf_name_by_login')) {
    function mn_staff_pdf_name_by_login($connect, $emp_name)
    {
        $p = mn_staff_by_name($connect, $emp_name);
        return $p ? mn_staff_pdf_given_name($p) : '';
    }
}

/**
 * ข้อมูลผู้ลงชื่อบนเอกสาร จากชื่อผู้ทำรายการ (emp_name) → array('first' => ชื่อจริงไทย หรือ '', 'sign' => data URL PNG หรือ '')
 * ไม่มีโปรไฟล์ = ค่าว่างทั้งคู่ (เอกสารใช้ชื่อในระบบเหมือนเดิม)
 */
if (!function_exists('mn_staff_signer')) {
    function mn_staff_signer($connect, $emp_name)
    {
        $p = mn_staff_by_name($connect, $emp_name);
        if (!$p) { return array('first' => '', 'sign' => ''); }
        $bin = $p['has_sign'] ? mn_staff_sign($connect, $p['emp_id']) : '';
        return array('first' => mn_staff_pdf_given_name($p), 'sign' => $bin !== '' ? 'data:image/png;base64,' . base64_encode($bin) : '');
    }
}

/** ตรวจรูปลายเซ็นจาก data URL (PNG จากหน้าเว็บ) → array(binary|null, error) */
if (!function_exists('mn_staff_parse_sign')) {
    function mn_staff_parse_sign($data_url)
    {
        $data_url = trim((string) $data_url);
        if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $data_url, $m)) {
            return array(null, 'รูปลายเซ็นไม่ถูกต้อง ลองเลือกรูปใหม่');
        }
        $bin = base64_decode($m[1], true);
        if ($bin === false || $bin === '') { return array(null, 'รูปลายเซ็นไม่ถูกต้อง ลองเลือกรูปใหม่'); }
        if (strlen($bin) > MN_STAFF_SIGN_MAX_BYTES) { return array(null, 'รูปลายเซ็นใหญ่เกินไป'); }
        $info = @getimagesizefromstring($bin);
        if (!$info || (int) $info[2] !== IMAGETYPE_PNG || $info[0] < 20 || $info[1] < 10 || $info[0] > 1500 || $info[1] > 800) {
            return array(null, 'รูปลายเซ็นไม่ถูกต้อง ลองเลือกรูปใหม่');
        }
        return array($bin, '');
    }
}

/**
 * บันทึกโปรไฟล์ — $sign: null = ไม่เปลี่ยนลายเซ็น | '' = ลบ | binary PNG = เปลี่ยน
 * @return array(bool ok, string error)
 */
if (!function_exists('mn_staff_save')) {
    function mn_staff_save($connect, $emp_id, array $in, $sign, $by)
    {
        mn_staff_ensure($connect);
        $emp_id = (int) $emp_id;
        if (!mn_staff_get($connect, $emp_id)) { return array(false, 'ไม่พบพนักงานคนนี้'); }
        $name_th = mn_staff_txt(isset($in['name_th']) ? $in['name_th'] : '', 150);
        $name_en = mn_staff_txt(isset($in['name_en']) ? $in['name_en'] : '', 150);
        $nick_th = mn_staff_txt(isset($in['nick_th']) ? $in['nick_th'] : '', 50);
        $nick_en = mn_staff_txt(isset($in['nick_en']) ? $in['nick_en'] : '', 50);
        if ($name_en !== '' && preg_match('/[\x{0E00}-\x{0E7F}]/u', $name_en)) { return array(false, 'ชื่อ-นามสกุล (อังกฤษ) มีตัวอักษรไทยปนอยู่'); }
        if ($nick_en !== '' && preg_match('/[\x{0E00}-\x{0E7F}]/u', $nick_en)) { return array(false, 'ชื่อเล่น (อังกฤษ) มีตัวอักษรไทยปนอยู่'); }
        $dept = trim((string) (isset($in['department']) ? $in['department'] : ''));
        $role = trim((string) (isset($in['role']) ? $in['role'] : ''));
        if ($dept !== '' && !isset(mn_staff_departments()[$dept])) { return array(false, 'เลือกแผนกไม่ถูกต้อง'); }
        if ($role !== '' && !isset(mn_staff_roles()[$role])) { return array(false, 'เลือกบทบาทไม่ถูกต้อง'); }
        $by = mn_staff_txt($by, 100);
        $now = date('Y-m-d H:i:s');

        $st = mysqli_prepare($connect, 'INSERT INTO cl_staff_profile (sp_emp_id, sp_name_th, sp_name_en, sp_nick_th, sp_nick_en, sp_department, sp_role, sp_updated_at, sp_updated_by)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE sp_name_th = VALUES(sp_name_th), sp_name_en = VALUES(sp_name_en),'
            . ' sp_nick_th = VALUES(sp_nick_th), sp_nick_en = VALUES(sp_nick_en), sp_department = VALUES(sp_department), sp_role = VALUES(sp_role),'
            . ' sp_updated_at = VALUES(sp_updated_at), sp_updated_by = VALUES(sp_updated_by)');
        if (!$st) { return array(false, 'บันทึกไม่สำเร็จ'); }
        mysqli_stmt_bind_param($st, 'issssssss', $emp_id, $name_th, $name_en, $nick_th, $nick_en, $dept, $role, $now, $by);
        $ok = mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        if (!$ok) { return array(false, 'บันทึกไม่สำเร็จ'); }

        if ($sign !== null) {
            if ($sign === '') {
                $st = mysqli_prepare($connect, 'UPDATE cl_staff_profile SET sp_sign = NULL, sp_sign_at = NULL WHERE sp_emp_id = ? LIMIT 1');
                mysqli_stmt_bind_param($st, 'i', $emp_id);
            } else {
                $st = mysqli_prepare($connect, 'UPDATE cl_staff_profile SET sp_sign = ?, sp_sign_at = ? WHERE sp_emp_id = ? LIMIT 1');
                $null = null;
                mysqli_stmt_bind_param($st, 'bsi', $null, $now, $emp_id);
                mysqli_stmt_send_long_data($st, 0, $sign);
            }
            $ok = $st && mysqli_stmt_execute($st);
            if ($st) { mysqli_stmt_close($st); }
            if (!$ok) { return array(false, 'บันทึกลายเซ็นไม่สำเร็จ'); }
        }
        if (function_exists('maintenance_activity_log_write')) {
            maintenance_activity_log_write($connect, 'staff_profile_save', array('entity_type' => 'employee', 'entity_id' => (string) $emp_id,
                'payload' => array('sign' => $sign === null ? 'same' : ($sign === '' ? 'removed' : 'changed'))));
        }
        return array(true, '');
    }
}

/**
 * แผนที่ชื่อผู้ทำรายการในระบบ (employee.emp_name) → ชื่อเล่นอังกฤษสำหรับแสดงบนหน้าเว็บ
 * โหลดครั้งเดียวต่อ request ผ่าน mn_staff_display_map_load — ใบประเมิน PDF ยังใช้ mn_staff_signer / ชื่อจริงไทย
 */
if (!function_exists('mn_staff_display_map_ref')) {
    function &mn_staff_display_map_ref()
    {
        static $map = null;

        return $map;
    }
}

/**
 * โหลดแผนที่แสดงผลจาก cl_staff_profile (nick_en) — ไม่มี nick_en = ใช้ emp_name เดิม
 *
 * @return void
 */
if (!function_exists('mn_staff_display_map_load')) {
    function mn_staff_display_map_load($connect)
    {
        $map = &mn_staff_display_map_ref();
        if ($map !== null) {
            return;
        }
        $map = array();
        foreach (mn_staff_list($connect) as $row) {
            $key = mb_strtolower(trim((string) $row['emp_name']), 'UTF-8');
            if ($key === '') {
                continue;
            }
            $nick = trim((string) $row['nick_en']);
            $map[$key] = $nick !== '' ? $nick : trim((string) $row['emp_name']);
        }
    }
}

/**
 * ชื่อผู้บันทึกสำหรับแสดงบน UI (nick_en) — ไม่แปลงค่าที่บันทึกลงฐานข้อมูล
 *
 * @param string      $emp_name ชื่อในระบบตอนบันทึก (เช่น Mook)
 * @param mysqli|null $connect  ส่งเมื่อยังไม่เคยโหลดแผนที่ใน request นี้
 * @return string
 */
if (!function_exists('mn_staff_display_name')) {
    function mn_staff_display_name($emp_name, $connect = null)
    {
        if ($connect !== null) {
            mn_staff_display_map_load($connect);
        }
        $raw = trim((string) $emp_name);
        if ($raw === '' || $raw === '-') {
            return $raw;
        }
        if (function_exists('maintenance_flow_db_text_to_utf8')) {
            $raw = trim(maintenance_flow_db_text_to_utf8($raw));
        }
        $map = mn_staff_display_map_ref();
        if (!is_array($map) || $map === array()) {
            return $raw;
        }
        $key = mb_strtolower($raw, 'UTF-8');
        if (isset($map[$key])) {
            return (string) $map[$key];
        }

        return $raw;
    }
}

/**
 * แปลงชื่อในข้อความที่มีคำนำหน้า (เช่น "รับเข้า Max") — แมปเฉพาะส่วนชื่อ
 *
 * @param string $text
 * @return string
 */
if (!function_exists('mn_staff_display_name_loose')) {
    function mn_staff_display_name_loose($text)
    {
        $text = trim((string) $text);
        if ($text === '') {
            return '';
        }
        if (preg_match('/^(รับเข้า\s+)(.+)$/u', $text, $m)) {
            return $m[1] . mn_staff_display_name($m[2]);
        }

        return mn_staff_display_name($text);
    }
}

// ────────────────────────────────────────────────────────────────────────────────
// บทบาทของผู้ล็อกอิน (Admin / Manager สำหรับปิดใบงานทันที)
// ────────────────────────────────────────────────────────────────────────────────

/**
 * หา emp_id ของผู้ล็อกอินจาก session (login_name) หรือชื่อผู้บันทึกบน dev
 *
 * @return int 0 = ไม่พบ
 */
if (!function_exists('mn_staff_resolve_login_emp_id')) {
    function mn_staff_resolve_login_emp_id($connect)
    {
        if (!($connect instanceof mysqli)) {
            return 0;
        }
        require_once __DIR__ . '/session_profile.php';
        require_once __DIR__ . '/../config/app_environment.php';
        if (function_exists('maintenance_new_auth_bootstrap')) {
            maintenance_new_auth_bootstrap();
        }
        $token = function_exists('maintenance_new_profile_login_name') ? maintenance_new_profile_login_name() : null;
        $token = ($token !== null && trim((string) $token) !== '') ? trim((string) $token) : '';
        if ($token === '' && function_exists('maintenance_new_app_env_is_production') && !maintenance_new_app_env_is_production()) {
            require_once __DIR__ . '/bootstrap_logistic_recorder.php';
            $devName = trim((string) maintenance_logistic_recorder_resolve_staff_name($connect));
            if ($devName !== '') {
                $st = mysqli_prepare($connect, 'SELECT emp_id FROM employee WHERE TRIM(emp_name) = TRIM(?) LIMIT 1');
                if ($st) {
                    mysqli_stmt_bind_param($st, 's', $devName);
                    mysqli_stmt_execute($st);
                    $res = mysqli_stmt_get_result($st);
                    $row = $res ? mysqli_fetch_assoc($res) : null;
                    mysqli_stmt_close($st);
                    if ($row && (int) $row['emp_id'] > 0) {
                        return (int) $row['emp_id'];
                    }
                }
            }
        }
        if ($token === '') {
            return 0;
        }
        $st = mysqli_prepare($connect,
            'SELECT emp_id FROM employee WHERE TRIM(emp_name) = TRIM(?)'
            . ' OR (emp_password IS NOT NULL AND TRIM(emp_password) <> \'\' AND TRIM(emp_password) = TRIM(?)) LIMIT 1');
        if (!$st) {
            return 0;
        }
        mysqli_stmt_bind_param($st, 'ss', $token, $token);
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($st);

        return $row && (int) $row['emp_id'] > 0 ? (int) $row['emp_id'] : 0;
    }
}

/**
 * คีย์บทบาท (admin|manager|user) ของผู้ล็อกอินจาก cl_staff_profile — ว่าง = ไม่มี / ยังไม่ตั้ง
 *
 * @return string
 */
if (!function_exists('mn_staff_session_role_key')) {
    function mn_staff_session_role_key($connect)
    {
        $emp_id = mn_staff_resolve_login_emp_id($connect);
        if ($emp_id < 1) {
            return '';
        }
        mn_staff_ensure($connect);
        $st = mysqli_prepare($connect, 'SELECT sp_role FROM cl_staff_profile WHERE sp_emp_id = ? LIMIT 1');
        if (!$st) {
            return '';
        }
        mysqli_stmt_bind_param($st, 'i', $emp_id);
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($st);
        $role = $row ? trim((string) $row['sp_role']) : '';
        $allowed = mn_staff_roles();

        return isset($allowed[$role]) ? $role : '';
    }
}

/**
 * ผู้ล็อกอินเป็นบทบาท Admin หรือ Manager — ใช้แสดงปุ่มปิดใบงานทันทีบน detail_job
 *
 * @return bool
 */
if (!function_exists('mn_staff_may_force_close_job')) {
    function mn_staff_may_force_close_job($connect)
    {
        $role = mn_staff_session_role_key($connect);

        return $role === 'admin' || $role === 'manager';
    }
}

/** รูปลายเซ็น (PNG binary) หรือ '' */
if (!function_exists('mn_staff_sign')) {
    function mn_staff_sign($connect, $emp_id)
    {
        mn_staff_ensure($connect);
        $emp_id = (int) $emp_id;
        $st = mysqli_prepare($connect, 'SELECT sp_sign FROM cl_staff_profile WHERE sp_emp_id = ? LIMIT 1');
        if (!$st) { return ''; }
        mysqli_stmt_bind_param($st, 'i', $emp_id);
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        $r = $res ? mysqli_fetch_row($res) : null;
        mysqli_stmt_close($st);
        return $r && $r[0] !== null ? (string) $r[0] : '';
    }
}
