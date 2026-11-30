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
            . '`sp_sign` MEDIUMBLOB NULL,'
            . '`sp_sign_at` DATETIME NULL,'
            . '`sp_updated_at` DATETIME NULL,'
            . '`sp_updated_by` VARCHAR(100) NOT NULL DEFAULT \'\','
            . 'PRIMARY KEY (`sp_emp_id`)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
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
            'has_sign' => !empty($r['has_sign']),
            'sign_at' => $tx('sp_sign_at'),
            'updated_at' => $tx('sp_updated_at'),
            'updated_by' => $tx('sp_updated_by'),
        );
        $missing = 0;
        foreach (array('name_th', 'name_en', 'nick_th', 'nick_en') as $k) { if ($row[$k] === '') { $missing++; } }
        if (!$row['has_sign']) { $missing++; }
        $row['missing'] = $missing;
        return $row;
    }
}

/** พนักงาน 1 คน (null = ไม่มีใน employee) */
if (!function_exists('mn_staff_get')) {
    function mn_staff_get($connect, $emp_id)
    {
        mn_staff_ensure($connect);
        $emp_id = (int) $emp_id;
        $st = mysqli_prepare($connect, 'SELECT e.emp_id, e.emp_name, e.emp_position, p.sp_name_th, p.sp_name_en, p.sp_nick_th, p.sp_nick_en,'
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
 * ข้อมูลผู้ลงชื่อบนเอกสาร จากชื่อผู้ทำรายการ (emp_name) → array('first' => ชื่อจริงไทย หรือ '', 'sign' => data URL PNG หรือ '')
 * ไม่มีโปรไฟล์ = ค่าว่างทั้งคู่ (เอกสารใช้ชื่อในระบบเหมือนเดิม)
 */
if (!function_exists('mn_staff_signer')) {
    function mn_staff_signer($connect, $emp_name)
    {
        $p = mn_staff_by_name($connect, $emp_name);
        if (!$p) { return array('first' => '', 'sign' => ''); }
        $bin = $p['has_sign'] ? mn_staff_sign($connect, $p['emp_id']) : '';
        return array('first' => mn_staff_first_name($p, 'th'), 'sign' => $bin !== '' ? 'data:image/png;base64,' . base64_encode($bin) : '');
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
        $by = mn_staff_txt($by, 100);
        $now = date('Y-m-d H:i:s');

        $st = mysqli_prepare($connect, 'INSERT INTO cl_staff_profile (sp_emp_id, sp_name_th, sp_name_en, sp_nick_th, sp_nick_en, sp_updated_at, sp_updated_by)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE sp_name_th = VALUES(sp_name_th), sp_name_en = VALUES(sp_name_en),'
            . ' sp_nick_th = VALUES(sp_nick_th), sp_nick_en = VALUES(sp_nick_en), sp_updated_at = VALUES(sp_updated_at), sp_updated_by = VALUES(sp_updated_by)');
        if (!$st) { return array(false, 'บันทึกไม่สำเร็จ'); }
        mysqli_stmt_bind_param($st, 'issssss', $emp_id, $name_th, $name_en, $nick_th, $nick_en, $now, $by);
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
