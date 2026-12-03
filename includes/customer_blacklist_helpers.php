<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * ทะเบียน Blacklist ลูกค้าตามชื่อบริษัท (End user / รปภ.) — ใช้เตือนตอนเปิดใบซ่อม add_job
 * จับคู่เมื่อ TRIM ชื่อในฟอร์มตรงกับชื่อในทะเบียน (ไม่สนตัวพิมพ์ใหญ่-เล็ก, ยุบช่องว่าง)
 *
 * ตาราง cl_customer_blacklist สร้างอัตโนมัติเมื่อใช้ครั้งแรก
 */

// ────────────────────────────────────────────────────────────────────────────────
// helpers — โครงสร้าง
// ────────────────────────────────────────────────────────────────────────────────

if (!function_exists('mn_customer_blacklist_ensure')) {
    /**
     * สร้างตาราง cl_customer_blacklist ถ้ายังไม่มี
     */
    function mn_customer_blacklist_ensure($connect)
    {
        static $done = false;
        if ($done || !($connect instanceof mysqli)) {
            return;
        }
        $done = true;
        @mysqli_query($connect, 'CREATE TABLE IF NOT EXISTS `cl_customer_blacklist` ('
            . '`cb_id` INT NOT NULL AUTO_INCREMENT,'
            . '`cb_company` VARCHAR(200) NOT NULL DEFAULT \'\','
            . '`cb_company_norm` VARCHAR(200) NOT NULL DEFAULT \'\','
            . '`cb_reason` VARCHAR(500) NOT NULL DEFAULT \'\','
            . '`cb_active` TINYINT NOT NULL DEFAULT 1,'
            . '`cb_created_at` DATETIME NOT NULL,'
            . '`cb_updated_at` DATETIME NOT NULL,'
            . '`cb_updated_by` VARCHAR(100) NOT NULL DEFAULT \'\','
            . 'PRIMARY KEY (`cb_id`),'
            . 'UNIQUE KEY `uk_cb_company_norm` (`cb_company_norm`)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }
}

/**
 * คีย์จับคู่ชื่อบริษัท — ยุบช่องว่าง + ตัวพิมพ์เล็ก
 */
if (!function_exists('mn_customer_blacklist_normalize')) {
    function mn_customer_blacklist_normalize($name)
    {
        $s = trim(preg_replace('/\s+/u', ' ', (string) $name));

        return $s === '' ? '' : mb_strtolower($s, 'UTF-8');
    }
}

/**
 * ตัดข้อความก่อนบันทึก
 */
if (!function_exists('mn_customer_blacklist_txt')) {
    function mn_customer_blacklist_txt($v, $max)
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $v)), 0, $max, 'UTF-8');
    }
}

// ────────────────────────────────────────────────────────────────────────────────
// อ่าน / ค้นหา
// ────────────────────────────────────────────────────────────────────────────────

/**
 * รายการทั้งหมดเรียงชื่อ
 *
 * @return array<int, array<string, mixed>>
 */
if (!function_exists('mn_customer_blacklist_list')) {
    function mn_customer_blacklist_list($connect)
    {
        mn_customer_blacklist_ensure($connect);
        $out = array();
        $res = mysqli_query($connect, 'SELECT cb_id, cb_company, cb_reason, cb_active, cb_created_at, cb_updated_at, cb_updated_by'
            . ' FROM cl_customer_blacklist ORDER BY cb_company ASC');
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $tx = function ($k) use ($r) {
                $v = isset($r[$k]) ? (string) $r[$k] : '';

                return function_exists('maintenance_flow_db_text_to_utf8') ? trim(maintenance_flow_db_text_to_utf8($v)) : trim($v);
            };
            $out[] = array(
                'id' => (int) $r['cb_id'],
                'company' => $tx('cb_company'),
                'reason' => $tx('cb_reason'),
                'active' => (int) $r['cb_active'] === 1,
                'created_at' => $tx('cb_created_at'),
                'updated_at' => $tx('cb_updated_at'),
                'updated_by' => $tx('cb_updated_by'),
            );
        }

        return $out;
    }
}

/**
 * จำนวนรายการที่เปิดใช้ (ป้ายในเมนูตั้งค่า)
 */
if (!function_exists('mn_customer_blacklist_active_count')) {
    function mn_customer_blacklist_active_count($connect)
    {
        mn_customer_blacklist_ensure($connect);
        $res = mysqli_query($connect, 'SELECT COUNT(*) AS n FROM cl_customer_blacklist WHERE cb_active = 1');

        return $res && ($r = mysqli_fetch_assoc($res)) ? (int) $r['n'] : 0;
    }
}

/**
 * อ่าน 1 รายการ
 *
 * @return array<string, mixed>|null
 */
if (!function_exists('mn_customer_blacklist_get')) {
    function mn_customer_blacklist_get($connect, $cb_id)
    {
        mn_customer_blacklist_ensure($connect);
        $cb_id = (int) $cb_id;
        if ($cb_id < 1) {
            return null;
        }
        $st = mysqli_prepare($connect, 'SELECT cb_id, cb_company, cb_reason, cb_active FROM cl_customer_blacklist WHERE cb_id = ? LIMIT 1');
        if (!$st) {
            return null;
        }
        mysqli_stmt_bind_param($st, 'i', $cb_id);
        mysqli_stmt_execute($st);
        $res = mysqli_stmt_get_result($st);
        $r = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($st);
        if (!$r) {
            return null;
        }
        $tx = function ($k) use ($r) {
            $v = isset($r[$k]) ? (string) $r[$k] : '';

            return function_exists('maintenance_flow_db_text_to_utf8') ? trim(maintenance_flow_db_text_to_utf8($v)) : trim($v);
        };

        return array(
            'id' => (int) $r['cb_id'],
            'company' => $tx('cb_company'),
            'reason' => $tx('cb_reason'),
            'active' => (int) $r['cb_active'] === 1,
        );
    }
}

/**
 * ค้นว่าชื่อ End user หรือ รปภ. ตรง blacklist ที่เปิดใช้หรือไม่ — ใช้ใน add_job_assist
 *
 * @return array{company: string, reason: string, matched: string}|null matched = enduser|security
 */
if (!function_exists('mn_customer_blacklist_lookup')) {
    function mn_customer_blacklist_lookup($connect, $enduser, $security)
    {
        mn_customer_blacklist_ensure($connect);
        $pairs = array(
            array('field' => 'enduser', 'name' => trim((string) $enduser)),
            array('field' => 'security', 'name' => trim((string) $security)),
        );
        foreach ($pairs as $p) {
            if ($p['name'] === '') {
                continue;
            }
            $norm = mn_customer_blacklist_normalize($p['name']);
            if ($norm === '') {
                continue;
            }
            $st = mysqli_prepare($connect,
                'SELECT cb_company, cb_reason FROM cl_customer_blacklist WHERE cb_active = 1 AND cb_company_norm = ? LIMIT 1');
            if (!$st) {
                continue;
            }
            mysqli_stmt_bind_param($st, 's', $norm);
            mysqli_stmt_execute($st);
            $res = mysqli_stmt_get_result($st);
            $row = $res ? mysqli_fetch_assoc($res) : null;
            mysqli_stmt_close($st);
            if ($row) {
                $tx = function ($k) use ($row) {
                    $v = isset($row[$k]) ? (string) $row[$k] : '';

                    return function_exists('maintenance_flow_db_text_to_utf8') ? trim(maintenance_flow_db_text_to_utf8($v)) : trim($v);
                };

                return array(
                    'company' => $tx('cb_company'),
                    'reason' => $tx('cb_reason'),
                    'matched' => $p['field'],
                );
            }
        }

        return null;
    }
}

/**
 * ค้นตอนพิมพ์ชื่อบริษัท — ตรงเป๊ะ หรือชื่อในทะเบียนขึ้นต้นด้วยที่พิมพ์ (อย่างน้อย 3 ตัวอักษร)
 *
 * @return array{company: string, reason: string, matched: string}|null
 */
if (!function_exists('mn_customer_blacklist_lookup_typing')) {
    function mn_customer_blacklist_lookup_typing($connect, $enduser, $security)
    {
        mn_customer_blacklist_ensure($connect);
        $pairs = array(
            array('field' => 'enduser', 'name' => trim((string) $enduser)),
            array('field' => 'security', 'name' => trim((string) $security)),
        );
        foreach ($pairs as $p) {
            if ($p['name'] === '') {
                continue;
            }
            $norm = mn_customer_blacklist_normalize($p['name']);
            if (mb_strlen($norm, 'UTF-8') < 3) {
                continue;
            }
            $exact = mn_customer_blacklist_lookup($connect, $p['field'] === 'enduser' ? $p['name'] : '', $p['field'] === 'security' ? $p['name'] : '');
            if ($exact && $exact['matched'] === $p['field']) {
                return $exact;
            }
            $like = $norm . '%';
            $st = mysqli_prepare($connect,
                'SELECT cb_company, cb_reason FROM cl_customer_blacklist'
                . ' WHERE cb_active = 1 AND (cb_company_norm = ? OR cb_company_norm LIKE ?)'
                . ' ORDER BY CHAR_LENGTH(cb_company_norm) ASC LIMIT 1');
            if (!$st) {
                continue;
            }
            mysqli_stmt_bind_param($st, 'ss', $norm, $like);
            mysqli_stmt_execute($st);
            $res = mysqli_stmt_get_result($st);
            $row = $res ? mysqli_fetch_assoc($res) : null;
            mysqli_stmt_close($st);
            if ($row) {
                $tx = function ($k) use ($row) {
                    $v = isset($row[$k]) ? (string) $row[$k] : '';

                    return function_exists('maintenance_flow_db_text_to_utf8') ? trim(maintenance_flow_db_text_to_utf8($v)) : trim($v);
                };

                return array(
                    'company' => $tx('cb_company'),
                    'reason' => $tx('cb_reason'),
                    'matched' => $p['field'],
                    'partial' => true,
                );
            }
        }

        return null;
    }
}

/**
 * แมป cb_company_norm ที่เปิดใช้ — cache ต่อ request (ใช้กับรายการ autocomplete)
 *
 * @return array<string, true>
 */
if (!function_exists('mn_customer_blacklist_active_norm_map')) {
    function mn_customer_blacklist_active_norm_map($connect)
    {
        static $map = null;
        if ($map !== null) {
            return $map;
        }
        $map = array();
        if (!($connect instanceof mysqli)) {
            return $map;
        }
        mn_customer_blacklist_ensure($connect);
        $res = mysqli_query($connect, 'SELECT cb_company_norm FROM cl_customer_blacklist WHERE cb_active = 1');
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $k = isset($r['cb_company_norm']) ? (string) $r['cb_company_norm'] : '';
            if ($k !== '') {
                $map[$k] = true;
            }
        }

        return $map;
    }
}

/**
 * ส่ง HTML `<p>` หนึ่งแถวใน dropdown ค้นชื่อบริษัท — แสดงไอคอน Blacklist ท้ายรายการเมื่อชื่อตรงทะเบียน
 */
if (!function_exists('mn_customer_blacklist_echo_suggest_p')) {
    function mn_customer_blacklist_echo_suggest_p($connect, $companyName)
    {
        $name = (string) $companyName;
        $h = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        $norm = mn_customer_blacklist_normalize($name);
        $map = mn_customer_blacklist_active_norm_map($connect);
        $isBl = $norm !== '' && !empty($map[$norm]);
        echo '<p class="mn-aj-cus-suggest"' . ($isBl ? ' data-blacklist="1"' : '') . '>';
        echo '<span class="mn-aj-cus-suggest__name">' . $h . '</span>';
        if ($isBl) {
            echo '<span class="mn-aj-cus-suggest__bl" title="Blacklist ลูกค้า" role="img" aria-label="Blacklist">';
            echo '<i class="fa fa-ban" aria-hidden="true"></i></span>';
        }
        echo '</p>';
    }
}

// ────────────────────────────────────────────────────────────────────────────────
// บันทึก / ลบ
// ────────────────────────────────────────────────────────────────────────────────

/**
 * เพิ่มหรือแก้ไขรายการ
 *
 * @return array{ok: bool, error?: string, id?: int}
 */
if (!function_exists('mn_customer_blacklist_save')) {
    function mn_customer_blacklist_save($connect, $cb_id, $company, $reason, $active, $by)
    {
        mn_customer_blacklist_ensure($connect);
        $company = mn_customer_blacklist_txt($company, 200);
        $reason = mn_customer_blacklist_txt($reason, 500);
        $norm = mn_customer_blacklist_normalize($company);
        if ($norm === '') {
            return array('ok' => false, 'error' => 'กรุณาระบุชื่อบริษัท');
        }
        if ($reason === '') {
            return array('ok' => false, 'error' => 'กรุณาระบุเหตุผล Blacklist');
        }
        $active = $active ? 1 : 0;
        $by = mn_customer_blacklist_txt($by, 100);
        $now = date('Y-m-d H:i:s');
        $cb_id = (int) $cb_id;

        if ($cb_id > 0) {
            $st = mysqli_prepare($connect,
                'UPDATE cl_customer_blacklist SET cb_company = ?, cb_company_norm = ?, cb_reason = ?, cb_active = ?, cb_updated_at = ?, cb_updated_by = ?'
                . ' WHERE cb_id = ?');
            if (!$st) {
                return array('ok' => false, 'error' => 'บันทึกไม่สำเร็จ');
            }
            mysqli_stmt_bind_param($st, 'sssissi', $company, $norm, $reason, $active, $now, $by, $cb_id);
            mysqli_stmt_execute($st);
            $err = mysqli_stmt_errno($st);
            mysqli_stmt_close($st);
            if ($err === 1062) {
                return array('ok' => false, 'error' => 'มีชื่อบริษัทนี้ในทะเบียนแล้ว');
            }

            return array('ok' => true, 'id' => $cb_id);
        }

        $st = mysqli_prepare($connect,
            'INSERT INTO cl_customer_blacklist (cb_company, cb_company_norm, cb_reason, cb_active, cb_created_at, cb_updated_at, cb_updated_by)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?)');
        if (!$st) {
            return array('ok' => false, 'error' => 'บันทึกไม่สำเร็จ');
        }
        mysqli_stmt_bind_param($st, 'sssisss', $company, $norm, $reason, $active, $now, $now, $by);
        mysqli_stmt_execute($st);
        $err = mysqli_stmt_errno($st);
        $new_id = (int) mysqli_insert_id($connect);
        mysqli_stmt_close($st);
        if ($err === 1062) {
            return array('ok' => false, 'error' => 'มีชื่อบริษัทนี้ในทะเบียนแล้ว');
        }

        return array('ok' => true, 'id' => $new_id);
    }
}

/**
 * ลบรายการถาวร
 *
 * @return array{ok: bool, error?: string}
 */
if (!function_exists('mn_customer_blacklist_delete')) {
    function mn_customer_blacklist_delete($connect, $cb_id)
    {
        mn_customer_blacklist_ensure($connect);
        $cb_id = (int) $cb_id;
        if ($cb_id < 1) {
            return array('ok' => false, 'error' => 'ไม่พบรายการ');
        }
        $st = mysqli_prepare($connect, 'DELETE FROM cl_customer_blacklist WHERE cb_id = ? LIMIT 1');
        if (!$st) {
            return array('ok' => false, 'error' => 'ลบไม่สำเร็จ');
        }
        mysqli_stmt_bind_param($st, 'i', $cb_id);
        mysqli_stmt_execute($st);
        $aff = mysqli_stmt_affected_rows($st);
        mysqli_stmt_close($st);

        return $aff > 0 ? array('ok' => true) : array('ok' => false, 'error' => 'ไม่พบรายการ');
    }
}