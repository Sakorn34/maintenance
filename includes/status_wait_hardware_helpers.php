<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * Helper สำหรับหน้า `status_wait_hardware.php` — ประกอบ SQL แบบ escape, prefetch สำรอง/ติดตาม, และ HTML บล็อกติดต่อลูกค้า
 *
 * องค์ประกอบหลัก:
 * - parse filter จาก `$_GET`
 * - สร้าง SQL รายการหลัก + ดึงแถว
 * - map `transac_spare` / `tracking_history` ต่อ `trp_id` เพื่อลดรอบ query
 */

// ─────────────────────────────────────────────────────────────────
// helpers
// ─────────────────────────────────────────────────────────────────

require_once __DIR__ . '/maintenance_flow_sql_helpers.php';

if (!function_exists('maintenance_wait_hardware_allowed_insurance_values')) {
    /**
     * Purpose:
     * รายค่า `trp_insurance` ที่อนุญาตตอนรับเครื่องซ่อม (`update_wait_hardware` / `save_wait_hardware`)
     *
     * Return value:
     * - array<int, string>
     */
    function maintenance_wait_hardware_allowed_insurance_values()
    {
        return array(
            'อยู่ในประกัน',
            'หมดประกัน',
            'อยู่ในประกันซ่อม',
        );
    }
}

if (!function_exists('maintenance_wait_hardware_is_valid_insurance')) {
    /**
     * Purpose:
     * ตรวจว่าค่าประกันที่ส่งมาจากฟอร์มรับเครื่องถูกต้อง (ห้ามว่างหรือค่านอก whitelist)
     *
     * Parameters สำคัญ:
     * - string $value: ค่าจาก `w_insurance`
     *
     * Return value:
     * - bool
     */
    function maintenance_wait_hardware_is_valid_insurance($value)
    {
        return in_array(trim((string) $value), maintenance_wait_hardware_allowed_insurance_values(), true);
    }
}

if (!function_exists('maintenance_wait_hardware_insurance_option_label')) {
    /**
     * Purpose:
     * ข้อความแสดงใน `<select>` ประกัน — บางค่า DB ใช้ label สั้นกว่าในฟอร์ม
     *
     * Parameters สำคัญ:
     * - string $value: ค่า `trp_insurance`
     *
     * Return value:
     * - string
     */
    function maintenance_wait_hardware_insurance_option_label($value)
    {
        if ($value === 'อยู่ในประกันซ่อม') {
            return 'ประกันซ่อม 3 เดือน';
        }

        return (string) $value;
    }
}

if (!function_exists('maintenance_wait_hardware_status_literal')) {
    /**
     * Purpose:
     * คืนข้อความสถานะงานที่หน้านี้แสดง (ต้องตรงกับค่าใน `transac_repair.trp_status_job`)
     *
     * Parameters สำคัญ:
     * - ไม่มี
     *
     * Return value:
     * - string ข้อความสถานะ UTF-8
     */
    function maintenance_wait_hardware_status_literal()
    {
        return 'รอเครื่องซ่อม';
    }
}

if (!function_exists('maintenance_wait_hardware_parse_get_filters')) {
    /**
     * Purpose:
     * อ่านและตัดช่องว่าง filter จาก query string
     *
     * Parameters สำคัญ:
     * - array $get: มักส่ง `$_GET`
     *
     * Return value:
     * - array คีย์ `company`, `product` (string)
     */
    function maintenance_wait_hardware_parse_get_filters(array $get)
    {
        $company = isset($get['company']) ? trim((string) $get['company']) : '';
        $product = isset($get['product']) ? trim((string) $get['product']) : '';

        return array('company' => $company, 'product' => $product);
    }
}

if (!function_exists('maintenance_wait_hardware_build_list_sql')) {
    /**
     * Purpose:
     * ประกอบ SELECT รายการ transac + transac_repair ตามสถานะและ filter บริษัท/สินค้า (escape ผ่าน mysqli)
     *
     * Parameters สำคัญ:
     * - mysqli $connect: connection (ตัวแปร `$connect` จาก bootstrap)
     * - string $company: ค่า filter บริษัท (ว่าง = ไม่กรอง)
     * - string $product: ค่า filter สินค้า (ว่าง = ไม่กรอง; ถ้ามี company จะไม่ใช้ product)
     *
     * Return value:
     * - string คำสั่ง SQL
     */
    function maintenance_wait_hardware_build_list_sql($connect, $company, $product)
    {
        $status = maintenance_wait_hardware_status_literal();
        $st = mysqli_real_escape_string($connect, $status);
        $sql = "SELECT * FROM transac INNER JOIN transac_repair ON transac.ts_id = transac_repair.trp_ts_id "
            . "WHERE transac_repair.trp_status_job = '" . $st . "' ";
        if ($company !== '') {
            $c = mysqli_real_escape_string($connect, $company);
            $sql .= "AND (transac.ts_enduser_com = '" . $c . "' OR transac.ts_security_com = '" . $c . "') ";
        } elseif ($product !== '') {
            $p = mysqli_real_escape_string($connect, $product);
            $sql .= "AND transac_repair.trp_product = '" . $p . "' ";
        }

        return $sql;
    }
}

if (!function_exists('maintenance_wait_hardware_fetch_join_rows')) {
    /**
     * Purpose:
     * รัน SQL รายการหลักแล้วคืนเป็น array ของแถว
     *
     * Parameters สำคัญ:
     * - mysqli $connect: connection (ตัวแปร `$connect` จาก bootstrap)
     * - string $sql: SELECT
     *
     * Return value:
     * - array ของ array แถวผลลัพธ์
     */
    function maintenance_wait_hardware_fetch_join_rows($connect, $sql)
    {
        $rows = array();
        $exe = mysqli_query($connect, $sql);
        if ($exe === false) {
            if (function_exists('maintenance_new_db_fail')) {
                maintenance_new_db_fail('status_wait_hardware: Error Query [' . $sql . ']: ' . mysqli_error($connect));
            }
            exit('Error Query [' . htmlspecialchars($sql, ENT_QUOTES, 'UTF-8') . ']: ' . htmlspecialchars(mysqli_error($connect), ENT_QUOTES, 'UTF-8'));
        }
        while ($r = mysqli_fetch_array($exe, MYSQLI_ASSOC)) {
            $rows[] = $r;
        }
        mysqli_free_result($exe);

        return $rows;
    }
}

if (!function_exists('maintenance_wait_hardware_prefetch_spare_by_trp_ids')) {
    /**
     * Purpose:
     * ดึงแถว `transac_spare` ตามรายการ `trp_id` (แถวแรกต่อ id ถ้ามีหลายแถว)
     *
     * Parameters สำคัญ:
     * - mysqli $connect: connection (ตัวแปร `$connect` จาก bootstrap)
     * - array $trp_ids: รายการ int trp_id
     *
     * Return value:
     * - array map `trp_id` => แถว spare (หรือไม่มีคีย์ถ้าไม่พบ)
     */
    function maintenance_wait_hardware_prefetch_spare_by_trp_ids($connect, array $trp_ids)
    {
        $map = array();
        $ids = array();
        foreach ($trp_ids as $id) {
            $n = (int) $id;
            if ($n > 0) {
                $ids[$n] = true;
            }
        }
        $list = array_keys($ids);
        if ($list === array()) {
            return $map;
        }
        $in = implode(',', $list);
        $sql = 'SELECT * FROM transac_spare WHERE tsp_trp_id IN (' . $in . ')';
        $exe = mysqli_query($connect, $sql);
        if ($exe === false) {
            return $map;
        }
        while ($r = mysqli_fetch_array($exe, MYSQLI_ASSOC)) {
            $tid = isset($r['tsp_trp_id']) ? (int) $r['tsp_trp_id'] : 0;
            if ($tid > 0 && !isset($map[$tid])) {
                $map[$tid] = $r;
            }
        }
        mysqli_free_result($exe);

        return $map;
    }
}

if (!function_exists('maintenance_wait_hardware_prefetch_tracking_latest_by_trp_ids')) {
    /**
     * Purpose:
     * ดึงแถวติดตามล่าสุดต่อ `trp_id` โดยเรียง `th_date_nextdue` DESC แล้วเก็บแถวแรกต่อ id
     *
     * Parameters สำคัญ:
     * - mysqli $connect: connection (ตัวแปร `$connect` จาก bootstrap)
     * - array $trp_ids: รายการ int trp_id
     *
     * Return value:
     * - array map `trp_id` => แถว tracking_history
     */
    function maintenance_wait_hardware_prefetch_tracking_latest_by_trp_ids($connect, array $trp_ids)
    {
        $map = array();
        $ids = array();
        foreach ($trp_ids as $id) {
            $n = (int) $id;
            if ($n > 0) {
                $ids[$n] = true;
            }
        }
        $list = array_keys($ids);
        if ($list === array()) {
            return $map;
        }
        $in = implode(',', $list);
        $sql = 'SELECT * FROM tracking_history WHERE th_trp_id IN (' . $in . ') ORDER BY th_date_nextdue DESC';
        $exe = mysqli_query($connect, $sql);
        if ($exe === false) {
            return $map;
        }
        while ($r = mysqli_fetch_array($exe, MYSQLI_ASSOC)) {
            $tid = isset($r['th_trp_id']) ? (int) $r['th_trp_id'] : 0;
            if ($tid > 0 && !isset($map[$tid])) {
                $map[$tid] = $r;
            }
        }
        mysqli_free_result($exe);

        return $map;
    }
}

if (!function_exists('maintenance_wait_hardware_prefetch_tracking_count_by_trp_ids')) {
    /**
     * Purpose:
     * นับจำนวนแถว `tracking_history` ต่อ `trp_id` (ใช้แสดง「ติดตามแล้ว N ครั้ง」บนการ์ดรายการ)
     *
     * Parameters สำคัญ:
     * - mysqli $connect: connection
     * - array $trp_ids: รายการ int trp_id
     *
     * Return value:
     * - array map `trp_id` => int จำนวนครั้ง
     */
    function maintenance_wait_hardware_prefetch_tracking_count_by_trp_ids($connect, array $trp_ids)
    {
        $map = array();
        $list = array();
        foreach ($trp_ids as $id) {
            $n = (int) $id;
            if ($n > 0) {
                $list[$n] = true;
            }
        }
        $ids = array_keys($list);
        if ($ids === array()) {
            return $map;
        }
        $in = implode(',', $ids);
        $sql = 'SELECT th_trp_id, COUNT(*) AS cnt FROM tracking_history WHERE th_trp_id IN (' . $in . ') GROUP BY th_trp_id';
        $exe = mysqli_query($connect, $sql);
        if ($exe === false) {
            return $map;
        }
        while ($r = mysqli_fetch_array($exe, MYSQLI_ASSOC)) {
            $tid = isset($r['th_trp_id']) ? (int) $r['th_trp_id'] : 0;
            $cnt = isset($r['cnt']) ? (int) $r['cnt'] : 0;
            if ($tid > 0 && $cnt > 0) {
                $map[$tid] = $cnt;
            }
        }
        mysqli_free_result($exe);

        return $map;
    }
}

if (!function_exists('maintenance_wait_hardware_rail_track_parts')) {
    /**
     * Purpose:
     * ข้อความกล่อง rail ใต้「อายุงาน」— จำนวนครั้งติดตาม + ระยะเวลารอลูกค้าส่งเครื่อง
     *
     * Parameters สำคัญ:
     * - track_count: จำนวนครั้งในประวัติติดตาม
     * - wait_age: ข้อความระยะรอ (เดียวกับป้ายอายุงานซ้าย เช่น 3 ปี 8 เดือน)
     * - due_ymd: วัน next due ล่าสุด (Y-m-d หรือ '')
     * - today_ymd: วันนี้ Y-m-d
     *
     * Return value:
     * - array คีย์ line1, line2_label, line2_age, tone (is-none|is-warn|is-bad)
     */
    function maintenance_wait_hardware_rail_track_parts($track_count, $wait_age, $due_ymd, $today_ymd)
    {
        $track_count = (int) $track_count;
        $tone = 'is-none';
        $due_ymd = trim((string) $due_ymd);
        $today_ymd = trim((string) $today_ymd);
        if ($due_ymd !== '' && $today_ymd !== '' && $due_ymd < $today_ymd) {
            $tone = 'is-bad';
        } elseif ($due_ymd !== '' && $today_ymd !== '' && $due_ymd === $today_ymd) {
            $tone = 'is-warn';
        }
        $line1 = $track_count > 0
            ? 'ติดตามแล้ว ' . $track_count . "\xC2\xA0ครั้ง"
            : 'ยังไม่เคยติดตาม';
        $wait_age = trim((string) $wait_age);
        $line2_age = ($wait_age !== '' && $wait_age !== '-') ? $wait_age : '';

        return array(
            'line1' => $line1,
            'line2_label' => 'รอเครื่องส่งมา',
            'line2_age' => $line2_age,
            'tone' => $tone,
        );
    }
}

if (!function_exists('maintenance_wait_hardware_urgent_flags')) {
    /**
     * Purpose:
     * ตรวจว่ารายการรอรับเครื่องเข้าเงื่อนไข「เร่งติดตาม」— รอส่งเครื่องเกิน 7 วัน หรือถึงกำหนดติดตามครั้งถัดไป
     *
     * Parameters สำคัญ:
     * - int $wait_days: จำนวนวันรอนับจากวันรับเรื่อง (-1 ถ้าไม่มีวันเริ่ม)
     * - bool $is_follow_due: ถึง/เลยวัน next due จาก tracking
     *
     * Return value:
     * - array คีย์ is_wait_long, is_urgent
     */
    function maintenance_wait_hardware_urgent_flags($wait_days, $is_follow_due)
    {
        $wait_days = (int) $wait_days;
        $is_wait_long = $wait_days > 7;
        $is_follow_due = (bool) $is_follow_due;

        return array(
            'is_wait_long' => $is_wait_long,
            'is_urgent' => $is_wait_long || $is_follow_due,
        );
    }
}

if (!function_exists('maintenance_wait_hardware_pickup_due_from_contact')) {
    /**
     * Purpose:
     * อ่านวันนัดเข้ารับจากข้อความ `trp_contact_pickup` (บรรทัด「วันที่นัด :」ใน popup)
     *
     * Parameters สำคัญ:
     * - string $contact: ค่า `trp_contact_pickup` (อาจมี `<br>`)
     *
     * Return value:
     * - string วันที่รูปแบบ d/m/Y หรือ '' ถ้าไม่พบ/แปลงไม่ได้
     */
    function maintenance_wait_hardware_pickup_due_from_contact($contact)
    {
        $contact = trim(maintenance_flow_db_text_to_utf8((string) $contact));
        if ($contact === '') {
            return '';
        }
        $chunks = preg_split('/<br\s*\/?>/i', $contact);
        foreach ($chunks as $chunk) {
            $line = trim(strip_tags((string) $chunk));
            if ($line === '') {
                continue;
            }
            if (preg_match('/^วันที่นัด\s*[:：]\s*(.+)$/u', $line, $m)) {
                return maintenance_flow_format_date_th(trim($m[1]));
            }
        }

        return '';
    }
}

if (!function_exists('maintenance_wait_hardware_contact_html')) {
    /**
     * Purpose:
     * สร้าง HTML คอลัมน์บริษัท/ผู้แจ้ง (เทียบ logic เดิมใน old_system แต่ใช้ UTF-8 + escape)
     *
     * Parameters สำคัญ:
     * - array $row: แถว join ที่มี ts_enduser_com, ts_security_com, ts_report_name, ts_report_tel
     *
     * Return value:
     * - string HTML
     */
    function maintenance_wait_hardware_contact_html(array $row)
    {
        require_once __DIR__ . '/status_logistic_helpers.php';
        $eu = maintenance_status_logistic_normalize_company_label(
            isset($row['ts_enduser_com']) ? $row['ts_enduser_com'] : '',
            array('utf8' => true)
        );
        $sec = maintenance_status_logistic_normalize_company_label(
            isset($row['ts_security_com']) ? $row['ts_security_com'] : '',
            array('utf8' => true)
        );
        $block = maintenance_status_logistic_company_names_html($eu, $sec);
        $block .= maintenance_status_logistic_h(maintenance_flow_db_text_to_utf8(isset($row['ts_report_name']) ? $row['ts_report_name'] : '')) . '  ';
        $block .= maintenance_status_logistic_h(maintenance_flow_db_text_to_utf8(isset($row['ts_report_tel']) ? $row['ts_report_tel'] : '')) . '<br>';

        return $block;
    }
}

if (!function_exists('maintenance_wait_hardware_popup_contact_grid_html')) {
    /**
     * Purpose:
     * HTML สรุปลูกค้าใน popup (pickup / tracking) — หัวบริษัทเต็มความกว้าง แล้วสองคอลัมน์ผู้ติดต่อ / สินค้า
     *
     * Parameters สำคัญ:
     * - array $row: แถว join ที่มี ts_enduser_com, ts_security_com, ts_report_name, ts_report_tel
     * - string $product: ชื่อรุ่น (plain — จะ escape ใน helper)
     * - string $sn: S/N ถ้ามี (ว่างได้)
     *
     * Return value:
     * - string HTML
     */
    function maintenance_wait_hardware_popup_contact_grid_html(array $row, $product = '', $sn = '')
    {
        require_once __DIR__ . '/status_logistic_helpers.php';
        $eu = maintenance_status_logistic_normalize_company_label(
            isset($row['ts_enduser_com']) ? $row['ts_enduser_com'] : '',
            array('utf8' => true)
        );
        $sec = maintenance_status_logistic_normalize_company_label(
            isset($row['ts_security_com']) ? $row['ts_security_com'] : '',
            array('utf8' => true)
        );
        $name = trim(maintenance_flow_db_text_to_utf8(isset($row['ts_report_name']) ? $row['ts_report_name'] : ''));
        $tel = trim(maintenance_flow_db_text_to_utf8(isset($row['ts_report_tel']) ? $row['ts_report_tel'] : ''));
        $prod = trim((string) $product);
        $sn = trim((string) $sn);

        $html = '<div class="mn-flow-contact-summary">';
        $html .= '<div class="mn-flow-contact-summary__head">';
        if ($eu !== '') {
            $html .= '<div class="mn-flow-contact-summary__eu"><span class="mn-company-enduser">' . maintenance_status_logistic_h($eu) . '</span></div>';
        }
        if ($sec !== '') {
            $html .= '<div class="mn-flow-contact-summary__sec"><span class="mn-company-security">' . maintenance_status_logistic_h($sec) . '</span></div>';
        }
        if ($eu === '' && $sec === '') {
            $html .= '<span class="mn-flow-contact-summary__muted">—</span>';
        }
        $html .= '</div>';

        $html .= '<div class="mn-flow-contact-summary__cols">';
        $html .= '<div class="mn-flow-contact-summary__col">';
        $html .= '<span class="mn-flow-contact-summary__lbl">ผู้ติดต่อ</span>';
        $html .= '<div class="mn-flow-contact-summary__val">';
        $html .= $name !== '' ? '<span class="mn-flow-contact-summary__name">' . maintenance_status_logistic_h($name) . '</span>' : '<span class="mn-flow-contact-summary__muted">—</span>';
        if ($tel !== '') {
            $html .= '<span class="mn-flow-contact-summary__tel">' . maintenance_status_logistic_h($tel) . '</span>';
        }
        $html .= '</div></div>';

        $html .= '<div class="mn-flow-contact-summary__col is-product">';
        $html .= '<span class="mn-flow-contact-summary__lbl">สินค้า</span>';
        if ($prod !== '' || $sn !== '') {
            $html .= '<span class="mn-flow-prod-box">';
            if ($prod !== '') {
                $html .= '<span class="mn-flow-prod-box__model">' . maintenance_status_logistic_h($prod) . '</span>';
            }
            if ($sn !== '') {
                $html .= '<span class="mn-flow-prod-box__sn">' . maintenance_status_logistic_h($sn) . '</span>';
            }
            $html .= '</span>';
        } else {
            $html .= '<span class="mn-flow-contact-summary__muted">—</span>';
        }
        $html .= '</div>';
        $html .= '</div></div>';

        return $html;
    }
}

if (!function_exists('maintenance_wait_hardware_contact_plain_for_spare')) {
    /**
     * Purpose:
     * ข้อความ plain สำหรับส่งต่อ `edit_spare` (ไม่มี span สี) — ใช้ในช่อง hidden
     *
     * Parameters สำคัญ:
     * - array $row: แถว join เดียวกับ `maintenance_wait_hardware_contact_html`
     *
     * Return value:
     * - string ข้อความ plain
     */
    function maintenance_wait_hardware_contact_plain_for_spare(array $row)
    {
        require_once __DIR__ . '/status_logistic_helpers.php';
        $eu = trim(maintenance_flow_db_text_to_utf8(isset($row['ts_enduser_com']) ? $row['ts_enduser_com'] : ''));
        $sec = trim(maintenance_flow_db_text_to_utf8(isset($row['ts_security_com']) ? $row['ts_security_com'] : ''));
        $parts = array();
        if ($eu !== '') {
            $parts[] = maintenance_status_logistic_strip_company_prefix($eu);
        }
        if ($sec !== '') {
            $parts[] = maintenance_status_logistic_strip_company_prefix($sec);
        }
        $line = implode("\n", $parts);
        $line .= "\n" . maintenance_flow_db_text_to_utf8(isset($row['ts_report_name']) ? $row['ts_report_name'] : '') . '  '
            . maintenance_flow_db_text_to_utf8(isset($row['ts_report_tel']) ? $row['ts_report_tel'] : '');

        return $line;
    }
}

if (!function_exists('maintenance_wait_hardware_tracking_title_attr')) {
    /**
     * Purpose:
     * ประกอบข้อความ `title` ของลิงก์ติดตาม (หลายบรรทัด)
     *
     * Parameters สำคัญ:
     * - array $th: แถว tracking_history หรือแถวว่าง
     *
     * Return value:
     * - string ข้อความสำหรับ attribute title (ไม่มี HTML)
     */
    function maintenance_wait_hardware_tracking_title_attr(array $th)
    {
        if ($th === array()) {
            return '';
        }
        $lines = array();
        $lines[] = 'ติดตามล่าสุด :: ' . (isset($th['th_date_tracking']) ? (string) $th['th_date_tracking'] : '');
        $lines[] = 'ติดตามครั้งถัดไป :: ' . (isset($th['th_date_nextdue']) ? (string) $th['th_date_nextdue'] : '');
        $lines[] = 'เรื่องที่ตาม :: ' . (isset($th['th_status_job']) ? (string) $th['th_status_job'] : '');
        $lines[] = 'รายละเอียด :: ' . (isset($th['th_detail']) ? (string) $th['th_detail'] : '');
        $lines[] = 'ผู้ติดตาม :: ' . (isset($th['th_user']) ? (string) $th['th_user'] : '');

        return implode("\n", $lines);
    }
}

if (!function_exists('maintenance_wait_hardware_machine_age_text')) {
    /**
     * Purpose:
     * ข้อความอายุเครื่องสำหรับการ์ดรายการ — ใช้ `trp_repair_age` ถ้ามี ไม่งั้นคำนวณจาก `trp_buy_date`
     *
     * Parameters สำคัญ:
     * - array $row: แถว join transac + transac_repair
     * - callable $to_utf8: fn(array $row, string $key): string
     * - callable $to_ymd: fn(mixed $raw): string คืน Y-m-d หรือ ''
     *
     * Return value:
     * - string ข้อความอายุ (เช่น `2 ปี 3 เดือน`) หรือว่างถ้าไม่ทราบ
     */
    function maintenance_wait_hardware_machine_age_text(array $row, $to_utf8, $to_ymd)
    {
        $stored = trim($to_utf8($row, 'trp_repair_age'));
        if ($stored !== '' && $stored !== '-') {
            return $stored;
        }
        $buy_ymd = $to_ymd(isset($row['trp_buy_date']) ? $row['trp_buy_date'] : '');
        if ($buy_ymd === '') {
            return '';
        }
        require_once __DIR__ . '/cal_lifetime_helpers.php';
        return trim(maintenance_cal_lifetime_plain_from_buy_date($buy_ymd));
    }
}

if (!function_exists('maintenance_wait_hardware_card_media_slot_html')) {
    /**
     * Purpose:
     * ช่องรูปอาการเครื่องเสียบนการ์ดรายการ — จาก `cl_job_media` (ผ่าน `mn_jm_out`)
     *
     * Parameters สำคัญ:
     * - media: รายการไฟล์แนบตอนเปิดใบซ่อม
     *
     * Return value:
     * - string HTML ปลอดภัยสำหรับ echo ใน `.mn-wh-title`
     */
    function maintenance_wait_hardware_card_media_slot_html(array $media)
    {
        require_once __DIR__ . '/status_logistic_helpers.php';
        $h = 'maintenance_status_logistic_h';
        $images = array();
        $videos = array();
        foreach ($media as $m) {
            if (!is_array($m)) {
                continue;
            }
            $kind = isset($m['kind']) ? (string) $m['kind'] : '';
            if ($kind === 'image' && !empty($m['thumb']) && !empty($m['url'])) {
                $images[] = $m;
            } elseif ($kind === 'video' && !empty($m['url'])) {
                $videos[] = $m;
            }
        }
        if ($images === array() && $videos === array()) {
            return '<div class="mn-wh-media-slot is-empty" title="ไม่มีรูปอาการแนบ">'
                . '<span class="mn-wh-media-slot__ph" aria-hidden="true"><i class="fa fa-picture-o"></i></span>'
                . '<span class="mn-wh-media-slot__lbl">รูปอาการ</span></div>';
        }
        if ($images === array() && $videos !== array()) {
            $v0 = $videos[0];
            $more_v = count($videos) - 1;
            $html = '<div class="mn-wh-media-slot is-filled is-video" onclick="event.stopPropagation();" title="วิดีโออาการ">';
            $html .= '<a class="mn-wh-media-slot__link" href="' . $h($v0['url']) . '" target="_blank" rel="noopener noreferrer" title="' . $h(isset($v0['name']) ? $v0['name'] : 'ดูวิดีโอ') . '">';
            $html .= '<span class="mn-wh-media-slot__vid"><i class="fa fa-play" aria-hidden="true"></i></span>';
            if ($more_v > 0) {
                $html .= '<span class="mn-wh-media-slot__more">+' . (int) $more_v . '</span>';
            }
            $html .= '</a></div>';
            return $html;
        }
        $first = $images[0];
        $more = count($images) - 1;
        $caption = isset($first['name']) && $first['name'] !== '' ? $first['name'] : 'ดูรูปอาการ';
        $html = '<div class="mn-wh-media-slot is-filled" onclick="event.stopPropagation();" title="รูปอาการเครื่องเสีย">';
        $html .= '<a class="mn-wh-media-slot__link" href="' . $h($first['url']) . '" target="_blank" rel="noopener noreferrer" title="' . $h($caption) . '">';
        $html .= '<img class="mn-wh-media-slot__img" src="' . $h($first['thumb']) . '" alt="" loading="lazy" decoding="async" />';
        if ($more > 0) {
            $html .= '<span class="mn-wh-media-slot__more">+' . (int) $more . '</span>';
        }
        $html .= '</a></div>';
        return $html;
    }
}

if (!function_exists('maintenance_wait_hardware_sn_suggest')) {
    /**
     * Purpose:
     * ค้นหา S/N ที่ขึ้นต้นตามคำที่พิมพ์ — จากประวัติซ่อมและคลังเครื่องสำรอง (รุ่นเดียวกันก่อน)
     *
     * Parameters สำคัญ:
     * - mysqli $connect: การเชื่อมต่อ maintenance
     * - string $prefix: ข้อความที่ผู้ใช้พิมพ์ (อย่างน้อย 2 ตัว)
     * - string $product: รุ่นเครื่องซ่อมปัจจุบัน (ว่างได้)
     * - int $limit: จำนวนสูงสุด
     *
     * Return value:
     * - array<int, array{sn:string, product:string, source:string}>
     */
    function maintenance_wait_hardware_sn_suggest($connect, $prefix, $product = '', $limit = 12)
    {
        $prefix = trim((string) $prefix);
        if (mb_strlen($prefix, 'UTF-8') < 2) {
            return array();
        }
        if (mb_strlen($prefix, 'UTF-8') > 40) {
            $prefix = mb_substr($prefix, 0, 40, 'UTF-8');
        }
        if (!preg_match('/^[A-Za-z0-9\-_.\/]+$/u', $prefix)) {
            return array();
        }

        require_once __DIR__ . '/add_job_assist_helpers.php';

        $limit = max(1, min(20, (int) $limit));
        $like = $prefix . '%';
        $product = trim((string) $product);
        $seen = array();
        $out = array();

        $push = function ($sn, $prod, $source) use (&$seen, &$out, $limit) {
            $sn = trim((string) $sn);
            if ($sn === '' || stripos($sn, 'Waiting') === 0) {
                return;
            }
            $key = strtoupper($sn);
            if (isset($seen[$key]) || count($out) >= $limit) {
                return;
            }
            $seen[$key] = true;
            $out[] = array(
                'sn' => maintenance_flow_db_text_to_utf8($sn),
                'product' => maintenance_flow_db_text_to_utf8(trim((string) $prod)),
                'source' => $source,
            );
        };

        $lim_sql = (int) ($limit * 2);
        if ($product !== '') {
            $rows = mn_aj_rows(
                $connect,
                'SELECT DISTINCT r.trp_sn, r.trp_product FROM transac_repair r WHERE UPPER(TRIM(r.trp_sn)) LIKE UPPER(?)'
                    . ' AND TRIM(r.trp_product) = ? AND TRIM(r.trp_sn) <> \'\' ORDER BY r.trp_sn LIMIT ' . $lim_sql,
                'ss',
                array($like, $product)
            );
            foreach ($rows as $r) {
                $push($r['trp_sn'], $r['trp_product'], 'ประวัติซ่อม');
            }
            list($sp_cond, $sp_val) = mn_aj_spare_like($product);
            $sp_rows = mn_aj_rows(
                $connect,
                'SELECT sp_sn, sp_product_name FROM spare WHERE ' . $sp_cond . ' AND UPPER(TRIM(sp_sn)) LIKE UPPER(?)'
                    . ' AND TRIM(sp_sn) <> \'\' ORDER BY sp_sn LIMIT ' . $lim_sql,
                'ss',
                array($sp_val, $like)
            );
            foreach ($sp_rows as $r) {
                $push($r['sp_sn'], $r['sp_product_name'], 'คลังสำรอง');
            }
        }

        if (count($out) < $limit) {
            $rows = mn_aj_rows(
                $connect,
                'SELECT DISTINCT r.trp_sn, r.trp_product FROM transac_repair r WHERE UPPER(TRIM(r.trp_sn)) LIKE UPPER(?)'
                    . ' AND TRIM(r.trp_sn) <> \'\' ORDER BY r.trp_sn LIMIT ' . $lim_sql,
                's',
                array($like)
            );
            foreach ($rows as $r) {
                $push($r['trp_sn'], $r['trp_product'], 'ประวัติซ่อม');
            }
        }

        return $out;
    }
}
