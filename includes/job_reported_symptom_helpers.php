<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * อาการที่ลูกค้าแจ้ง แบบเลือกจากรายการ (cl_symptom ของรุ่น) ตอนเปิดใบซ่อม → ตาราง cl_job_reported
 * หน้าประเมิน (assess_repair) ใช้ติ๊กอาการให้ล่วงหน้า ถ้ายังไม่เคยบันทึกผลตรวจ checklist
 * ข้อความ "อาการที่แจ้ง" ที่ผู้บันทึกพิมพ์เองยังอยู่ใน trp_repair_inform เหมือนเดิม
 * รายการปุ่มอาการแก้ได้ที่ ตั้งค่าระบบ → รายการตรวจเช็ครายรุ่น → อาการ
 */

if (!function_exists('maintenance_checklist_fetch_symptoms')) { require_once __DIR__ . '/checklist_helpers.php'; }

if (!function_exists('mn_jrs_ensure_table')) {
    function mn_jrs_ensure_table($connect)
    {
        static $done = false;
        if ($done) { return; }
        $done = true;
        mysqli_query($connect, 'CREATE TABLE IF NOT EXISTS `cl_job_reported` ('
            . '`cjr_trp_id` INT NOT NULL,'
            . '`cjr_symptom_id` INT NOT NULL,'
            . '`cjr_at` DATETIME NULL DEFAULT NULL,'
            . '`cjr_by` VARCHAR(100) NOT NULL DEFAULT \'\','
            . 'PRIMARY KEY (`cjr_trp_id`, `cjr_symptom_id`)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }
}

if (!function_exists('mn_jrs_parse_ids')) {
    /** "3,1,3" → array(3, 1) (จำนวนเต็มบวก ไม่ซ้ำ) */
    function mn_jrs_parse_ids($raw)
    {
        $out = array();
        foreach (explode(',', (string) $raw) as $p) {
            $n = (int) trim($p);
            if ($n > 0 && !in_array($n, $out, true)) { $out[] = $n; }
        }
        return array_slice($out, 0, 30);
    }
}

if (!function_exists('mn_jrs_save')) {
    /**
     * บันทึกอาการที่เลือกของเครื่อง 1 เครื่อง — รับเฉพาะ id ที่เป็นอาการของรุ่นนั้นจริง
     * @return int จำนวนที่บันทึก
     */
    function mn_jrs_save($connect, $trp_id, $product, $raw_ids, $by)
    {
        $trp_id = (int) $trp_id;
        $ids = mn_jrs_parse_ids($raw_ids);
        if ($trp_id < 1 || !$ids || trim((string) $product) === '') { return 0; }
        $allowed = array();
        foreach (maintenance_checklist_fetch_symptoms($connect, $product) as $s) { $allowed[(int) $s['cs_id']] = true; }
        mn_jrs_ensure_table($connect);
        $stmt = mysqli_prepare($connect, 'INSERT IGNORE INTO cl_job_reported (cjr_trp_id, cjr_symptom_id, cjr_at, cjr_by) VALUES (?, ?, NOW(), ?)');
        if (!$stmt) { return 0; }
        $n = 0;
        $by = mb_substr((string) $by, 0, 100, 'UTF-8');
        foreach ($ids as $sid) {
            if (!isset($allowed[$sid])) { continue; }
            mysqli_stmt_bind_param($stmt, 'iis', $trp_id, $sid, $by);
            if (mysqli_stmt_execute($stmt)) { $n++; }
        }
        mysqli_stmt_close($stmt);
        return $n;
    }
}

if (!function_exists('mn_jrs_fetch_names')) {
    /** ชื่ออาการที่เลือกไว้ตอนเปิดใบ (แสดงในหน้ารายละเอียดงาน) */
    function mn_jrs_fetch_names($connect, $trp_id)
    {
        mn_jrs_ensure_table($connect);
        $stmt = mysqli_prepare($connect, 'SELECT s.cs_name FROM cl_job_reported r JOIN cl_symptom s ON s.cs_id = r.cjr_symptom_id'
            . ' WHERE r.cjr_trp_id = ? ORDER BY s.cs_order, s.cs_id');
        if (!$stmt) { return array(); }
        $t = (int) $trp_id;
        mysqli_stmt_bind_param($stmt, 'i', $t);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $out = array();
        while ($res && ($r = mysqli_fetch_row($res))) { $out[] = (string) $r[0]; }
        mysqli_stmt_close($stmt);
        return $out;
    }
}

if (!function_exists('mn_jrs_fetch_ids')) {
    /** id อาการที่เลือกไว้ตอนเปิดใบของเครื่องนี้ */
    function mn_jrs_fetch_ids($connect, $trp_id)
    {
        mn_jrs_ensure_table($connect);
        $stmt = mysqli_prepare($connect, 'SELECT cjr_symptom_id FROM cl_job_reported WHERE cjr_trp_id = ? ORDER BY cjr_symptom_id');
        if (!$stmt) { return array(); }
        $t = (int) $trp_id;
        mysqli_stmt_bind_param($stmt, 'i', $t);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $out = array();
        while ($res && ($r = mysqli_fetch_row($res))) { $out[] = (int) $r[0]; }
        mysqli_stmt_close($stmt);
        return $out;
    }
}
