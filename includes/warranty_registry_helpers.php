<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * ประวัติประกันต่อ S/N — ประกัน 3 ประเภท เป็นช่วงวันที่ เริ่ม–สิ้นสุด แล้วตรวจว่าครอบคลุม "วันรับเครื่อง" หรือไม่
 *  - new      ประกันเครื่องใหม่: เริ่มวันที่ซื้อ (หรือวันเริ่มรับประกันในใบสั่งติดตั้ง) จำนวนเดือนจากใบสั่งติดตั้ง ถ้าไม่มีใช้เดือนตามรุ่น (product_warranty)
 *  - repair   ประกันงานซ่อม (ของแถม): Admin บันทึกก่อนส่งคืน ครอบคลุมเฉพาะอะไหล่ที่เปลี่ยน (includes/repair_warranty_helpers.php)
 *             ใบงานเดิมที่ไม่มีบันทึก = repair_warranty_days วัน ทั้งเครื่อง
 *  - extended ประกันซื้อเพิ่ม: ฝ่ายขายลงทะเบียนในระบบขาย setupsystem ตาราง `warranty_extended` (ฐาน biton_setup) — ระบบนี้อ่านอย่างเดียว
 *             ยังไม่มีตาราง/เชื่อมฐานไม่ได้ = ไม่มีประกันซื้อเพิ่ม
 * ค่าในช่องประกัน: เครื่องใหม่/ซื้อเพิ่มยังเหลือ → อยู่ในประกัน | เหลือแค่ประกันซ่อม → อยู่ในประกันซ่อม | ไม่เหลือ → หมดประกัน
 */

require_once __DIR__ . '/warranty_settings_helpers.php';
require_once __DIR__ . '/repair_warranty_helpers.php';
if (!function_exists('mn_sys_setting')) { require_once __DIR__ . '/system_settings_helpers.php'; }

if (!function_exists('mn_wr_norm')) {
    function mn_wr_norm($sn)
    {
        return strtoupper(trim((string) $sn));
    }
}

if (!function_exists('mn_wr_sn_usable')) {
    /** S/N ใช้ค้นประวัติได้ไหม — "-", "0", ว่าง คือใบงานที่ไม่มี S/N (มีหลายร้อยใบ) ห้ามเอาไปจับคู่กัน */
    function mn_wr_sn_usable($sn)
    {
        $n = mn_wr_norm($sn);
        return $n !== '' && !preg_match('/^[-0.\/_\s]+$/', $n);
    }
}

if (!function_exists('mn_wr_date')) {
    function mn_wr_date($v)
    {
        $v = substr(trim((string) $v), 0, 10);
        $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? DateTime::createFromFormat('!Y-m-d', $v) : false;
        return ($d && $d->format('Y-m-d') === $v && $v > '1990-01-01') ? $v : '';
    }
}

if (!function_exists('mn_wr_shift')) {
    /** วันที่ + ช่วงเวลา (เช่น '+12 months', '-1 day') → Y-m-d */
    function mn_wr_shift($ymd, $modify)
    {
        $d = DateTime::createFromFormat('!Y-m-d', $ymd);
        $d->modify($modify);
        return $d->format('Y-m-d');
    }
}

if (!function_exists('mn_wr_dmy')) {
    function mn_wr_dmy($ymd)
    {
        return $ymd !== '' && $ymd !== null ? date('d/m/Y', strtotime($ymd)) : '';
    }
}

if (!function_exists('mn_wr_days_between')) {
    function mn_wr_days_between($a, $b)
    {
        return (int) round((strtotime($b) - strtotime($a)) / 86400);
    }
}

/**
 * ประกันเครื่องใหม่ → array(start, end, months, from) หรือ null
 * ใบสั่งติดตั้ง (biton_setup) ที่มีวันเริ่มรับประกัน/จำนวนเดือน ใช้ก่อน — ไม่มีใช้วันที่ซื้อ + เดือนตามรุ่น
 */
if (!function_exists('mn_wr_new_coverage')) {
    function mn_wr_new_coverage($connect, $sn, $product, $buy_date)
    {
        $start = mn_wr_date($buy_date);
        $months = maintenance_warranty_fetch_months_for_product($connect, (string) $product);
        $from = 'เดือนตามรุ่น';
        if ($months === null || (int) $months < 1) {
            // รุ่นที่ยังไม่ได้ตั้งระยะเวลาประกัน → ใช้ค่าเริ่มต้นในหน้า settings
            $months = (int) mn_sys_setting($connect, 'default_warranty_months');
            $from = 'ค่าเริ่มต้น (รุ่นนี้ยังไม่ได้ตั้ง)';
        }
        if (!function_exists('mn_bds_db')) { require_once __DIR__ . '/buy_date_suggest_helpers.php'; }
        list($db, $p) = mn_bds_db($connect, 'setup_mysql', 'biton_setup');
        $rows = !mn_wr_sn_usable($sn) ? array() : mn_bds_select($db, 'SELECT o.warranty_start_date, o.warranty_period, o.po_number FROM ' . $p . 'po_order_part_serials ps'
            . ' JOIN ' . $p . 'setup_orders o ON o.id = ps.order_id WHERE UPPER(TRIM(ps.serial_number)) = UPPER(?)'
            . ' AND (ps.issue_type IS NULL OR ps.issue_type <> \'claim\') ORDER BY ps.issue_date DESC LIMIT 1', (string) $sn);
        if ($rows) {
            $ws = mn_wr_date($rows[0]['warranty_start_date']);
            if ($ws !== '') { $start = $ws; }
            if ((int) $rows[0]['warranty_period'] > 0) { $months = (int) $rows[0]['warranty_period']; }
            $from = 'ใบสั่งติดตั้ง' . (trim((string) $rows[0]['po_number']) !== '' ? ' PO ' . trim($rows[0]['po_number']) : '');
        }
        if ($start === '' || $months === null || (int) $months < 1) { return null; }
        // เหมือนระบบเดิม: ครอบคลุมถึงวันที่ซื้อ + จำนวนเดือน (รวมวันนั้น)
        return array('start' => $start, 'end' => mn_wr_shift($start, '+' . (int) $months . ' months'), 'months' => (int) $months, 'from' => $from);
    }
}

/**
 * ประกันซื้อเพิ่มที่ยังไม่ยกเลิกของ S/N จากระบบขาย (biton_setup.warranty_extended)
 * → array ของ {start, end, months, purchase, ref, source}
 */
if (!function_exists('mn_wr_extended_rows')) {
    function mn_wr_extended_rows($connect, $sn)
    {
        if (!mn_wr_sn_usable($sn)) { return array(); }
        if (!function_exists('mn_bds_db')) { require_once __DIR__ . '/buy_date_suggest_helpers.php'; }
        list($db, $p) = mn_bds_db($connect, 'setup_mysql', 'biton_setup');
        $rows = mn_bds_select($db, 'SELECT months, purchase_date, start_date, end_date, ref_no, source FROM ' . $p . 'warranty_extended'
            . ' WHERE serial_number = ? AND is_void = 0 ORDER BY start_date, id', mn_wr_norm($sn));
        $out = array();
        foreach ((array) $rows as $r) {
            $s = mn_wr_date($r['start_date']);
            $e = mn_wr_date($r['end_date']);
            if ($s === '' || $e === '') { continue; }
            $out[] = array('start' => $s, 'end' => $e, 'months' => (int) $r['months'], 'purchase' => mn_wr_date($r['purchase_date']),
                'ref' => trim((string) $r['ref_no']), 'source' => (string) $r['source']);
        }
        return $out;
    }
}

/** ใบงานล่าสุดของ S/N → array(product, buy_date) */
if (!function_exists('mn_wr_last_job')) {
    function mn_wr_last_job($connect, $sn)
    {
        $out = array('product' => '', 'buy_date' => '');
        $stmt = mysqli_prepare($connect, 'SELECT trp_product, trp_buy_date FROM transac_repair WHERE UPPER(TRIM(trp_sn)) = ? ORDER BY trp_id DESC LIMIT 20');
        $n = mn_wr_norm($sn);
        mysqli_stmt_bind_param($stmt, 's', $n);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            if ($out['product'] === '' && trim((string) $r['trp_product']) !== '') { $out['product'] = trim($r['trp_product']); }
            if ($out['buy_date'] === '' && mn_wr_date($r['trp_buy_date']) !== '') { $out['buy_date'] = mn_wr_date($r['trp_buy_date']); }
        }
        mysqli_stmt_close($stmt);
        return $out;
    }
}

/**
 * ประวัติประกันของ S/N ณ วันอ้างอิง (วันรับเครื่อง) → array ของ
 *  {type, title, start, end, ref, parts, active, future, left (วันเหลือ), ago (หมดมาแล้วกี่วัน)} เรียงจากสิ้นสุดล่าสุด
 *  parts: อะไหล่ที่ประกันงานซ่อมครอบคลุม (ว่าง = ทั้งเครื่อง)
 */
if (!function_exists('mn_wr_timeline')) {
    function mn_wr_timeline($connect, $sn, $product, $buy_date, $exclude_trp_id, $ref_date)
    {
        $sn = trim((string) $sn);
        // ไม่มี S/N จริง: ดูได้แค่ประกันเครื่องใหม่จากวันที่ซื้อในใบงานนี้ (ห้ามดึงประกันของเครื่องอื่นที่ S/N เป็น "-" เหมือนกัน)
        $sn_ok = mn_wr_sn_usable($sn);
        $ref = mn_wr_date($ref_date) !== '' ? mn_wr_date($ref_date) : date('Y-m-d');
        $items = array();
        $new = mn_wr_new_coverage($connect, $sn, $product, $buy_date);
        if ($new) {
            $items[] = array('type' => 'new', 'title' => 'ประกันเครื่องใหม่ ' . maintenance_warranty_months_label($new['months']),
                'start' => $new['start'], 'end' => $new['end'], 'ref' => $new['from'], 'parts' => array());
        }
        foreach (mn_wr_extended_rows($connect, $sn) as $r) {
            $items[] = array('type' => 'extended', 'title' => 'ซื้อประกันเพิ่ม ' . $r['months'] . ' เดือน', 'start' => $r['start'], 'end' => $r['end'],
                'ref' => trim(($r['ref'] !== '' ? $r['ref'] . ' ' : '') . ($r['purchase'] !== '' ? '(ซื้อ ' . mn_wr_dmy($r['purchase']) . ')' : '')), 'parts' => array());
        }
        foreach ($sn_ok ? mn_rw_coverage_for_sn($connect, $sn, (int) $exclude_trp_id, $ref) : array() as $r) {
            $items[] = array('type' => 'repair', 'title' => $r['title'], 'start' => $r['start'], 'end' => $r['end'], 'ref' => $r['ref'], 'parts' => $r['parts']);
        }
        foreach ($items as &$it) {
            $it['active'] = $it['start'] <= $ref && $ref <= $it['end'];
            $it['future'] = $it['start'] > $ref;
            $it['left'] = $it['active'] ? mn_wr_days_between($ref, $it['end']) : 0;
            $it['ago'] = $it['end'] < $ref ? mn_wr_days_between($it['end'], $ref) : 0;
        }
        unset($it);
        usort($items, function ($a, $b) { return strcmp($b['end'], $a['end']); });
        return $items;
    }
}

/**
 * ค่าในช่องประกันจากประวัติประกัน → array(value|null, hint)
 * เครื่องใหม่/ซื้อเพิ่มยังเหลือ → อยู่ในประกัน (บอกที่มา) | เหลือแค่งานซ่อม → อยู่ในประกันซ่อม (บอกอะไหล่ที่ครอบคลุม) | มีข้อมูลแต่หมดทุกอัน → หมดประกัน
 */
if (!function_exists('mn_wr_status')) {
    function mn_wr_status(array $timeline, $has_buy_date, $product_months)
    {
        $full = null;
        $repairs = array();
        foreach ($timeline as $it) {
            if (!$it['active']) { continue; }
            if ($it['type'] === 'repair') { $repairs[] = $it; continue; }
            if (!$full || $it['end'] > $full['end']) { $full = $it; }
        }
        if ($full) {
            return array('อยู่ในประกัน', $full['title'] . ' เหลือ ' . $full['left'] . ' วัน (ถึง ' . mn_wr_dmy($full['end']) . ') ' . $full['ref']);
        }
        if ($repairs) {
            // หลายงานซ่อมที่ยังคุ้มครอง: บอกทุกงาน (อะไหล่ต่างกัน)
            $txt = array();
            foreach ($repairs as $r) {
                $txt[] = $r['title'] . ' เหลือ ' . $r['left'] . ' วัน (ถึง ' . mn_wr_dmy($r['end']) . ') ' . $r['ref'];
            }
            return array('อยู่ในประกันซ่อม', implode(' | ', $txt));
        }
        $last = null;
        $next = null;
        foreach ($timeline as $it) {
            if ($it['type'] === 'repair') { continue; }
            if ($it['future']) { if (!$next || $it['start'] < $next['start']) { $next = $it; } continue; }
            if (!$last || $it['end'] > $last['end']) { $last = $it; }
        }
        if ($last || $next) {
            $hint = $last ? 'หมดประกันแล้ว ' . $last['ago'] . ' วัน (' . $last['title'] . ' ถึง ' . mn_wr_dmy($last['end']) . ')' : 'ไม่มีประกันที่ใช้อยู่';
            if ($next) { $hint .= ' | ' . $next['title'] . ' เริ่ม ' . mn_wr_dmy($next['start']); }
            return array('หมดประกัน', $hint);
        }
        if (!$has_buy_date) { return array(null, 'ไม่มีวันที่ซื้อ เลือกเอง'); }
        if ($product_months === null) { return array(null, 'รุ่นนี้ยังไม่ได้ตั้งระยะเวลาประกัน เลือกเอง'); }
        return array(null, 'เลือกเอง');
    }
}
