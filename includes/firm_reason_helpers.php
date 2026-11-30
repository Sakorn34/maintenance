<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * เหตุผลที่ลูกค้าไม่อนุมัติซ่อม (เลือกจากรายการในหน้าตั้งค่า firm_reject_reasons ได้หลายข้อ) — ตาราง cl_firm_reason
 * บันทึกจากหน้ารออนุมัติ (update_wait_firmQV) แสดงในหน้ารอส่งพัสดุ (status_logistic)
 * ใบงานเก่าไม่มีแถวนี้ ใช้ "หมายเหตุ" ตอนอนุมัติ (trp_backup) แทน
 */

if (!function_exists('mn_sys_setting')) { require_once __DIR__ . '/system_settings_helpers.php'; }

if (!function_exists('mn_fr_ensure_table')) {
    function mn_fr_ensure_table($connect)
    {
        static $done = false;
        if ($done) { return; }
        $done = true;
        mysqli_query($connect, 'CREATE TABLE IF NOT EXISTS `cl_firm_reason` ('
            . '`cfr_trp_id` INT NOT NULL,'
            . '`cfr_reasons` VARCHAR(500) NOT NULL DEFAULT \'\','
            . '`cfr_by` VARCHAR(100) NOT NULL DEFAULT \'\','
            . '`cfr_at` DATETIME NULL DEFAULT NULL,'
            . 'PRIMARY KEY (`cfr_trp_id`)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }
}

if (!function_exists('mn_fr_save')) {
    /**
     * บันทึกเหตุผล (รับเฉพาะข้อที่อยู่ในรายการตั้งค่า) — ว่าง = ลบ
     * @param string $raw คั่นด้วย |
     */
    function mn_fr_save($connect, $trp_id, $raw, $by)
    {
        mn_fr_ensure_table($connect);
        $trp_id = (int) $trp_id;
        if ($trp_id < 1) { return false; }
        $allowed = array();
        foreach ((array) mn_sys_setting($connect, 'firm_reject_reasons') as $r) { $allowed[$r] = true; }
        $pick = array();
        foreach (explode('|', (string) $raw) as $p) {
            $p = trim($p);
            if ($p !== '' && isset($allowed[$p]) && !in_array($p, $pick, true)) { $pick[] = $p; }
        }
        if (!$pick) {
            $st = mysqli_prepare($connect, 'DELETE FROM cl_firm_reason WHERE cfr_trp_id = ?');
            mysqli_stmt_bind_param($st, 'i', $trp_id);
            $ok = mysqli_stmt_execute($st);
            mysqli_stmt_close($st);
            return $ok;
        }
        $val = mb_substr(implode(', ', $pick), 0, 500, 'UTF-8');
        $who = mb_substr((string) $by, 0, 100, 'UTF-8');
        $st = mysqli_prepare($connect, 'INSERT INTO cl_firm_reason (cfr_trp_id, cfr_reasons, cfr_by, cfr_at) VALUES (?, ?, ?, NOW())'
            . ' ON DUPLICATE KEY UPDATE cfr_reasons = VALUES(cfr_reasons), cfr_by = VALUES(cfr_by), cfr_at = VALUES(cfr_at)');
        mysqli_stmt_bind_param($st, 'iss', $trp_id, $val, $who);
        $ok = mysqli_stmt_execute($st);
        mysqli_stmt_close($st);
        return $ok;
    }
}

if (!function_exists('mn_fr_many')) {
    /** trp_id ที่ส่งมา → array(trp_id => 'ราคาสูง, ใช้งานได้อยู่') */
    function mn_fr_many($connect, array $trp_ids)
    {
        mn_fr_ensure_table($connect);
        $ids = array();
        foreach ($trp_ids as $t) { if ((int) $t > 0) { $ids[] = (int) $t; } }
        if (!$ids) { return array(); }
        $res = mysqli_query($connect, 'SELECT cfr_trp_id, cfr_reasons FROM cl_firm_reason WHERE cfr_trp_id IN (' . implode(',', array_unique($ids)) . ')');
        $out = array();
        while ($res && ($r = mysqli_fetch_row($res))) { $out[(int) $r[0]] = (string) $r[1]; }
        return $out;
    }
}
