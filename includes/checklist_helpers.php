<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * Helper ระบบ Checklist ประเมินอาการรายรุ่น — สร้างตาราง auto, ดึงข้อตรวจ, บันทึกผล, แนะนำรายการ
 *
 * ตาราง: cl_symptom, cl_item, cl_job_header, cl_job_item
 * ทุก ensure_tables เรียกครั้งแรกในทุก request ที่ใช้ checklist เพื่อ auto-migrate
 */

/**
 * อายุแบบนับตามปฏิทินจริง (เหมือน "อายุเครื่อง" ในใบงาน เช่น 1 ปี 10 เดือน 29 วัน)
 * $from / $to = 'Y-m-d' → array(y, m, d, text) หรือ null ถ้าวันที่ไม่ถูกต้อง
 */
if (!function_exists('maintenance_checklist_age')) {
    function maintenance_checklist_age($from, $to)
    {
        $a = DateTime::createFromFormat('!Y-m-d', substr(trim((string) $from), 0, 10));
        $b = DateTime::createFromFormat('!Y-m-d', substr(trim((string) $to), 0, 10));
        if (!$a || !$b) { return null; }
        if ($a > $b) { $b = clone $a; }
        $d = $a->diff($b);
        $parts = array();
        if ($d->y) { $parts[] = $d->y . ' ปี'; }
        if ($d->m) { $parts[] = $d->m . ' เดือน'; }
        if ($d->d || !$parts) { $parts[] = $d->d . ' วัน'; }
        return array('y' => $d->y, 'm' => $d->m, 'd' => $d->d, 'text' => implode(' ', $parts));
    }
}

/** วันที่ใช้นับอายุ = วันที่รับซ่อมของใบงานนี้ (ตรงกับ "อายุเครื่อง" ในแผงข้อมูล) ไม่มีใช้วันนี้ */
if (!function_exists('maintenance_checklist_age_ref_date')) {
    function maintenance_checklist_age_ref_date($receive_date)
    {
        $r = substr(trim((string) $receive_date), 0, 10);
        return DateTime::createFromFormat('!Y-m-d', $r) ? $r : date('Y-m-d');
    }
}

if (!function_exists('maintenance_checklist_auto_result')) {
    /**
     * คำนวณผลอัตโนมัติสำหรับ auto_source items (นับอายุตามปฏิทินถึงวันที่รับซ่อม)
     * - buy_date: อายุเครื่องจากวันที่ซื้อ (เกิน 2 ปี = ไม่ผ่าน)
     * - buy_date_1y: อายุเครื่องจากวันที่ซื้อ (เกิน 1 ปี = ไม่ผ่าน)
     * - last_ma:  ระยะห่างจาก MA เปลี่ยนอะไหล่พื้นฐานครั้งล่าสุด (เฉพาะงานที่ลูกค้าอนุมัติซ่อม) — เครื่องอายุไม่ถึง 2 ปี = N/A
     * Return: array{ result: 'pass'|'fail'|'na', label, detail, near: bool }
     * near = ตั้งแต่เกณฑ์ในหน้า settings (ค่าเริ่มต้น 1 ปี 10 เดือน) ถึงก่อนครบ 2 ปี (ผลยังเป็น pass — หน้าประเมินแสดงสีส้มและแนะนำพิจารณา MA)
     */
    function maintenance_checklist_auto_result($connect, $trp_id, $auto_source)
    {
        $t = (int) $trp_id;
        $stmt = mysqli_prepare($connect, 'SELECT trp_sn, trp_buy_date, trp_receive_date FROM transac_repair WHERE trp_id = ? LIMIT 1');
        if (!$stmt) { return array('result' => 'na', 'label' => 'ไม่พบข้อมูล', 'detail' => ''); }
        mysqli_stmt_bind_param($stmt, 'i', $t);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        if (!$row) { return array('result' => 'na', 'label' => 'ไม่พบข้อมูล', 'detail' => ''); }

        $ref = maintenance_checklist_age_ref_date($row['trp_receive_date']);
        // เกณฑ์ "ใกล้ครบ 2 ปี" (เดือน) ปรับได้ที่หน้า settings — ค่าเริ่มต้น 22 = 1 ปี 10 เดือน
        if (!function_exists('mn_sys_setting')) { require_once __DIR__ . '/system_settings_helpers.php'; }
        $near_months = (int) mn_sys_setting($connect, 'near_2y_months');
        $buy_date = trim((string) $row['trp_buy_date']);
        $buy_age = $buy_date !== '' ? maintenance_checklist_age($buy_date, $ref) : null;

        if ($auto_source === 'buy_date') {
            if ($buy_date === '') { return array('result' => 'na', 'label' => 'ไม่ทราบวันที่ซื้อ', 'detail' => ''); }
            if (!$buy_age) { return array('result' => 'na', 'label' => 'รูปแบบวันที่ไม่ถูกต้อง', 'detail' => $buy_date); }
            $detail = 'อายุ ' . $buy_age['text'] . ' (ซื้อ ' . date('d/m/Y', strtotime($buy_date)) . ')';
            if ($buy_age['y'] >= 2) { return array('result' => 'fail', 'label' => 'เกิน 2 ปี', 'detail' => $detail); }
            $near = $buy_age['y'] * 12 + $buy_age['m'] >= $near_months;
            return array('result' => 'pass', 'label' => $near ? 'ใกล้ครบ 2 ปี' : 'น้อยกว่า 2 ปี', 'detail' => $detail, 'near' => $near);
        }

        if ($auto_source === 'buy_date_1y') {
            if ($buy_date === '') { return array('result' => 'na', 'label' => 'ไม่ทราบวันที่ซื้อ', 'detail' => ''); }
            if (!$buy_age) { return array('result' => 'na', 'label' => 'รูปแบบวันที่ไม่ถูกต้อง', 'detail' => $buy_date); }
            $detail = 'อายุ ' . $buy_age['text'] . ' (ซื้อ ' . date('d/m/Y', strtotime($buy_date)) . ')';
            if ($buy_age['y'] >= 1) { return array('result' => 'fail', 'label' => 'เกิน 1 ปี', 'detail' => $detail); }
            $near = $buy_age['y'] === 0 && $buy_age['m'] >= 10;
            return array('result' => 'pass', 'label' => $near ? 'ใกล้ครบ 1 ปี' : 'น้อยกว่า 1 ปี', 'detail' => $detail, 'near' => $near);
        }

        if ($auto_source === 'last_ma') {
            if ($buy_age && $buy_age['y'] < 2) {
                return array('result' => 'na', 'label' => 'N/A — เครื่องอายุน้อยกว่า 2 ปี', 'detail' => '');
            }
            $sn = trim((string) $row['trp_sn']);
            if ($sn === '') { return array('result' => 'fail', 'label' => 'ไม่พบ Serial Number', 'detail' => ''); }

            // MA ที่ทำจริง = มีรายการ MA ในใบงานและลูกค้าอนุมัติซ่อม (งานที่ไม่อนุมัติ/ยังรอ ไม่นับ)
            $ma = 'MA เปลียนอะไหล่พื้นฐาน';
            $cols = array();
            for ($i = 1; $i <= 10; $i++) { $cols[] = 'trp_repair_no' . $i . ' = ?'; }
            $sql = 'SELECT trp_receive_date, trp_success_date FROM transac_repair'
                . ' WHERE trp_sn = ? AND trp_id <> ? AND TRIM(trp_status_firmma) = \'อนุมัติซ่อม\' AND (' . implode(' OR ', $cols) . ')'
                . ' ORDER BY trp_id DESC LIMIT 1';
            $stmt = mysqli_prepare($connect, $sql);
            if (!$stmt) { return array('result' => 'fail', 'label' => 'ไม่พบประวัติ MA', 'detail' => ''); }
            $params = array_merge(array($sn, $t), array_fill(0, 10, $ma));
            $bind = array($stmt, 'si' . str_repeat('s', 10));
            foreach ($params as $k => $v) { $bind[] = &$params[$k]; }
            call_user_func_array('mysqli_stmt_bind_param', $bind);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            $ma_row = $res ? mysqli_fetch_assoc($res) : null;
            mysqli_stmt_close($stmt);
            if (!$ma_row) { return array('result' => 'fail', 'label' => 'ไม่พบประวัติ MA อะไหล่พื้นฐาน', 'detail' => ''); }

            $ma_date = trim((string) $ma_row['trp_success_date']) !== '' ? $ma_row['trp_success_date'] : $ma_row['trp_receive_date'];
            $ma_age = maintenance_checklist_age($ma_date, $ref);
            if (!$ma_age) { return array('result' => 'fail', 'label' => 'วันที่ MA ไม่ถูกต้อง', 'detail' => (string) $ma_date); }
            $detail = 'MA ล่าสุด ' . date('d/m/Y', strtotime($ma_date)) . ' (' . $ma_age['text'] . ' ที่แล้ว)';
            if ($ma_age['y'] >= 2) { return array('result' => 'fail', 'label' => 'เกิน 2 ปี', 'detail' => $detail); }
            $near = $ma_age['y'] * 12 + $ma_age['m'] >= $near_months;
            return array('result' => 'pass', 'label' => $near ? 'ใกล้ครบ 2 ปี' : 'ไม่เกิน 2 ปี', 'detail' => $detail, 'near' => $near);
        }

        return array('result' => 'na', 'label' => 'ไม่รู้จัก auto_source', 'detail' => '');
    }
}

if (!function_exists('maintenance_checklist_column_exists')) {
    function maintenance_checklist_column_exists($connect, $table, $column)
    {
        $stmt = mysqli_prepare($connect,
            'SELECT COUNT(*) AS n FROM information_schema.columns'
            . ' WHERE table_schema=DATABASE() AND table_name=? AND column_name=?'
        );
        if (!$stmt) { return true; }
        mysqli_stmt_bind_param($stmt, 'ss', $table, $column);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        return $row ? (int) $row['n'] > 0 : true;
    }
}

if (!function_exists('maintenance_checklist_group_rules')) {
    function maintenance_checklist_group_rules()
    {
        return array(
            array('/อายุเครื่อง|ประวัติ MA|^MA /u', 'ข้อมูลเครื่อง / MA'),
            array('/TouchScreen|จอแสดงผล|LUX|หน้าจอ|BackLight/iu', 'หน้าจอ'),
            array('/HDMI/u', 'สาย HDMI'),
            array('/Acrylic/u', 'ตัวเครื่อง / Acrylic'),
            array('/HUB|Port USB/u', 'HUB / USB'),
            array('/กล้อง|Focus/u', 'กล้อง'),
            array('/Adapter|Jack Power|Switch|Step down/u', 'ภาคจ่ายไฟ'),
            array('/Main Board|Crystal|Real Time|Battery/u', 'บอร์ด Main Board (PI)'),
            array('/Micro SD|Write image|Config/u', 'Micro SD / ระบบ'),
            array('/Smart Card|Scanner/u', 'เครื่องอ่านบัตร / สแกน'),
        );
    }
}

/**
 * จัดกลุ่มชิ้นส่วนตั้งต้นจากคำในคำถาม (ใช้ตอน migrate ครั้งแรกเท่านั้น)
 */
if (!function_exists('maintenance_checklist_seed_groups_by_keyword')) {
    function maintenance_checklist_seed_groups_by_keyword($connect, $product)
    {
        $order = array('หน้าจอ', 'สาย HDMI', 'ตัวเครื่อง / Acrylic', 'HUB / USB', 'กล้อง', 'ภาคจ่ายไฟ',
            'บอร์ด Main Board (PI)', 'Micro SD / ระบบ', 'เครื่องอ่านบัตร / สแกน', 'ข้อมูลเครื่อง / MA');
        $ids = array();
        $ins = mysqli_prepare($connect, 'INSERT INTO cl_group (cg_product, cg_name, cg_order) VALUES (?, ?, ?)');
        if (!$ins) { return; }
        foreach ($order as $i => $name) {
            $n = $i + 1;
            mysqli_stmt_bind_param($ins, 'ssi', $product, $name, $n);
            mysqli_stmt_execute($ins);
            $ids[$name] = (int) mysqli_insert_id($connect);
        }
        mysqli_stmt_close($ins);

        $sel = mysqli_prepare($connect, 'SELECT ci_id, ci_question FROM cl_item WHERE ci_product = ?');
        $upd = mysqli_prepare($connect, 'UPDATE cl_item SET ci_group_id = ? WHERE ci_id = ?');
        if (!$sel || !$upd) { return; }
        mysqli_stmt_bind_param($sel, 's', $product);
        mysqli_stmt_execute($sel);
        $res = mysqli_stmt_get_result($sel);
        $rules = maintenance_checklist_group_rules();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            foreach ($rules as $rule) {
                if (preg_match($rule[0], (string) $row['ci_question']) && isset($ids[$rule[1]])) {
                    $gid = $ids[$rule[1]];
                    $cid = (int) $row['ci_id'];
                    mysqli_stmt_bind_param($upd, 'ii', $gid, $cid);
                    mysqli_stmt_execute($upd);
                    break;
                }
            }
        }
        mysqli_stmt_close($sel);
        mysqli_stmt_close($upd);

        $del = mysqli_prepare($connect,
            'DELETE g FROM cl_group g LEFT JOIN cl_item i ON i.ci_group_id = g.cg_id'
            . ' WHERE g.cg_product = ? AND i.ci_id IS NULL'
        );
        if ($del) {
            mysqli_stmt_bind_param($del, 's', $product);
            mysqli_stmt_execute($del);
            mysqli_stmt_close($del);
        }
    }
}

if (!function_exists('maintenance_checklist_ensure_tables')) {
    function maintenance_checklist_ensure_tables($connect)
    {
        static $done = false;
        if ($done) { return; }
        $done = true;

        $col = 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
        $tbl = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        mysqli_query($connect,
            'CREATE TABLE IF NOT EXISTS `cl_symptom` ('
            . '`cs_id` INT NOT NULL AUTO_INCREMENT,'
            . '`cs_product` VARCHAR(100) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`cs_name` VARCHAR(100) ' . $col . ' NOT NULL,'
            . '`cs_order` INT NOT NULL DEFAULT 0,'
            . 'PRIMARY KEY (`cs_id`),'
            . 'INDEX `idx_cs_product` (`cs_product`)'
            . $tbl
        );

        mysqli_query($connect,
            'CREATE TABLE IF NOT EXISTS `cl_group` ('
            . '`cg_id` INT NOT NULL AUTO_INCREMENT,'
            . '`cg_product` VARCHAR(100) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`cg_name` VARCHAR(100) ' . $col . ' NOT NULL,'
            . '`cg_order` INT NOT NULL DEFAULT 0,'
            . '`cg_note` VARCHAR(300) ' . $col . ' NOT NULL DEFAULT \'\','
            . 'PRIMARY KEY (`cg_id`),'
            . 'INDEX `idx_cg_product` (`cg_product`)'
            . $tbl
        );

        mysqli_query($connect,
            'CREATE TABLE IF NOT EXISTS `cl_product` ('
            . '`cp_product` VARCHAR(100) ' . $col . ' NOT NULL,'
            . '`cp_share_from` VARCHAR(100) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`cp_updated_at` VARCHAR(20) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`cp_updated_by` VARCHAR(100) ' . $col . ' NOT NULL DEFAULT \'\','
            . 'PRIMARY KEY (`cp_product`)'
            . $tbl
        );

        mysqli_query($connect,
            'CREATE TABLE IF NOT EXISTS `cl_item` ('
            . '`ci_id` INT NOT NULL AUTO_INCREMENT,'
            . '`ci_product` VARCHAR(100) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`ci_symptom_id` INT NOT NULL DEFAULT 0,'
            . '`ci_group_id` INT NOT NULL DEFAULT 0,'
            . '`ci_step` INT NOT NULL DEFAULT 0,'
            . '`ci_question` VARCHAR(300) ' . $col . ' NOT NULL,'
            . '`ci_rate_on_fail` VARCHAR(200) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`ci_hint` VARCHAR(300) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`ci_unit` VARCHAR(20) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`ci_val_min` DECIMAL(7,2) NULL DEFAULT NULL,'
            . '`ci_val_max` DECIMAL(7,2) NULL DEFAULT NULL,'
            . '`ci_opts` TEXT ' . $col . ' NULL DEFAULT NULL,'
            . '`ci_opt_rates` TEXT ' . $col . ' NULL DEFAULT NULL,'
            . '`ci_opt_colors` VARCHAR(200) ' . $col . ' NULL DEFAULT NULL,'
            . '`ci_multi` TINYINT(1) NOT NULL DEFAULT 0,'
            . '`ci_opt_notes` TEXT ' . $col . ' NULL DEFAULT NULL,'
            . '`ci_opt_groups` VARCHAR(100) ' . $col . ' NULL DEFAULT NULL,'
            . '`ci_opt_photos` VARCHAR(100) ' . $col . ' NULL DEFAULT NULL,'
            . '`ci_opt_hides` TEXT ' . $col . ' NULL DEFAULT NULL,'
            . '`ci_opt_oks` VARCHAR(100) ' . $col . ' NULL DEFAULT NULL,'
            . '`ci_photo_fail` TINYINT(1) NOT NULL DEFAULT 1,'
            . '`ci_auto_source` VARCHAR(50) ' . $col . ' NULL DEFAULT NULL,'
            . '`ci_enabled` TINYINT(1) NOT NULL DEFAULT 1,'
            . 'PRIMARY KEY (`ci_id`),'
            . 'INDEX `idx_product_symptom` (`ci_product`, `ci_symptom_id`)'
            . $tbl
        );

        mysqli_query($connect,
            'CREATE TABLE IF NOT EXISTS `cl_job_header` ('
            . '`ch_id` INT NOT NULL AUTO_INCREMENT,'
            . '`ch_trp_id` INT NOT NULL,'
            . '`ch_symptom_id` INT NOT NULL DEFAULT 0,'
            . '`ch_completed` TINYINT(1) NOT NULL DEFAULT 0,'
            . '`ch_saved_at` VARCHAR(20) ' . $col . ' DEFAULT NULL,'
            . '`ch_saved_by` VARCHAR(100) ' . $col . ' NOT NULL DEFAULT \'\','
            . 'PRIMARY KEY (`ch_id`),'
            . 'UNIQUE KEY `uq_ch_trp` (`ch_trp_id`, `ch_symptom_id`)'
            . $tbl
        );

        mysqli_query($connect,
            'CREATE TABLE IF NOT EXISTS `cl_job_item` ('
            . '`cji_id` INT NOT NULL AUTO_INCREMENT,'
            . '`cji_trp_id` INT NOT NULL,'
            . '`cji_item_id` INT NOT NULL,'
            . '`cji_result` VARCHAR(700) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`cji_note` VARCHAR(200) ' . $col . ' NOT NULL DEFAULT \'\','
            . 'PRIMARY KEY (`cji_id`),'
            . 'UNIQUE KEY `uq_cji` (`cji_trp_id`, `cji_item_id`)'
            . $tbl
        );

        // migrate: widen cji_result to VARCHAR(100)
        $r_res = mysqli_query($connect,
            "SELECT CHARACTER_MAXIMUM_LENGTH AS len FROM information_schema.columns"
            . " WHERE table_schema=DATABASE() AND table_name='cl_job_item' AND column_name='cji_result'"
        );
        $row_res = $r_res ? mysqli_fetch_assoc($r_res) : null;
        if ($row_res && (int) $row_res['len'] < 700) {
            mysqli_query($connect,
                "ALTER TABLE cl_job_item MODIFY COLUMN cji_result VARCHAR(700) " . $col . " NOT NULL DEFAULT ''"
            );
        }

        // migrate: columns ที่เพิ่มทีหลังใน cl_item
        if (!maintenance_checklist_column_exists($connect, 'cl_item', 'ci_unit')) {
            mysqli_query($connect, "ALTER TABLE cl_item ADD COLUMN ci_unit VARCHAR(20) " . $col . " NOT NULL DEFAULT '' AFTER ci_hint");
        }
        if (!maintenance_checklist_column_exists($connect, 'cl_item', 'ci_val_min')) {
            mysqli_query($connect,
                'ALTER TABLE cl_item ADD COLUMN ci_val_min DECIMAL(7,2) NULL DEFAULT NULL AFTER ci_unit,'
                . ' ADD COLUMN ci_val_max DECIMAL(7,2) NULL DEFAULT NULL AFTER ci_val_min'
            );
        }
        if (!maintenance_checklist_column_exists($connect, 'cl_item', 'ci_opts')) {
            mysqli_query($connect, 'ALTER TABLE cl_item ADD COLUMN ci_opts TEXT ' . $col . ' NULL DEFAULT NULL AFTER ci_val_max');
        }
        if (!maintenance_checklist_column_exists($connect, 'cl_item', 'ci_auto_source')) {
            mysqli_query($connect, 'ALTER TABLE cl_item ADD COLUMN ci_auto_source VARCHAR(50) ' . $col . ' NULL DEFAULT NULL AFTER ci_opts');
        }

        // migrate: รายการซ่อมแยกตามตัวเลือก — ค่าเดิมทุกตัวเลือก (ยกเว้นตัวแรก) = ci_rate_on_fail
        if (!maintenance_checklist_column_exists($connect, 'cl_item', 'ci_opt_rates')) {
            mysqli_query($connect, 'ALTER TABLE cl_item ADD COLUMN ci_opt_rates TEXT ' . $col . ' NULL DEFAULT NULL AFTER ci_opts');
            $r_or = mysqli_query($connect,
                "SELECT ci_id, ci_opts, ci_rate_on_fail FROM cl_item WHERE ci_opts IS NOT NULL AND ci_opts <> '' AND ci_unit = ''"
            );
            $upd = mysqli_prepare($connect, 'UPDATE cl_item SET ci_opt_rates = ? WHERE ci_id = ?');
            while ($r_or && $upd && ($row = mysqli_fetch_assoc($r_or))) {
                $n = count(explode('|', (string) $row['ci_opts']));
                $rates = array();
                for ($i = 0; $i < $n; $i++) { $rates[] = $i === 0 ? '' : (string) $row['ci_rate_on_fail']; }
                $json = json_encode($rates, JSON_UNESCAPED_UNICODE);
                $cid = (int) $row['ci_id'];
                mysqli_stmt_bind_param($upd, 'si', $json, $cid);
                mysqli_stmt_execute($upd);
            }
            if ($upd) { mysqli_stmt_close($upd); }
        }

        // ชุดรายการซ่อม: รายการชุด (เช่น MA เปลี่ยนอะไหล่พื้นฐาน) รวมรายการย่อยไว้แล้ว — ถ้าใบงานมีรายการชุด ไม่ต้องส่งรายการย่อยแยก
        mysqli_query($connect,
            'CREATE TABLE IF NOT EXISTS `cl_rate_bundle` ('
            . '`crb_id` INT NOT NULL AUTO_INCREMENT,'
            . '`crb_product` VARCHAR(100) ' . $col . ' NOT NULL,'
            . '`crb_bundle` VARCHAR(255) ' . $col . ' NOT NULL,'
            . '`crb_member` VARCHAR(255) ' . $col . ' NOT NULL,'
            . 'PRIMARY KEY (`crb_id`),'
            . 'INDEX `idx_crb_product` (`crb_product`)'
            . $tbl
        );

        // เหตุผลทางเทคนิคของรายการซ่อม — ใช้ร่าง "ความเห็นช่าง" ว่าทำไมจึงเสนอเปลี่ยนอะไหล่นี้
        mysqli_query($connect,
            'CREATE TABLE IF NOT EXISTS `cl_rate_reason` ('
            . '`crr_id` INT NOT NULL AUTO_INCREMENT,'
            . '`crr_product` VARCHAR(100) ' . $col . ' NOT NULL,'
            . '`crr_rate` VARCHAR(255) ' . $col . ' NOT NULL,'
            . '`crr_reason` TEXT ' . $col . ' NOT NULL,'
            . 'PRIMARY KEY (`crr_id`),'
            . 'INDEX `idx_crr_product` (`crr_product`)'
            . $tbl
        );

        // ชื่อรายการซ่อมสำหรับเอกสาร (ใบประเมิน / ใบเสนอราคา) — ไม่แตะชื่อในฟอร์มใบงาน
        mysqli_query($connect,
            'CREATE TABLE IF NOT EXISTS `cl_rate_doc` ('
            . '`crd_id` INT NOT NULL AUTO_INCREMENT,'
            . '`crd_product` VARCHAR(100) ' . $col . ' NOT NULL,'
            . '`crd_rate` VARCHAR(255) ' . $col . ' NOT NULL,'
            . '`crd_text_assess` VARCHAR(500) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`crd_text_qv` VARCHAR(500) ' . $col . ' NOT NULL DEFAULT \'\','
            . 'PRIMARY KEY (`crd_id`),'
            . 'UNIQUE KEY `uk_crd_product_rate` (`crd_product`, `crd_rate`(191))'
            . $tbl
        );

        // ชื่อหัวข้อตรวจในใบประเมิน (cgd_group_id = 0 สำหรับข้อที่ไม่มีกลุ่ม)
        mysqli_query($connect,
            'CREATE TABLE IF NOT EXISTS `cl_group_doc` ('
            . '`cgd_id` INT NOT NULL AUTO_INCREMENT,'
            . '`cgd_product` VARCHAR(100) ' . $col . ' NOT NULL,'
            . '`cgd_group_id` INT NOT NULL DEFAULT 0,'
            . '`cgd_text_assess` VARCHAR(500) ' . $col . ' NOT NULL DEFAULT \'\','
            . 'PRIMARY KEY (`cgd_id`),'
            . 'UNIQUE KEY `uk_cgd_product_group` (`cgd_product`, `cgd_group_id`)'
            . $tbl
        );

        // ชื่อข้อตรวจและคำตอบในใบประเมิน (cid_opt_assess = JSON array ต่อลำดับตัวเลือก)
        mysqli_query($connect,
            'CREATE TABLE IF NOT EXISTS `cl_item_doc` ('
            . '`cid_id` INT NOT NULL AUTO_INCREMENT,'
            . '`cid_product` VARCHAR(100) ' . $col . ' NOT NULL,'
            . '`cid_ci_id` INT NOT NULL,'
            . '`cid_title_assess` VARCHAR(500) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`cid_pass_assess` VARCHAR(500) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`cid_fail_assess` VARCHAR(500) ' . $col . ' NOT NULL DEFAULT \'\','
            . '`cid_opt_assess` TEXT ' . $col . ' NULL DEFAULT NULL,'
            . 'PRIMARY KEY (`cid_id`),'
            . 'UNIQUE KEY `uk_cid_product_item` (`cid_product`, `cid_ci_id`)'
            . $tbl
        );

        // migrate: สีของแต่ละตัวเลือก + ตัวเลือกแบบเลือกได้หลายค่า
        if (!maintenance_checklist_column_exists($connect, 'cl_item', 'ci_opt_colors')) {
            mysqli_query($connect, 'ALTER TABLE cl_item ADD COLUMN ci_opt_colors VARCHAR(200) ' . $col . ' NULL DEFAULT NULL AFTER ci_opt_rates');
        }
        if (!maintenance_checklist_column_exists($connect, 'cl_item', 'ci_multi')) {
            mysqli_query($connect, 'ALTER TABLE cl_item ADD COLUMN ci_multi TINYINT(1) NOT NULL DEFAULT 0 AFTER ci_opt_colors');
        }
        // migrate: ข้อความเริ่มต้นของช่องรายละเอียด (JSON array ตามลำดับตัวเลือก)
        if (!maintenance_checklist_column_exists($connect, 'cl_item', 'ci_opt_notes')) {
            mysqli_query($connect, 'ALTER TABLE cl_item ADD COLUMN ci_opt_notes TEXT ' . $col . ' NULL DEFAULT NULL AFTER ci_multi');
        }
        // migrate: กลุ่มตัวเลือกที่เลือกได้ข้อเดียว (JSON array ตามลำดับตัวเลือก 0 = ไม่มีกลุ่ม)
        if (!maintenance_checklist_column_exists($connect, 'cl_item', 'ci_opt_groups')) {
            mysqli_query($connect, 'ALTER TABLE cl_item ADD COLUMN ci_opt_groups VARCHAR(100) ' . $col . ' NULL DEFAULT NULL AFTER ci_opt_notes');
        }
        // migrate: การแนบรูปต่อคำตอบ (0 ไม่แนบ / 1 แนบได้ / 2 ต้องแนบ) — ตัวเลือก: JSON array · ผ่าน/ไม่ผ่าน, ค่าตัวเลข: ci_photo_fail
        if (!maintenance_checklist_column_exists($connect, 'cl_item', 'ci_opt_photos')) {
            mysqli_query($connect, 'ALTER TABLE cl_item ADD COLUMN ci_opt_photos VARCHAR(100) ' . $col . ' NULL DEFAULT NULL AFTER ci_opt_groups');
        }
        // migrate: กฎซ่อนข้อ — เลือกคำตอบนี้แล้วซ่อนข้อตรวจอื่น: JSON array ต่อคำตอบ เช่น [[],[],[12,15]]
        if (!maintenance_checklist_column_exists($connect, 'cl_item', 'ci_opt_hides')) {
            mysqli_query($connect, 'ALTER TABLE cl_item ADD COLUMN ci_opt_hides TEXT ' . $col . ' NULL DEFAULT NULL AFTER ci_opt_photos');
        }
        // migrate: คำตอบที่นับเป็นผลปกติ (นอกจากตัวเลือกแรก) เช่น "ไม่มีมา" — JSON array 0/1 ตามลำดับตัวเลือก
        if (!maintenance_checklist_column_exists($connect, 'cl_item', 'ci_opt_oks')) {
            mysqli_query($connect, 'ALTER TABLE cl_item ADD COLUMN ci_opt_oks VARCHAR(100) ' . $col . ' NULL DEFAULT NULL AFTER ci_opt_hides');
        }
        if (!maintenance_checklist_column_exists($connect, 'cl_item', 'ci_photo_fail')) {
            mysqli_query($connect, 'ALTER TABLE cl_item ADD COLUMN ci_photo_fail TINYINT(1) NOT NULL DEFAULT 1 AFTER ci_opt_photos');
        }

        // migrate: อาการแยกตามรุ่น — อาการเดิมทั้งหมดใช้กับ bitVisitor Plus
        if (!maintenance_checklist_column_exists($connect, 'cl_symptom', 'cs_product')) {
            mysqli_query($connect,
                "ALTER TABLE cl_symptom ADD COLUMN cs_product VARCHAR(100) " . $col . " NOT NULL DEFAULT '' AFTER cs_id,"
                . " ADD INDEX idx_cs_product (cs_product)"
            );
            mysqli_query($connect, "UPDATE cl_symptom SET cs_product = 'bitVisitor Plus' WHERE cs_product = ''");
        }

        // migrate: กลุ่มชิ้นส่วน — จัดกลุ่มตั้งต้นให้รุ่นที่มีข้อตรวจอยู่แล้ว
        if (!maintenance_checklist_column_exists($connect, 'cl_item', 'ci_group_id')) {
            mysqli_query($connect, 'ALTER TABLE cl_item ADD COLUMN ci_group_id INT NOT NULL DEFAULT 0 AFTER ci_symptom_id');
            $r_p = mysqli_query($connect, 'SELECT DISTINCT ci_product FROM cl_item');
            $prods = array();
            while ($r_p && ($row = mysqli_fetch_assoc($r_p))) { $prods[] = (string) $row['ci_product']; }
            foreach ($prods as $p) { maintenance_checklist_seed_groups_by_keyword($connect, $p); }
        }

        // migrate: widen unique key to (ch_trp_id, ch_symptom_id)
        $r_key = mysqli_query($connect,
            "SELECT COUNT(*) AS n FROM information_schema.statistics"
            . " WHERE table_schema=DATABASE() AND table_name='cl_job_header'"
            . " AND index_name='uq_ch_trp' AND column_name='ch_symptom_id'"
        );
        $key_has_symptom = $r_key ? (int) mysqli_fetch_assoc($r_key)['n'] : 1;
        if ($key_has_symptom === 0) {
            mysqli_query($connect, 'ALTER TABLE cl_job_header DROP INDEX uq_ch_trp');
            mysqli_query($connect, 'ALTER TABLE cl_job_header ADD UNIQUE KEY uq_ch_trp (ch_trp_id, ch_symptom_id)');
        }
    }
}

/**
 * รุ่นที่ใช้ข้อตรวจจริง (ถ้าตั้ง "ใช้ร่วมกับรุ่น" ไว้ จะได้รุ่นต้นทาง)
 */
if (!function_exists('maintenance_checklist_effective_product')) {
    function maintenance_checklist_effective_product($connect, $product)
    {
        $p = trim((string) $product);
        $stmt = mysqli_prepare($connect, 'SELECT cp_share_from FROM cl_product WHERE cp_product = ?');
        if (!$stmt) { return $p; }
        mysqli_stmt_bind_param($stmt, 's', $p);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        $from = $row ? trim((string) $row['cp_share_from']) : '';
        return ($from !== '' && $from !== $p) ? $from : $p;
    }
}

/**
 * ชุดรายการซ่อมของรุ่น (ใช้รุ่นต้นทางถ้าตั้งใช้ร่วม) → array( array('bundle' => ชื่อรายการชุด, 'members' => array(รายการย่อย...)), ... )
 */
if (!function_exists('maintenance_checklist_fetch_bundles')) {
    function maintenance_checklist_fetch_bundles($connect, $product)
    {
        $eff = maintenance_checklist_effective_product($connect, $product);
        $stmt = mysqli_prepare($connect, 'SELECT crb_bundle, crb_member FROM cl_rate_bundle WHERE crb_product = ? ORDER BY crb_id');
        if (!$stmt) { return array(); }
        mysqli_stmt_bind_param($stmt, 's', $eff);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $map = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $map[(string) $row['crb_bundle']][] = (string) $row['crb_member'];
        }
        mysqli_stmt_close($stmt);
        $out = array();
        foreach ($map as $bundle => $members) { $out[] = array('bundle' => $bundle, 'members' => $members); }
        return $out;
    }
}

/**
 * เหตุผลทางเทคนิคของรายการซ่อม (ใช้รุ่นต้นทางถ้าตั้งใช้ร่วม) → array( ชื่อรายการซ่อม => เหตุผล )
 */
if (!function_exists('maintenance_checklist_fetch_rate_reasons')) {
    function maintenance_checklist_fetch_rate_reasons($connect, $product)
    {
        $eff = maintenance_checklist_effective_product($connect, $product);
        $stmt = mysqli_prepare($connect, 'SELECT crr_rate, crr_reason FROM cl_rate_reason WHERE crr_product = ? ORDER BY crr_id');
        if (!$stmt) { return array(); }
        mysqli_stmt_bind_param($stmt, 's', $eff);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            if (trim((string) $row['crr_reason']) !== '') { $out[(string) $row['crr_rate']] = (string) $row['crr_reason']; }
        }
        mysqli_stmt_close($stmt);
        return $out;
    }
}

/**
 * ชื่อรายการซ่อมในเอกสาร (ใบประเมิน / QV) ต่อรุ่น → array( ชื่อระบบ => array('assess' =>, 'qv' =>) )
 */
if (!function_exists('maintenance_checklist_fetch_rate_docs')) {
    function maintenance_checklist_fetch_rate_docs($connect, $product)
    {
        $eff = maintenance_checklist_effective_product($connect, $product);
        $stmt = mysqli_prepare($connect, 'SELECT crd_rate, crd_text_assess, crd_text_qv FROM cl_rate_doc WHERE crd_product = ? ORDER BY crd_id');
        if (!$stmt) { return array(); }
        mysqli_stmt_bind_param($stmt, 's', $eff);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $key = (string) $row['crd_rate'];
            $a = trim((string) $row['crd_text_assess']);
            $q = trim((string) $row['crd_text_qv']);
            if ($a === '' && $q === '') { continue; }
            $out[$key] = array('assess' => $a, 'qv' => $q);
        }
        mysqli_stmt_close($stmt);
        return $out;
    }
}

/**
 * ชื่อหัวข้อตรวจในใบประเมิน → array( group_id => ข้อความ )
 */
if (!function_exists('maintenance_checklist_fetch_group_docs')) {
    function maintenance_checklist_fetch_group_docs($connect, $product)
    {
        $eff = maintenance_checklist_effective_product($connect, $product);
        $stmt = mysqli_prepare($connect, 'SELECT cgd_group_id, cgd_text_assess FROM cl_group_doc WHERE cgd_product = ?');
        if (!$stmt) { return array(); }
        mysqli_stmt_bind_param($stmt, 's', $eff);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $t = trim((string) $row['cgd_text_assess']);
            if ($t === '') { continue; }
            $out[(int) $row['cgd_group_id']] = $t;
        }
        mysqli_stmt_close($stmt);
        return $out;
    }
}

/**
 * ชื่อข้อตรวจและคำตอบในใบประเมิน → array( ci_id => array{title, pass, fail, opts} )
 */
if (!function_exists('maintenance_checklist_fetch_item_docs')) {
    function maintenance_checklist_fetch_item_docs($connect, $product)
    {
        $eff = maintenance_checklist_effective_product($connect, $product);
        $stmt = mysqli_prepare($connect,
            'SELECT cid_ci_id, cid_title_assess, cid_pass_assess, cid_fail_assess, cid_opt_assess FROM cl_item_doc WHERE cid_product = ?');
        if (!$stmt) { return array(); }
        mysqli_stmt_bind_param($stmt, 's', $eff);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) {
            $title = trim((string) $row['cid_title_assess']);
            $pass = trim((string) $row['cid_pass_assess']);
            $fail = trim((string) $row['cid_fail_assess']);
            $opts = json_decode((string) $row['cid_opt_assess'], true);
            if (!is_array($opts)) { $opts = array(); }
            $opts = array_values(array_map(function ($x) { return trim((string) $x); }, $opts));
            if ($title === '' && $pass === '' && $fail === '' && !array_filter($opts)) { continue; }
            $out[(int) $row['cid_ci_id']] = array(
                'title' => $title,
                'pass'  => $pass,
                'fail'  => $fail,
                'opts'  => $opts,
            );
        }
        mysqli_stmt_close($stmt);
        return $out;
    }
}

/**
 * รวมชื่อเอกสารขั้นตอนตรวจสำหรับ boot หน้าประเมิน
 */
if (!function_exists('maintenance_checklist_fetch_checklist_docs')) {
    function maintenance_checklist_fetch_checklist_docs($connect, $product)
    {
        return array(
            'groups' => (object) maintenance_checklist_fetch_group_docs($connect, $product),
            'items'  => (object) maintenance_checklist_fetch_item_docs($connect, $product),
        );
    }
}

if (!function_exists('maintenance_checklist_product_supported')) {
    function maintenance_checklist_product_supported($connect, $product)
    {
        $eff = maintenance_checklist_effective_product($connect, $product);
        if ($eff === '') { return false; }
        $stmt = mysqli_prepare($connect, 'SELECT COUNT(*) AS n FROM cl_item WHERE ci_product = ? AND ci_enabled = 1');
        if (!$stmt) { return false; }
        mysqli_stmt_bind_param($stmt, 's', $eff);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        return $row && (int) $row['n'] > 0;
    }
}

if (!function_exists('maintenance_checklist_fetch_symptoms')) {
    function maintenance_checklist_fetch_symptoms($connect, $product)
    {
        $eff = maintenance_checklist_effective_product($connect, $product);
        $stmt = mysqli_prepare($connect,
            'SELECT cs_id, cs_name FROM cl_symptom WHERE cs_product = ? ORDER BY cs_order ASC, cs_id ASC'
        );
        if (!$stmt) { return array(); }
        mysqli_stmt_bind_param($stmt, 's', $eff);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) { $out[] = $row; }
        mysqli_stmt_close($stmt);
        return $out;
    }
}

/**
 * ข้อตรวจที่เปิดใช้ของรุ่น (ส่งรุ่นที่ resolve แล้ว) เรียงตามกลุ่มชิ้นส่วน แล้วตามลำดับข้อ
 */
if (!function_exists('maintenance_checklist_fetch_items')) {
    function maintenance_checklist_fetch_items($connect, $product, $symptom_id)
    {
        $sql = 'SELECT i.ci_id, i.ci_step, i.ci_question, i.ci_rate_on_fail, i.ci_hint,'
            . ' i.ci_unit, i.ci_val_min, i.ci_val_max, i.ci_opts, i.ci_opt_rates, i.ci_opt_colors, i.ci_multi, i.ci_opt_notes, i.ci_opt_groups, i.ci_opt_photos, i.ci_opt_hides, i.ci_opt_oks, i.ci_photo_fail, i.ci_auto_source, i.ci_group_id,'
            . ' COALESCE(g.cg_name, \'\') AS group_name, COALESCE(g.cg_order, 9999) AS group_order'
            . ' FROM cl_item i'
            . ' LEFT JOIN cl_group g ON g.cg_id = i.ci_group_id'
            . ' WHERE i.ci_product = ? AND i.ci_symptom_id = ? AND i.ci_enabled = 1'
            . ' ORDER BY group_order ASC, i.ci_step ASC, i.ci_id ASC';
        $stmt = mysqli_prepare($connect, $sql);
        if (!$stmt) { return array(); }
        $p = (string) $product;
        $s = (int) $symptom_id;
        mysqli_stmt_bind_param($stmt, 'si', $p, $s);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) { $out[] = $row; }
        mysqli_stmt_close($stmt);
        return $out;
    }
}

/**
 * รายการซ่อมที่ควรแนะนำจากผลตรวจ 1 ข้อ — ข้อแบบเลือกได้หลายค่าเก็บผลเป็น "ตัวเลือกA|ตัวเลือกB"
 */
if (!function_exists('maintenance_checklist_rates_for_result')) {
    function maintenance_checklist_rates_for_result(array $item, $result)
    {
        $result = (string) $result;
        if ($result === '' || $result === 'pass' || $result === 'na') { return array(); }
        $opts = (isset($item['ci_opts']) && $item['ci_opts'] !== null && $item['ci_opts'] !== '')
            ? array_map(function ($o) { return str_replace(':note', '', trim($o)); }, explode('|', (string) $item['ci_opts']))
            : array();
        $has_threshold = isset($item['ci_val_min']) && $item['ci_val_min'] !== null;
        if (!$opts || $has_threshold) {
            $r = $result === 'fail' ? trim((string) $item['ci_rate_on_fail']) : '';
            return $r !== '' ? array($r) : array();
        }
        $picked = !empty($item['ci_multi']) ? explode('|', $result) : array($result);
        $rates = json_decode((string) (isset($item['ci_opt_rates']) ? $item['ci_opt_rates'] : ''), true);
        $out = array();
        foreach ($picked as $label) {
            $idx = array_search($label, $opts, true);
            if ($idx === false || $idx === 0) { continue; }
            $r = is_array($rates) ? (isset($rates[$idx]) ? trim((string) $rates[$idx]) : '') : trim((string) $item['ci_rate_on_fail']);
            if ($r !== '') { $out[] = $r; }
        }
        return $out;
    }
}

if (!function_exists('maintenance_checklist_fetch_all_job_headers')) {
    function maintenance_checklist_fetch_all_job_headers($connect, $trp_id)
    {
        $sql = 'SELECT ch_symptom_id, ch_completed, ch_saved_at, ch_saved_by'
            . ' FROM cl_job_header WHERE ch_trp_id = ? ORDER BY ch_symptom_id ASC';
        $stmt = mysqli_prepare($connect, $sql);
        if (!$stmt) { return array(); }
        $t = (int) $trp_id;
        mysqli_stmt_bind_param($stmt, 'i', $t);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $out = array();
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) { $out[(int) $row['ch_symptom_id']] = $row; }
            mysqli_free_result($res);
        }
        mysqli_stmt_close($stmt);
        return $out;
    }
}

/**
 * ลบผลตรวจของอาการที่ไม่ได้เลือกแล้ว (เคยบันทึกไว้รอบก่อน) — $keep = symptom id ที่ยังเลือกอยู่
 */
if (!function_exists('maintenance_checklist_prune_symptoms')) {
    function maintenance_checklist_prune_symptoms($connect, $trp_id, array $keep)
    {
        $t = (int) $trp_id;
        $keep_ids = array();
        foreach ($keep as $k) { if ((int) $k > 0) { $keep_ids[] = (int) $k; } }
        foreach (array_keys(maintenance_checklist_fetch_all_job_headers($connect, $t)) as $sid) {
            $sid = (int) $sid;
            if ($sid === 0 || in_array($sid, $keep_ids, true)) { continue; }
            $del = mysqli_prepare($connect,
                'DELETE ji FROM cl_job_item ji INNER JOIN cl_item i ON i.ci_id = ji.cji_item_id'
                . ' WHERE ji.cji_trp_id = ? AND i.ci_symptom_id = ?'
            );
            if ($del) {
                mysqli_stmt_bind_param($del, 'ii', $t, $sid);
                mysqli_stmt_execute($del);
                mysqli_stmt_close($del);
            }
            $del = mysqli_prepare($connect, 'DELETE FROM cl_job_header WHERE ch_trp_id = ? AND ch_symptom_id = ?');
            if ($del) {
                mysqli_stmt_bind_param($del, 'ii', $t, $sid);
                mysqli_stmt_execute($del);
                mysqli_stmt_close($del);
            }
        }
    }
}

if (!function_exists('maintenance_checklist_fetch_job_results')) {
    function maintenance_checklist_fetch_job_results($connect, $trp_id)
    {
        $sql = 'SELECT cji_item_id, cji_result, cji_note FROM cl_job_item WHERE cji_trp_id = ?';
        $stmt = mysqli_prepare($connect, $sql);
        if (!$stmt) { return array(); }
        $t = (int) $trp_id;
        mysqli_stmt_bind_param($stmt, 'i', $t);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $out = array();
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $out[(int) $row['cji_item_id']] = array(
                    'result' => $row['cji_result'],
                    'note'   => $row['cji_note'],
                );
            }
            mysqli_free_result($res);
        }
        mysqli_stmt_close($stmt);
        return $out;
    }
}

if (!function_exists('maintenance_checklist_save')) {
    /**
     * บันทึก header + item results แบบ upsert
     * $results = array( ci_id => array('result'=>string, 'note'=>string), ... )
     * Return: array{ ok: bool, suggested_rates: string[] }
     */
    function maintenance_checklist_save($connect, $trp_id, $symptom_id, array $results, $saved_by)
    {
        $t   = (int) $trp_id;
        $s   = (int) $symptom_id;
        $by  = substr(trim((string) $saved_by), 0, 100);
        $now = date('Y-m-d');

        $sql_h = 'INSERT INTO cl_job_header (ch_trp_id, ch_symptom_id, ch_completed, ch_saved_at, ch_saved_by)'
            . ' VALUES (?, ?, 1, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE'
            . ' ch_completed=1, ch_saved_at=VALUES(ch_saved_at), ch_saved_by=VALUES(ch_saved_by)';
        $stmt_h = mysqli_prepare($connect, $sql_h);
        if (!$stmt_h) { return array('ok' => false, 'suggested_rates' => array()); }
        mysqli_stmt_bind_param($stmt_h, 'iiss', $t, $s, $now, $by);
        mysqli_stmt_execute($stmt_h);
        mysqli_stmt_close($stmt_h);

        $sql_i = 'INSERT INTO cl_job_item (cji_trp_id, cji_item_id, cji_result, cji_note)'
            . ' VALUES (?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE cji_result=VALUES(cji_result), cji_note=VALUES(cji_note)';
        $stmt_i = mysqli_prepare($connect, $sql_i);
        if (!$stmt_i) { return array('ok' => false, 'suggested_rates' => array()); }

        $suggested = array();
        foreach ($results as $ci_id => $data) {
            $item_id = (int) $ci_id;
            $result  = mb_substr(trim((string) ($data['result'] ?? '')), 0, 700, 'UTF-8');
            $note    = mb_substr(trim((string) ($data['note']   ?? '')), 0, 200, 'UTF-8');

            if ($result === '') { continue; }

            $item_id_v = $item_id;
            mysqli_stmt_bind_param($stmt_i, 'iiss', $t, $item_id_v, $result, $note);
            mysqli_stmt_execute($stmt_i);

            $q = mysqli_prepare($connect,
                'SELECT ci_rate_on_fail, ci_opts, ci_opt_rates, ci_multi, ci_val_min FROM cl_item WHERE ci_id = ?'
            );
            if ($q) {
                mysqli_stmt_bind_param($q, 'i', $item_id_v);
                mysqli_stmt_execute($q);
                $rq = mysqli_stmt_get_result($q);
                $row2 = $rq ? mysqli_fetch_assoc($rq) : null;
                mysqli_stmt_close($q);
                if ($row2) {
                    foreach (maintenance_checklist_rates_for_result($row2, $result) as $rate) { $suggested[] = $rate; }
                }
            }
        }
        mysqli_stmt_close($stmt_i);

        $seen   = array();
        $unique = array();
        foreach ($suggested as $v) {
            if (!isset($seen[$v])) { $seen[$v] = true; $unique[] = $v; }
        }

        return array('ok' => true, 'suggested_rates' => $unique);
    }
}
