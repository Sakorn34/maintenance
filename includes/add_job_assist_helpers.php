<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * ตัวช่วยกรอกหน้าเปิดใบซ่อม (add_job) — อ่านอย่างเดียว ใช้ผ่าน add_job_assist.php
 *  - mn_aj_sn_info       S/N → รุ่น, ลูกค้า, ประวัติซ่อม, งานที่ยังไม่ปิด, สถานะประกัน
 *  - mn_aj_company_info  บริษัท → ผู้ติดต่อเดิม, ที่อยู่ส่งสำรองเดิม, งานที่เพิ่มเครื่องได้, เครื่องสำรองที่ค้างอยู่
 *  - mn_aj_product_info  รุ่น → อาการที่ตั้งไว้ (cl_symptom) ให้เลือกเก็บกับใบงาน, เครื่องสำรองที่แนะนำ
 *  - mn_aj_spare_like    เงื่อนไขรุ่นของเครื่องสำรอง (ใช้ร่วมกับ list_sn_spare)
 */

require_once __DIR__ . '/warranty_settings_helpers.php';
require_once __DIR__ . '/warranty_registry_helpers.php';
require_once __DIR__ . '/spare_flow_helpers.php';
require_once __DIR__ . '/add_job_existing_transac_helpers.php';
if (!function_exists('mn_bds_db')) { require_once __DIR__ . '/buy_date_suggest_helpers.php'; }
if (!function_exists('maintenance_checklist_fetch_symptoms')) { require_once __DIR__ . '/checklist_helpers.php'; }

if (!function_exists('mn_aj_rows')) {
    /** prepared SELECT → array ของแถว (types เช่น 'ss') */
    function mn_aj_rows($connect, $sql, $types = '', array $params = array())
    {
        $stmt = mysqli_prepare($connect, $sql);
        if (!$stmt) { return array(); }
        if ($types !== '') {
            $refs = array($stmt, $types);
            foreach ($params as $k => $v) { $refs[] = &$params[$k]; }
            call_user_func_array('mysqli_stmt_bind_param', $refs);
        }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $out = array();
        while ($res && ($r = mysqli_fetch_assoc($res))) { $out[] = $r; }
        mysqli_stmt_close($stmt);
        return $out;
    }
}

if (!function_exists('mn_aj_spare_like')) {
    /** รุ่นเครื่องซ่อม → array(sql เงื่อนไข sp_product_name, ค่า bind) — กติกาเดียวกับ list_sn_spare */
    function mn_aj_spare_like($product)
    {
        $product = trim((string) $product);
        if ($product === 'bitSupply 125' || $product === 'bitSupply 1224') { return array('sp_product_name LIKE ?', '%Adapter%'); }
        // รุ่นในตระกูล bitScan (รวม AL / Online) และ bitVehicle ใช้สำรอง bitScan ในคลัง — สอดคล้อง status_logistic
        if (stripos($product, 'bitScan') !== false || $product === 'bitVehicle') {
            return array('sp_product_name LIKE ?', '%bitScan%');
        }
        return array('sp_product_name = ?', $product);
    }
}

if (!function_exists('mn_aj_dmy')) {
    function mn_aj_dmy($v)
    {
        $d = substr(trim((string) $v), 0, 10);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && $d !== '0000-00-00' ? date('d/m/Y', strtotime($d)) : '';
    }
}

/**
 * S/N → ข้อมูลช่วยกรอก
 * @return array{usable:bool, product:string, product_from:string, enduser:string, security:string, customer_from:string,
 *               history:array, open:array, warranty:array|null}
 */
if (!function_exists('mn_aj_sn_info')) {
    function mn_aj_sn_info($connect, $sn)
    {
        $sn = mn_wr_norm($sn);
        $out = array('sn' => $sn, 'usable' => mn_wr_sn_usable($sn), 'product' => '', 'product_from' => '', 'enduser' => '', 'security' => '',
            'customer_from' => '', 'history' => array('count' => 0, 'last_mtn' => '', 'last_date' => '', 'last_ts_id' => 0), 'open' => array(), 'warranty' => null);
        if (!$out['usable']) { return $out; }

        $jobs = mn_aj_rows($connect, 'SELECT r.trp_id, r.trp_product, r.trp_buy_date, r.trp_status_job, t.ts_id, t.ts_mtn_number, t.ts_date,'
            . ' t.ts_enduser_com, t.ts_security_com FROM transac_repair r JOIN transac t ON t.ts_id = r.trp_ts_id'
            . ' WHERE UPPER(TRIM(r.trp_sn)) = ? ORDER BY r.trp_id DESC LIMIT 50', 's', array($sn));
        $buy = '';
        foreach ($jobs as $j) {
            if ($out['product'] === '' && trim((string) $j['trp_product']) !== '') {
                $out['product'] = trim($j['trp_product']);
                $out['product_from'] = 'ใบงาน ' . trim($j['ts_mtn_number']);
            }
            if ($out['enduser'] === '' && $out['security'] === '' && (trim((string) $j['ts_enduser_com']) !== '' || trim((string) $j['ts_security_com']) !== '')) {
                $out['enduser'] = trim((string) $j['ts_enduser_com']);
                $out['security'] = trim((string) $j['ts_security_com']);
                $out['customer_from'] = 'ใบงาน ' . trim($j['ts_mtn_number']);
            }
            if ($buy === '' && mn_wr_date($j['trp_buy_date']) !== '') { $buy = mn_wr_date($j['trp_buy_date']); }
            if (trim((string) $j['trp_status_job']) !== 'เสร็จสิ้น') {
                $out['open'][] = array('ts_id' => (int) $j['ts_id'], 'mtn' => trim($j['ts_mtn_number']), 'status' => trim((string) $j['trp_status_job']),
                    'date' => mn_aj_dmy($j['ts_date']));
            }
        }
        $ts_seen = array();
        foreach ($jobs as $j) { $ts_seen[(int) $j['ts_id']] = true; }
        $out['history']['count'] = count($ts_seen);
        if ($jobs) {
            $out['history']['last_mtn'] = trim($jobs[0]['ts_mtn_number']);
            $out['history']['last_date'] = mn_aj_dmy($jobs[0]['ts_date']);
            $out['history']['last_ts_id'] = (int) $jobs[0]['ts_id'];
        }

        // ไม่เคยซ่อม → ดูใบสั่งติดตั้งของระบบขาย (อ่านอย่างเดียว เชื่อมไม่ได้ = ข้าม)
        if ($out['product'] === '' || ($out['enduser'] === '' && $out['security'] === '')) {
            list($db, $p) = mn_bds_db($connect, 'setup_mysql', 'biton_setup');
            $rows = mn_bds_select($db, 'SELECT o.product, o.company_name, o.customer_name, o.po_number FROM ' . $p . 'po_order_part_serials ps'
                . ' JOIN ' . $p . 'setup_orders o ON o.id = ps.order_id WHERE UPPER(TRIM(ps.serial_number)) = UPPER(?)'
                . ' AND (ps.issue_type IS NULL OR ps.issue_type <> \'claim\') ORDER BY ps.issue_date DESC LIMIT 1', $sn);
            if ($rows) {
                $po = trim((string) $rows[0]['po_number']);
                if ($out['product'] === '' && trim((string) $rows[0]['product']) !== '') {
                    $out['product'] = trim($rows[0]['product']);
                    $out['product_from'] = 'ใบสั่งติดตั้ง' . ($po !== '' ? ' PO ' . $po : '');
                }
                $cus = trim((string) $rows[0]['company_name']) !== '' ? trim($rows[0]['company_name']) : trim((string) $rows[0]['customer_name']);
                if ($out['enduser'] === '' && $out['security'] === '' && $cus !== '') {
                    $out['enduser'] = $cus;
                    $out['customer_from'] = 'ใบสั่งติดตั้ง' . ($po !== '' ? ' PO ' . $po : '');
                }
            }
        }

        $w = maintenance_warranty_suggest_insurance($connect, $out['product'], $buy, $sn, 0, date('Y-m-d'));
        if ($w['value'] !== null || $w['timeline']) {
            $out['warranty'] = array('value' => $w['value'], 'hint' => $w['hint']);
        }
        return $out;
    }
}

if (!function_exists('mn_aj_company_stem')) {
    /** ชื่อบริษัทแบบตัดคำทั่วไป (เหมือน str_replace ใน add_job-form.js ที่ใช้ประกอบที่อยู่) */
    function mn_aj_company_stem($text)
    {
        $text = (string) $text;
        foreach (array('บริษัท ', 'รักษาความปลอดภัย', 'จำกัด', 'บริษัท', 'บจก', 'มหาชน', 'ประเทศไทย', '()', 'Co.,Ltd', 'Company Limited.', 'co.,Ltd.') as $w) {
            $pos = strpos($text, $w);
            if ($pos !== false) { $text = substr_replace($text, '', $pos, strlen($w)); }
        }
        $pos = strpos($text, '.');
        if ($pos !== false) { $text = substr_replace($text, '', $pos, 1); }
        return trim(preg_replace('/\s+/u', ' ', $text));
    }
}

if (!function_exists('mn_aj_parse_address')) {
    /**
     * แยก ts_address ที่ประกอบไว้ ("ผู้รับ ชื่อ เบอร์ บริษัท (บริษัท) ที่อยู่") → array(name, tel, address) หรือ null
     */
    function mn_aj_parse_address($addr, $enduser, $security)
    {
        $s = trim(preg_replace('/\s+/u', ' ', (string) $addr));
        if (mb_strpos($s, 'ผู้รับ', 0, 'UTF-8') !== 0) { return null; }
        $s = trim(mb_substr($s, 6, null, 'UTF-8'));
        $cut = -1;
        $stems = array();
        foreach (array($enduser, $security) as $c) { $st = mn_aj_company_stem($c); if ($st !== '') { $stems[] = $st; } }
        foreach ($stems as $st) {
            $p = mb_strpos($s, $st, 0, 'UTF-8');
            if ($p !== false && ($cut < 0 || $p < $cut)) { $cut = $p; }
        }
        if ($cut < 0) { return null; }
        $head = trim(mb_substr($s, 0, $cut, 'UTF-8'));
        $rest = mb_substr($s, $cut, null, 'UTF-8');
        // ข้ามชื่อบริษัทและวงเล็บต่อท้าย เช่น "( ... )" "(หน่วยงาน ...)"
        foreach ($stems as $st) {
            if (mb_strpos($rest, $st, 0, 'UTF-8') === 0) { $rest = mb_substr($rest, mb_strlen($st, 'UTF-8'), null, 'UTF-8'); }
            $rest = ltrim($rest);
            while (preg_match('/^\((?:[^()]|\([^()]*\))*\)\s*/u', $rest, $m)) { $rest = mb_substr($rest, mb_strlen($m[0], 'UTF-8'), null, 'UTF-8'); }
        }
        $tel = '';
        if (preg_match('/(0\d[\d\- ]{7,12}\d)\s*$/u', $head, $m)) {
            $tel = trim($m[1]);
            $head = trim(mb_substr($head, 0, mb_strlen($head, 'UTF-8') - mb_strlen($m[0], 'UTF-8'), 'UTF-8'));
        }
        $rest = trim($rest);
        if ($rest === '') { return null; }
        return array('name' => $head, 'tel' => $tel, 'address' => $rest);
    }
}

/**
 * บริษัท → ผู้ติดต่อเดิม / ที่อยู่ส่งสำรองเดิม / งานที่เพิ่มเครื่องได้ / เครื่องสำรองที่ค้างอยู่
 */
if (!function_exists('mn_aj_company_info')) {
    function mn_aj_company_info($connect, $enduser, $security)
    {
        $enduser = trim((string) $enduser);
        $security = trim((string) $security);
        $out = array('contacts' => array(), 'addresses' => array(), 'jobs' => array(), 'spares' => array(), 'last_job' => null);
        if ($enduser === '' && $security === '') { return $out; }
        $where = $enduser !== '' ? 'TRIM(t.ts_enduser_com) = ?' : 'TRIM(t.ts_security_com) = ?';
        $key = $enduser !== '' ? $enduser : $security;
        if ($enduser !== '' && $security !== '') { $where .= ' AND TRIM(t.ts_security_com) = ?'; }
        $types = ($enduser !== '' && $security !== '') ? 'ss' : 's';
        $params = ($enduser !== '' && $security !== '') ? array($enduser, $security) : array($key);

        $rows = mn_aj_rows($connect, 'SELECT t.ts_id, t.ts_mtn_number, t.ts_date, t.ts_enduser_com, t.ts_security_com, t.ts_report_name, t.ts_report_tel,'
            . ' t.ts_report_line, t.ts_report_email, t.ts_address FROM transac t WHERE ' . $where . ' ORDER BY t.ts_id DESC LIMIT 40', $types, $params);
        if ($rows) {
            $r0 = $rows[0];
            $ln = trim((string) $r0['ts_report_name']);
            if ($ln !== '') {
                $addr0 = mn_aj_parse_address($r0['ts_address'], $r0['ts_enduser_com'], $r0['ts_security_com']);
                $out['last_job'] = array(
                    'mtn' => trim((string) $r0['ts_mtn_number']),
                    'date' => mn_aj_dmy($r0['ts_date']),
                    'name' => $ln,
                    'tel' => trim((string) $r0['ts_report_tel']),
                    'line' => trim((string) $r0['ts_report_line']),
                    'email' => trim((string) $r0['ts_report_email']),
                    'address' => is_array($addr0) ? $addr0 : null,
                );
            }
        }
        $seenC = array();
        $seenA = array();
        foreach ($rows as $r) {
            $name = trim((string) $r['ts_report_name']);
            $tel = trim((string) $r['ts_report_tel']);
            $ck = mb_strtolower($name . '|' . preg_replace('/\D/', '', $tel), 'UTF-8');
            if ($name !== '' && !isset($seenC[$ck]) && count($out['contacts']) < 6) {
                $seenC[$ck] = true;
                $out['contacts'][] = array('name' => $name, 'tel' => $tel, 'line' => trim((string) $r['ts_report_line']),
                    'email' => trim((string) $r['ts_report_email']), 'last' => mn_aj_dmy($r['ts_date']), 'mtn' => trim($r['ts_mtn_number']));
            }
            $a = mn_aj_parse_address($r['ts_address'], $r['ts_enduser_com'], $r['ts_security_com']);
            if ($a) {
                $ak = mb_strtolower(preg_replace('/\s+/u', '', $a['address']), 'UTF-8');
                if (!isset($seenA[$ak]) && count($out['addresses']) < 4) {
                    $seenA[$ak] = true;
                    $a['last'] = mn_aj_dmy($r['ts_date']);
                    $out['addresses'][] = $a;
                }
            }
        }

        // งานที่ยังเพิ่มเครื่องได้ (กติกาเดียวกับโหมด "เพิ่มอุปกรณ์งานซ่อมเดิม") ของบริษัทนี้เท่านั้น
        foreach (maintenance_add_job_existing_transac_list($connect, $key) as $j) {
            if ($enduser !== '' && trim((string) $j['ts_enduser_com']) !== $enduser) { continue; }
            if ($security !== '' && trim((string) $j['ts_security_com']) !== $security) { continue; }
            $out['jobs'][] = array('ts_id' => (int) $j['ts_id'], 'mtn' => trim((string) $j['ts_mtn_number']), 'date' => mn_aj_dmy($j['ts_date']),
                'ts_enduser_com' => (string) $j['ts_enduser_com'], 'ts_security_com' => (string) $j['ts_security_com']);
            if (count($out['jobs']) >= 3) { break; }
        }

        // เครื่องสำรองที่ยังอยู่กับลูกค้ารายนี้ (ส่งไปแล้ว ยังไม่คืน ไม่ยกเลิก/หาย)
        $sp = mn_aj_rows($connect, 'SELECT s.tsp_id, s.tsp_trp_id, s.tsp_sn, s.tsp_datesend, s.tsp_datereturn, s.tsp_logistics, t.ts_mtn_number, r.trp_status_job'
            . ' FROM transac_spare s JOIN transac t ON t.ts_id = s.tsp_ts_id LEFT JOIN transac_repair r ON r.trp_id = s.tsp_trp_id'
            . ' WHERE ' . $where . ' AND (s.tsp_datereturn IS NULL OR s.tsp_datereturn = \'\' OR s.tsp_datereturn = \'0000-00-00\')'
            . ' AND s.tsp_datesend IS NOT NULL AND s.tsp_datesend <> \'\' AND s.tsp_datesend <> \'0000-00-00\' ORDER BY s.tsp_id DESC LIMIT 20', $types, $params);
        foreach ($sp as $r) {
            $ev = mn_spare_events_for_tsp($connect, (int) $r['tsp_id']);
            $st = mn_spare_state($r, $ev, (string) $r['trp_status_job']);
            if (!in_array($st, array('ship', 'cust', 'wait'), true)) { continue; }
            $out['spares'][] = array('sn' => trim((string) $r['tsp_sn']), 'mtn' => trim((string) $r['ts_mtn_number']), 'sent' => mn_spare_dmy(mn_spare_ymd($r['tsp_datesend'])),
                'state' => mn_spare_state_meta($st)[0]);
        }
        if (!function_exists('mn_customer_blacklist_lookup')) {
            require_once __DIR__ . '/customer_blacklist_helpers.php';
        }
        $bl = mn_customer_blacklist_lookup($connect, $enduser, $security);
        if ($bl) {
            $out['blacklist'] = array(
                'company' => $bl['company'],
                'reason' => $bl['reason'],
                'matched' => $bl['matched'],
            );
        }
        return $out;
    }
}

/**
 * รุ่น → อาการที่ตั้งไว้ (cl_symptom, {id,name}) และเครื่องสำรองที่แนะนำ (ว่าง และอยู่ในคลังนานสุด)
 */
if (!function_exists('mn_aj_product_info')) {
    function mn_aj_product_info($connect, $product)
    {
        $product = trim((string) $product);
        $out = array('symptoms' => array(), 'spare' => null);
        if ($product === '') { return $out; }
        // ปุ่มอาการ = อาการที่ตั้งไว้ของรุ่น (ตั้งค่าระบบ → รายการตรวจเช็ครายรุ่น → อาการ) มี id ให้บันทึกกับใบงาน
        foreach (maintenance_checklist_fetch_symptoms($connect, $product) as $s) {
            $n = trim((string) $s['cs_name']);
            if ($n !== '') { $out['symptoms'][] = array('id' => (int) $s['cs_id'], 'name' => $n); }
        }

        // เครื่องสำรองว่าง: เรียงจากคืนคลังนานสุด (ไม่เคยถูกยืม = นานสุด) ให้หมุนเวียนใช้ทั่วถึง
        list($cond, $val) = mn_aj_spare_like($product);
        $sp = mn_aj_rows($connect, 'SELECT p.sp_sn, p.sp_product_name, MAX(NULLIF(NULLIF(s.tsp_datereturn, \'\'), \'0000-00-00\')) AS last_back'
            . ' FROM spare p LEFT JOIN transac_spare s ON s.tsp_sn = p.sp_sn WHERE p.' . $cond . ' AND p.sp_status = \'blank\''
            . ' GROUP BY p.sp_sn, p.sp_product_name ORDER BY (MAX(NULLIF(NULLIF(s.tsp_datereturn, \'\'), \'0000-00-00\')) IS NOT NULL), last_back ASC, p.sp_sn ASC LIMIT 1', 's', array($val));
        if ($sp) {
            $back = mn_aj_dmy($sp[0]['last_back']);
            $out['spare'] = array('sn' => trim((string) $sp[0]['sp_sn']), 'why' => $back !== '' ? 'คืนคลังตั้งแต่ ' . $back : 'ยังไม่เคยส่งให้ลูกค้า');
        }
        return $out;
    }
}
