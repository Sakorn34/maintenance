<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * ประกันงานซ่อม (ของแถม) — Admin บันทึกก่อนส่งเครื่องซ่อมคืนลูกค้า ครอบคลุมเฉพาะอะไหล่ที่เปลี่ยน
 * - บังคับเฉพาะงานที่ "อนุมัติซ่อม" มีตัวเลือก "ไม่ให้ประกัน" ต้องใส่เหตุผล
 * - เก็บในตาราง `cl_repair_warranty` (สร้างเองถ้ายังไม่มี) แก้ไข = ยกเลิกแถวเดิม (ใส่เหตุผล) แล้วเพิ่มแถวใหม่ เก็บประวัติครบ
 * - ใบงานที่ซ่อมเสร็จก่อนมีระบบนี้ (ไม่มีแถว) ใช้กติกาเดิม: repair_warranty_days วัน ทั้งเครื่อง
 * - วันสิ้นสุด = วันเริ่ม + N เดือน − 1 วัน
 *
 * ต้องการ: system_settings_helpers.php (mn_sys_setting), maintenance_flow_sql_helpers.php (maintenance_flow_db_text_to_utf8)
 */

if (!function_exists('mn_sys_setting')) { require_once __DIR__ . '/system_settings_helpers.php'; }

if (!function_exists('mn_rw_ensure_table')) {
    function mn_rw_ensure_table($connect)
    {
        static $done = false;
        if ($done || !($connect instanceof mysqli)) { return; }
        $done = true;
        $col = 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
        @mysqli_query($connect, 'CREATE TABLE IF NOT EXISTS `cl_repair_warranty` ('
            . '`rw_id` INT NOT NULL AUTO_INCREMENT,'
            . '`rw_trp_id` INT NOT NULL,'
            . '`rw_sn` VARCHAR(100) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`rw_product` VARCHAR(100) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`rw_months` INT NOT NULL DEFAULT 0,'
            . '`rw_start` DATE NULL DEFAULT NULL,'
            . '`rw_end` DATE NULL DEFAULT NULL,'
            . '`rw_parts` TEXT ' . $col . ' NULL,'
            . '`rw_none_reason` VARCHAR(300) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`rw_by` VARCHAR(100) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`rw_at` DATETIME NOT NULL,'
            . '`rw_void` TINYINT NOT NULL DEFAULT 0,'
            . '`rw_void_reason` VARCHAR(300) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`rw_void_by` VARCHAR(100) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`rw_void_at` DATETIME NULL DEFAULT NULL,'
            . 'PRIMARY KEY (`rw_id`), INDEX `idx_rw_trp` (`rw_trp_id`), INDEX `idx_rw_sn` (`rw_sn`)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }
}

/** ระยะเวลาให้เลือก (เดือน) + ค่าที่เลือกไว้ก่อน */
if (!function_exists('mn_rw_choices')) {
    function mn_rw_choices($connect)
    {
        $list = array();
        foreach ((array) mn_sys_setting($connect, 'repair_warranty_choices') as $m) {
            $m = (int) $m;
            if ($m >= 1 && $m <= 60 && !in_array($m, $list, true)) { $list[] = $m; }
        }
        sort($list);
        if (!$list) { $list = array(1, 3, 6, 12, 24); }
        $def = (int) mn_sys_setting($connect, 'repair_warranty_default');
        if (!in_array($def, $list, true)) { $def = in_array(3, $list, true) ? 3 : $list[0]; }
        return array($list, $def);
    }
}

/** 1 → "1 เดือน", 12 → "1 ปี", 18 → "18 เดือน" */
if (!function_exists('mn_rw_months_label')) {
    function mn_rw_months_label($m)
    {
        $m = (int) $m;
        return ($m >= 12 && $m % 12 === 0) ? ($m / 12) . ' ปี' : $m . ' เดือน';
    }
}

/** งานที่ต้องบันทึกประกันก่อนส่งคืน */
if (!function_exists('mn_rw_required')) {
    function mn_rw_required($status_firmma)
    {
        return trim((string) $status_firmma) === 'อนุมัติซ่อม';
    }
}

/** รายการซ่อมที่เป็นค่าบริการ / MA / ขายประกัน (ไม่ใช่อะไหล่) — ไม่ติ๊กไว้ก่อน */
if (!function_exists('mn_rw_is_service_item')) {
    function mn_rw_is_service_item($item)
    {
        return (bool) preg_match('/^\s*(MA\b|ค่าบริการ|ค่าแรง|ค่าตรวจ|ค่าขนส่ง|ค่าส่ง|ค่าเดินทาง|ตรวจเช็ค|ทำความสะอาด|ซื้อประกันเพิ่ม|อัปเดต|อัพเดท|update)/iu', (string) $item);
    }
}

/** ข้อมูลใบงาน (UTF-8) → array หรือ null */
if (!function_exists('mn_rw_job')) {
    function mn_rw_job($connect, $trp_id)
    {
        $stmt = mysqli_prepare($connect, 'SELECT r.*, COALESCE(t.ts_mtn_number, \'\') AS mtn, COALESCE(NULLIF(TRIM(t.ts_enduser_com), \'\'), t.ts_security_com, \'\') AS customer'
            . ' FROM transac_repair r LEFT JOIN transac t ON t.ts_id = r.trp_ts_id WHERE r.trp_id = ? LIMIT 1');
        if (!$stmt) { return null; }
        $id = (int) $trp_id;
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        if (!$row) { return null; }
        $tx = function ($v) { return trim(function_exists('maintenance_flow_db_text_to_utf8') ? maintenance_flow_db_text_to_utf8((string) $v) : (string) $v); };
        $items = array();
        for ($i = 1; $i <= 10; $i++) {
            $v = $tx(isset($row['trp_repair_no' . $i]) ? $row['trp_repair_no' . $i] : '');
            if ($v !== '' && $v !== '-') { $items[] = array('name' => $v, 'part' => !mn_rw_is_service_item($v)); }
        }
        return array('trp_id' => (int) $row['trp_id'], 'sn' => $tx($row['trp_sn']), 'product' => $tx($row['trp_product']), 'mtn' => $tx($row['mtn']),
            'customer' => $tx($row['customer']), 'firmma' => $tx($row['trp_status_firmma']), 'status' => $tx($row['trp_status_job']),
            'success_date' => $tx($row['trp_success_date']), 'send_date' => $tx($row['trp_send_date']), 'items' => $items);
    }
}

/** แถวที่ใช้อยู่ (ยังไม่ยกเลิก) ของใบงาน → array หรือ null */
if (!function_exists('mn_rw_current')) {
    function mn_rw_current($connect, $trp_id)
    {
        mn_rw_ensure_table($connect);
        $stmt = @mysqli_prepare($connect, 'SELECT * FROM cl_repair_warranty WHERE rw_trp_id = ? AND rw_void = 0 ORDER BY rw_id DESC LIMIT 1');
        if (!$stmt) { return null; }
        $id = (int) $trp_id;
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        return $row ? mn_rw_norm_row($row) : null;
    }
}

/** แถวที่ใช้อยู่ของหลายใบงาน → array(trp_id => row) */
if (!function_exists('mn_rw_current_many')) {
    function mn_rw_current_many($connect, array $trp_ids)
    {
        mn_rw_ensure_table($connect);
        $ids = array_values(array_unique(array_filter(array_map('intval', $trp_ids))));
        $out = array();
        if (!$ids) { return $out; }
        $res = @mysqli_query($connect, 'SELECT * FROM cl_repair_warranty WHERE rw_void = 0 AND rw_trp_id IN (' . implode(',', $ids) . ') ORDER BY rw_id');
        while ($res && ($r = mysqli_fetch_assoc($res))) { $out[(int) $r['rw_trp_id']] = mn_rw_norm_row($r); }
        return $out;
    }
}

if (!function_exists('mn_rw_norm_row')) {
    function mn_rw_norm_row(array $r)
    {
        $parts = json_decode((string) $r['rw_parts'], true);
        $r['parts'] = is_array($parts) ? array_values(array_filter(array_map('strval', $parts), 'strlen')) : array();
        $r['rw_months'] = (int) $r['rw_months'];
        return $r;
    }
}

/** ข้อความสรุป เช่น "3 เดือน 01/12/2026 – 28/02/2027 เฉพาะ: A, B" หรือ "ไม่ให้ประกัน (เหตุผล)" */
if (!function_exists('mn_rw_summary')) {
    function mn_rw_summary($row)
    {
        if (!$row) { return ''; }
        if ((int) $row['rw_months'] < 1) { return 'ไม่ให้ประกัน' . ($row['rw_none_reason'] !== '' ? ' (' . $row['rw_none_reason'] . ')' : ''); }
        $d = function ($v) { return $v ? date('d/m/Y', strtotime($v)) : ''; };
        return mn_rw_months_label($row['rw_months']) . ' ' . $d($row['rw_start']) . ' – ' . $d($row['rw_end'])
            . ($row['parts'] ? ' เฉพาะ: ' . implode(', ', $row['parts']) : '');
    }
}

/**
 * บันทึกประกันงานซ่อม → array('ok' => bool, 'error' => string, 'row' => array)
 * $in: months (0 = ไม่ให้ประกัน), start (Y-m-d), parts (array ชื่ออะไหล่), none_reason, change_reason (ต้องมีเมื่อแก้ของเดิม)
 */
if (!function_exists('mn_rw_save')) {
    function mn_rw_save($connect, $trp_id, array $in, $who)
    {
        mn_rw_ensure_table($connect);
        $job = mn_rw_job($connect, $trp_id);
        if (!$job) { return array('ok' => false, 'error' => 'ไม่พบใบงาน'); }
        list($choices) = mn_rw_choices($connect);
        $months = isset($in['months']) ? (int) $in['months'] : -1;
        $cut = function ($v, $n) { return mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $v)), 0, $n, 'UTF-8'); };
        $who = $cut($who, 100);
        $start = null;
        $end = null;
        $parts = array();
        $none = '';
        if ($months === 0) {
            $none = $cut(isset($in['none_reason']) ? $in['none_reason'] : '', 300);
            if ($none === '') { return array('ok' => false, 'error' => 'ใส่เหตุผลที่ไม่ให้ประกัน'); }
        } else {
            if (!in_array($months, $choices, true)) { return array('ok' => false, 'error' => 'เลือกระยะเวลาประกัน'); }
            $s = substr(trim((string) (isset($in['start']) ? $in['start'] : '')), 0, 10);
            $dt = preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? DateTime::createFromFormat('!Y-m-d', $s) : false;
            if (!$dt || $dt->format('Y-m-d') !== $s || $s < '2000-01-01') { return array('ok' => false, 'error' => 'ใส่วันเริ่มประกัน'); }
            $start = $s;
            $dt->modify('+' . $months . ' months');
            $dt->modify('-1 day');
            $end = $dt->format('Y-m-d');
            foreach ((array) (isset($in['parts']) ? $in['parts'] : array()) as $p) {
                $p = $cut($p, 150);
                if ($p !== '' && !in_array($p, $parts, true)) { $parts[] = $p; }
            }
            if (!$parts) { return array('ok' => false, 'error' => 'เลือกอะไหล่ที่รับประกันอย่างน้อย 1 รายการ หรือเลือก "ไม่ให้ประกัน"'); }
        }
        $old = mn_rw_current($connect, $trp_id);
        $change = $cut(isset($in['change_reason']) ? $in['change_reason'] : '', 300);
        if ($old && $change === '') { return array('ok' => false, 'error' => 'ใส่เหตุผลที่แก้ประกัน'); }
        $now = date('Y-m-d H:i:s');
        $parts_json = json_encode($parts, JSON_UNESCAPED_UNICODE);
        mysqli_begin_transaction($connect);
        try {
            if ($old) {
                $st = mysqli_prepare($connect, 'UPDATE cl_repair_warranty SET rw_void = 1, rw_void_reason = ?, rw_void_by = ?, rw_void_at = ? WHERE rw_id = ? AND rw_void = 0');
                $oid = (int) $old['rw_id'];
                mysqli_stmt_bind_param($st, 'sssi', $change, $who, $now, $oid);
                mysqli_stmt_execute($st);
                mysqli_stmt_close($st);
            }
            $st = mysqli_prepare($connect, 'INSERT INTO cl_repair_warranty (rw_trp_id, rw_sn, rw_product, rw_months, rw_start, rw_end, rw_parts, rw_none_reason, rw_by, rw_at)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $tid = (int) $job['trp_id'];
            $sn = strtoupper($job['sn']);
            mysqli_stmt_bind_param($st, 'ississssss', $tid, $sn, $job['product'], $months, $start, $end, $parts_json, $none, $who, $now);
            if (!mysqli_stmt_execute($st)) { throw new RuntimeException(mysqli_stmt_error($st)); }
            mysqli_stmt_close($st);
            mysqli_commit($connect);
        } catch (Throwable $e) {
            mysqli_rollback($connect);
            return array('ok' => false, 'error' => 'บันทึกไม่สำเร็จ');
        }
        if (function_exists('maintenance_activity_log_write')) {
            maintenance_activity_log_write($connect, 'repair_warranty_save', array('entity_type' => 'transac_repair', 'entity_id' => (string) $tid,
                'payload' => array('months' => $months, 'start' => $start, 'parts' => $parts, 'none_reason' => $none, 'change_reason' => $change)));
        }
        $row = mn_rw_current($connect, $trp_id);
        return array('ok' => true, 'error' => '', 'row' => $row, 'summary' => mn_rw_summary($row));
    }
}

/**
 * ประกันงานซ่อมของ S/N สำหรับไทม์ไลน์ประกัน → array ของ {start, end, title, ref, parts, whole}
 * ใบงานที่มีแถวใน cl_repair_warranty ใช้ตามที่บันทึก (ไม่ให้ประกัน = ไม่มี) | ไม่มีแถว (ใบงานเดิม) = repair_warranty_days วัน ทั้งเครื่อง
 */
if (!function_exists('mn_rw_coverage_for_sn')) {
    function mn_rw_coverage_for_sn($connect, $sn, $exclude_trp_id, $ref)
    {
        mn_rw_ensure_table($connect);
        $days = (int) mn_sys_setting($connect, 'repair_warranty_days');
        $stmt = mysqli_prepare($connect, 'SELECT r.trp_id, r.trp_success_date, COALESCE(t.ts_mtn_number, \'\') AS mtn FROM transac_repair r'
            . ' LEFT JOIN transac t ON t.ts_id = r.trp_ts_id WHERE UPPER(TRIM(r.trp_sn)) = ? AND r.trp_id <> ?'
            . ' AND TRIM(r.trp_status_firmma) = \'อนุมัติซ่อม\' AND r.trp_success_date <> \'\' ORDER BY r.trp_success_date DESC LIMIT 10');
        $n = strtoupper(trim((string) $sn));
        $ex = (int) $exclude_trp_id;
        mysqli_stmt_bind_param($stmt, 'si', $n, $ex);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $jobs = array();
        while ($res && ($r = mysqli_fetch_assoc($res))) { $jobs[] = $r; }
        mysqli_stmt_close($stmt);
        $recs = mn_rw_current_many($connect, array_map(function ($j) { return $j['trp_id']; }, $jobs));
        $out = array();
        foreach ($jobs as $j) {
            $s = substr(trim((string) $j['trp_success_date']), 0, 10);
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) || $s > $ref) { continue; }
            $label = trim($j['mtn']) !== '' ? 'งาน ' . trim($j['mtn']) : 'ใบงาน ' . $j['trp_id'];
            $rec = isset($recs[(int) $j['trp_id']]) ? $recs[(int) $j['trp_id']] : null;
            if ($rec) {
                if ($rec['rw_months'] < 1 || !$rec['rw_start']) { continue; }
                $out[] = array('start' => $rec['rw_start'], 'end' => $rec['rw_end'], 'title' => 'ประกันงานซ่อม ' . mn_rw_months_label($rec['rw_months']),
                    'ref' => $label . ($rec['parts'] ? ' | เฉพาะ: ' . implode(', ', $rec['parts']) : ''), 'parts' => $rec['parts'], 'whole' => false);
            } else {
                $d = DateTime::createFromFormat('!Y-m-d', $s);
                $d->modify('+' . $days . ' days');
                $out[] = array('start' => $s, 'end' => $d->format('Y-m-d'), 'title' => 'ประกันงานซ่อม ' . $days . ' วัน (ทั้งเครื่อง)',
                    'ref' => $label . ' | ใบงานเดิม', 'parts' => array(), 'whole' => true);
            }
        }
        return $out;
    }
}
