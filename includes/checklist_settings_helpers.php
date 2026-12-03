<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * Helper หน้า checklist_settings — อ่าน/บันทึกข้อตรวจ อาการ กลุ่มชิ้นส่วน และการใช้ร่วมกับรุ่นอื่น
 * ใช้ร่วมกับ checklist_helpers.php (ensure_tables ต้องเรียกก่อน)
 */

if (!function_exists('mn_cls_types')) {
    function mn_cls_types()
    {
        return array('options', 'passfail', 'number', 'auto');
    }
}

if (!function_exists('mn_cls_colors')) {
    function mn_cls_colors()
    {
        return array('green', 'teal', 'blue', 'violet', 'amber', 'orange', 'red', 'gray');
    }
}

if (!function_exists('mn_cls_query_all')) {
    function mn_cls_query_all($connect, $sql, $types = '', array $params = array())
    {
        $stmt = mysqli_prepare($connect, $sql);
        if (!$stmt) { return array(); }
        if ($types !== '') {
            $bind = array($stmt, $types);
            foreach ($params as $k => $v) { $bind[] = &$params[$k]; }
            call_user_func_array('mysqli_stmt_bind_param', $bind);
        }
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $out = array();
        while ($res && ($row = mysqli_fetch_assoc($res))) { $out[] = $row; }
        mysqli_stmt_close($stmt);
        return $out;
    }
}

if (!function_exists('mn_cls_exec')) {
    function mn_cls_exec($connect, $sql, $types, array $params)
    {
        $stmt = mysqli_prepare($connect, $sql);
        if (!$stmt) { return false; }
        $bind = array($stmt, $types);
        foreach ($params as $k => $v) { $bind[] = &$params[$k]; }
        call_user_func_array('mysqli_stmt_bind_param', $bind);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    }
}

if (!function_exists('mn_cls_product_exists')) {
    function mn_cls_product_exists($connect, $product)
    {
        $rows = mn_cls_query_all($connect, 'SELECT pn_id FROM product_name WHERE pn_name = ? LIMIT 1', 's', array($product));
        return count($rows) > 0;
    }
}

/**
 * รายชื่อรุ่นทั้งหมด เรียงตามจำนวนงานซ่อม พร้อมจำนวนข้อตรวจและรุ่นที่ใช้ร่วม
 */
if (!function_exists('mn_cls_products')) {
    function mn_cls_products($connect)
    {
        $rows = mn_cls_query_all($connect,
            'SELECT p.pn_name AS name,'
            . ' (SELECT COUNT(*) FROM transac_repair t WHERE t.trp_product = p.pn_name) AS repairs,'
            . ' (SELECT COUNT(*) FROM cl_item i WHERE i.ci_product = p.pn_name AND i.ci_enabled = 1) AS items,'
            . ' COALESCE(c.cp_share_from, \'\') AS share_from'
            . ' FROM product_name p'
            . ' LEFT JOIN cl_product c ON c.cp_product = p.pn_name'
            . ' ORDER BY repairs DESC, p.pn_name ASC'
        );
        foreach ($rows as &$r) {
            $r['repairs'] = (int) $r['repairs'];
            $r['items'] = (int) $r['items'];
        }
        unset($r);
        return $rows;
    }
}

if (!function_exists('mn_cls_item_out')) {
    function mn_cls_item_out(array $r)
    {
        $type = 'passfail';
        if ((string) $r['ci_auto_source'] !== '') {
            $type = 'auto';
        } elseif ((string) $r['ci_unit'] !== '') {
            $type = 'number';
        } elseif ((string) $r['ci_opts'] !== '') {
            $type = 'options';
        }
        $labels = (string) $r['ci_opts'] !== '' ? explode('|', (string) $r['ci_opts']) : array();
        $rates = json_decode((string) $r['ci_opt_rates'], true);
        $colors = json_decode((string) $r['ci_opt_colors'], true);
        $notes = json_decode((string) $r['ci_opt_notes'], true);
        $groups = json_decode((string) $r['ci_opt_groups'], true);
        $photos = json_decode((string) $r['ci_opt_photos'], true);
        $hides = json_decode((string) (isset($r['ci_opt_hides']) ? $r['ci_opt_hides'] : ''), true);
        $oks = json_decode((string) (isset($r['ci_opt_oks']) ? $r['ci_opt_oks'] : ''), true);
        $options = array();
        foreach ($labels as $i => $raw) {
            $raw = trim($raw);
            $note = substr($raw, -5) === ':note';
            $rate = is_array($rates) ? (isset($rates[$i]) ? (string) $rates[$i] : '') : ($i > 0 ? (string) $r['ci_rate_on_fail'] : '');
            $color = is_array($colors) && isset($colors[$i]) ? (string) $colors[$i] : '';
            $note_default = $note && is_array($notes) && isset($notes[$i]) ? (string) $notes[$i] : '';
            $group = is_array($groups) && isset($groups[$i]) ? (int) $groups[$i] : 0;
            $photo = is_array($photos) && isset($photos[$i]) ? (int) $photos[$i] : ($i > 0 ? 1 : 0);
            $hide = is_array($hides) && isset($hides[$i]) && is_array($hides[$i]) ? array_values(array_map('intval', $hides[$i])) : array();
            $options[] = array('label' => $note ? substr($raw, 0, -5) : $raw, 'note' => $note, 'note_default' => $note_default, 'rate' => $rate, 'color' => $color, 'group' => $group, 'photo' => $photo, 'hides' => $hide,
                'ok' => $i > 0 && is_array($oks) && !empty($oks[$i]));
        }
        return array(
            'id'         => (int) $r['ci_id'],
            'symptom_id' => (int) $r['ci_symptom_id'],
            'group_id'   => (int) $r['ci_group_id'],
            'step'       => (int) $r['ci_step'],
            'question'   => (string) $r['ci_question'],
            'hint'       => (string) $r['ci_hint'],
            'type'       => $type,
            'options'    => $type === 'options' ? $options : array(),
            'multi'      => $type === 'options' && (int) $r['ci_multi'] === 1,
            'extra_opt'  => $type === 'number' && $labels ? str_replace(':note', '', trim($labels[0])) : '',
            'unit'       => (string) $r['ci_unit'],
            'min'        => $r['ci_val_min'] === null ? '' : (float) $r['ci_val_min'],
            'max'        => $r['ci_val_max'] === null ? '' : (float) $r['ci_val_max'],
            'auto'       => (string) $r['ci_auto_source'],
            'rate_fail'  => (string) $r['ci_rate_on_fail'],
            'photo_fail' => (int) $r['ci_photo_fail'],
            'enabled'    => (int) $r['ci_enabled'] === 1,
        );
    }
}

/**
 * ข้อมูลทั้งหมดของรุ่นสำหรับหน้าตั้งค่า
 */
if (!function_exists('mn_cls_load')) {
    function mn_cls_load($connect, $product)
    {
        $share = mn_cls_query_all($connect, 'SELECT cp_share_from FROM cl_product WHERE cp_product = ?', 's', array($product));
        $symptoms = mn_cls_query_all($connect,
            'SELECT cs_id AS id, cs_name AS name, cs_order AS ord FROM cl_symptom WHERE cs_product = ? ORDER BY cs_order, cs_id',
            's', array($product)
        );
        $groups = mn_cls_query_all($connect,
            'SELECT cg_id AS id, cg_name AS name, cg_order AS ord, cg_note AS note FROM cl_group WHERE cg_product = ? ORDER BY cg_order, cg_id',
            's', array($product)
        );
        $items = array();
        $rows = mn_cls_query_all($connect,
            'SELECT ci_id, ci_symptom_id, ci_group_id, ci_step, ci_question, ci_hint, ci_rate_on_fail, ci_unit,'
            . ' ci_val_min, ci_val_max, ci_opts, ci_opt_rates, ci_opt_colors, ci_multi, ci_opt_notes, ci_opt_groups, ci_opt_photos, ci_opt_hides, ci_opt_oks, ci_photo_fail, ci_auto_source, ci_enabled'
            . ' FROM cl_item WHERE ci_product = ? ORDER BY ci_symptom_id, ci_step, ci_id',
            's', array($product)
        );
        foreach ($rows as $r) { $items[] = mn_cls_item_out($r); }
        foreach ($symptoms as &$s) { $s['id'] = (int) $s['id']; }
        unset($s);
        foreach ($groups as &$g) { $g['id'] = (int) $g['id']; }
        unset($g);

        return array(
            'product'    => $product,
            'share_from' => $share ? (string) $share[0]['cp_share_from'] : '',
            'symptoms'   => $symptoms,
            'groups'     => $groups,
            'items'      => $items,
            'rates'      => maintenance_update_rate_fetch_rate_options($connect, maintenance_update_rate_resolve_rate_product($product)),
            'bundles'    => maintenance_checklist_fetch_bundles($connect, $product),
            'reasons'    => (object) maintenance_checklist_fetch_rate_reasons($connect, $product),
            'doc_labels' => (object) maintenance_checklist_fetch_rate_docs($connect, $product),
            'checklist_doc' => maintenance_checklist_fetch_checklist_docs($connect, $product),
        );
    }
}

/**
 * บันทึกชื่อหัวข้อตรวจในใบประเมิน
 */
if (!function_exists('mn_cls_save_group_doc')) {
    function mn_cls_save_group_doc($connect, $product, $group_id, $text)
    {
        $eff = maintenance_checklist_effective_product($connect, $product);
        $group_id = (int) $group_id;
        $text = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $text)), 0, 500, 'UTF-8');
        if ($group_id > 0) {
            $ex = mn_cls_query_all($connect, 'SELECT cg_id FROM cl_group WHERE cg_id = ? AND cg_product = ? LIMIT 1', 'is', array($group_id, $eff));
            if (!$ex) { return array('ok' => false, 'error' => 'ไม่พบหัวข้อ'); }
        }
        if ($text === '') {
            mn_cls_exec($connect, 'DELETE FROM cl_group_doc WHERE cgd_product = ? AND cgd_group_id = ?', 'si', array($eff, $group_id));
            return array('ok' => true);
        }
        $row = mn_cls_query_all($connect, 'SELECT cgd_id FROM cl_group_doc WHERE cgd_product = ? AND cgd_group_id = ? LIMIT 1', 'si', array($eff, $group_id));
        if ($row) {
            $ok = mn_cls_exec($connect, 'UPDATE cl_group_doc SET cgd_text_assess = ? WHERE cgd_product = ? AND cgd_group_id = ?', 'ssi', array($text, $eff, $group_id));
        } else {
            $ok = mn_cls_exec($connect, 'INSERT INTO cl_group_doc (cgd_product, cgd_group_id, cgd_text_assess) VALUES (?, ?, ?)', 'sis', array($eff, $group_id, $text));
        }

        return $ok ? array('ok' => true) : array('ok' => false, 'error' => 'บันทึกไม่สำเร็จ');
    }
}

/**
 * บันทึกชื่อข้อตรวจและคำตอบในใบประเมิน
 *
 * @param array{title?: string, pass?: string, fail?: string, opts?: array} $doc
 */
if (!function_exists('mn_cls_save_item_doc')) {
    function mn_cls_save_item_doc($connect, $product, $ci_id, array $doc)
    {
        $eff = maintenance_checklist_effective_product($connect, $product);
        $ci_id = (int) $ci_id;
        if ($ci_id < 1) { return array('ok' => false, 'error' => 'ไม่พบข้อตรวจ'); }
        $belongs = mn_cls_query_all($connect, 'SELECT ci_id FROM cl_item WHERE ci_id = ? AND ci_product = ? LIMIT 1', 'is', array($ci_id, $eff));
        if (!$belongs) { return array('ok' => false, 'error' => 'ไม่พบข้อตรวจ'); }
        $title = mb_substr(trim((string) (isset($doc['title']) ? $doc['title'] : '')), 0, 500, 'UTF-8');
        $pass = mb_substr(trim((string) (isset($doc['pass']) ? $doc['pass'] : '')), 0, 500, 'UTF-8');
        $fail = mb_substr(trim((string) (isset($doc['fail']) ? $doc['fail'] : '')), 0, 500, 'UTF-8');
        $opts = isset($doc['opts']) && is_array($doc['opts']) ? $doc['opts'] : array();
        $optsJson = array();
        foreach ($opts as $o) {
            $optsJson[] = mb_substr(trim((string) $o), 0, 500, 'UTF-8');
        }
        $hasOpt = array_filter($optsJson);
        $optsStr = ($hasOpt || $title !== '' || $pass !== '' || $fail !== '') ? json_encode($optsJson, JSON_UNESCAPED_UNICODE) : '';
        if ($title === '' && $pass === '' && $fail === '' && $optsStr === '') {
            mn_cls_exec($connect, 'DELETE FROM cl_item_doc WHERE cid_product = ? AND cid_ci_id = ?', 'si', array($eff, $ci_id));
            return array('ok' => true);
        }
        $row = mn_cls_query_all($connect, 'SELECT cid_id FROM cl_item_doc WHERE cid_product = ? AND cid_ci_id = ? LIMIT 1', 'si', array($eff, $ci_id));
        if ($row) {
            $ok = mn_cls_exec($connect,
                'UPDATE cl_item_doc SET cid_title_assess = ?, cid_pass_assess = ?, cid_fail_assess = ?, cid_opt_assess = ?'
                . ' WHERE cid_product = ? AND cid_ci_id = ?',
                'sssssi', array($title, $pass, $fail, $optsStr, $eff, $ci_id));
        } else {
            $ok = mn_cls_exec($connect,
                'INSERT INTO cl_item_doc (cid_product, cid_ci_id, cid_title_assess, cid_pass_assess, cid_fail_assess, cid_opt_assess)'
                . ' VALUES (?, ?, ?, ?, ?, ?)',
                'sissss', array($eff, $ci_id, $title, $pass, $fail, $optsStr));
        }

        return $ok ? array('ok' => true) : array('ok' => false, 'error' => 'บันทึกไม่สำเร็จ');
    }
}

/**
 * บันทึกชื่อรายการซ่อมสำหรับเอกสาร (batch) — คีย์ = ชื่อรายการใน Rate
 *
 * @param array<string, array{assess?: string, qv?: string}> $labels
 */
if (!function_exists('mn_cls_save_doc_labels')) {
    function mn_cls_save_doc_labels($connect, $product, array $labels)
    {
        $rates = maintenance_update_rate_fetch_rate_options($connect, maintenance_update_rate_resolve_rate_product($product));
        $eff = $product;
        if (function_exists('maintenance_checklist_effective_product')) {
            $eff = maintenance_checklist_effective_product($connect, $product);
        }
        $allowed = array();
        foreach ($rates as $r) { $allowed[trim((string) $r)] = true; }
        foreach (maintenance_checklist_fetch_bundles($connect, $eff) as $b) {
            $bn = isset($b['bundle']) ? trim((string) $b['bundle']) : '';
            if ($bn !== '') { $allowed[$bn] = true; }
        }
        foreach ($labels as $rate => $row) {
            if (!is_array($row)) { continue; }
            $rate = trim((string) $rate);
            if ($rate === '' || !isset($allowed[$rate])) { continue; }
            $assess = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) (isset($row['assess']) ? $row['assess'] : ''))), 0, 500, 'UTF-8');
            $qv = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) (isset($row['qv']) ? $row['qv'] : ''))), 0, 500, 'UTF-8');
            if ($assess === '' && $qv === '') {
                mn_cls_exec($connect, 'DELETE FROM cl_rate_doc WHERE crd_product = ? AND crd_rate = ?', 'ss', array($eff, $rate));
                continue;
            }
            $ex = mn_cls_query_all($connect, 'SELECT crd_id FROM cl_rate_doc WHERE crd_product = ? AND crd_rate = ? LIMIT 1', 'ss', array($eff, $rate));
            if ($ex) {
                $ok = mn_cls_exec($connect,
                    'UPDATE cl_rate_doc SET crd_text_assess = ?, crd_text_qv = ? WHERE crd_product = ? AND crd_rate = ?',
                    'ssss', array($assess, $qv, $eff, $rate));
                if (!$ok) { return array('ok' => false, 'error' => 'บันทึกชื่อเอกสารไม่สำเร็จ'); }
            } else {
                $ok = mn_cls_exec($connect,
                    'INSERT INTO cl_rate_doc (crd_product, crd_rate, crd_text_assess, crd_text_qv) VALUES (?, ?, ?, ?)',
                    'ssss', array($eff, $rate, $assess, $qv));
                if (!$ok) { return array('ok' => false, 'error' => 'บันทึกชื่อเอกสารไม่สำเร็จ'); }
            }
        }

        return array('ok' => true);
    }
}

/**
 * บันทึกชุดรายการซ่อม — $old = ชื่อรายการชุดเดิม (กรณีเปลี่ยนรายการชุด) ว่าง = สร้างใหม่
 */
if (!function_exists('mn_cls_save_bundle')) {
    function mn_cls_save_bundle($connect, $product, $bundle, $old, array $members)
    {
        $rates = maintenance_update_rate_fetch_rate_options($connect, maintenance_update_rate_resolve_rate_product($product));
        $bundle = trim((string) $bundle);
        $old = trim((string) $old);
        if ($bundle === '' || !in_array($bundle, $rates, true)) { return array('ok' => false, 'error' => 'เลือกรายการชุดจากรายการซ่อมของรุ่นนี้'); }
        $clean = array();
        foreach ($members as $m) {
            $m = trim((string) $m);
            if ($m !== '' && $m !== $bundle && in_array($m, $rates, true) && !in_array($m, $clean, true)) { $clean[] = $m; }
        }
        if (!$clean) { return array('ok' => false, 'error' => 'เลือกรายการที่รวมอยู่ในชุดอย่างน้อย 1 รายการ'); }
        if ($bundle !== $old) {
            $dup = mn_cls_query_all($connect, 'SELECT crb_id FROM cl_rate_bundle WHERE crb_product = ? AND crb_bundle = ? LIMIT 1', 'ss', array($product, $bundle));
            if ($dup) { return array('ok' => false, 'error' => '“' . $bundle . '” ตั้งเป็นชุดไว้แล้ว'); }
        }
        mysqli_begin_transaction($connect);
        $ok = mn_cls_exec($connect, 'DELETE FROM cl_rate_bundle WHERE crb_product = ? AND crb_bundle IN (?, ?)', 'sss', array($product, $bundle, $old !== '' ? $old : $bundle));
        foreach ($clean as $m) {
            $ok = $ok && mn_cls_exec($connect, 'INSERT INTO cl_rate_bundle (crb_product, crb_bundle, crb_member) VALUES (?, ?, ?)', 'sss', array($product, $bundle, $m));
        }
        if ($ok) { mysqli_commit($connect); } else { mysqli_rollback($connect); }
        return array('ok' => (bool) $ok, 'error' => $ok ? '' : 'บันทึกไม่สำเร็จ');
    }
}

/**
 * บันทึกเหตุผลทางเทคนิคของรายการซ่อม (ว่าง = ลบ)
 */
if (!function_exists('mn_cls_save_reason')) {
    function mn_cls_save_reason($connect, $product, $rate, $reason)
    {
        $rates = maintenance_update_rate_fetch_rate_options($connect, maintenance_update_rate_resolve_rate_product($product));
        $rate = trim((string) $rate);
        if ($rate === '' || !in_array($rate, $rates, true)) { return array('ok' => false, 'error' => 'ไม่พบรายการซ่อมนี้ในรุ่น'); }
        $reason = mb_substr(trim((string) $reason), 0, 1000, 'UTF-8');
        $ok = mn_cls_exec($connect, 'DELETE FROM cl_rate_reason WHERE crr_product = ? AND crr_rate = ?', 'ss', array($product, $rate));
        if ($ok && $reason !== '') {
            $ok = mn_cls_exec($connect, 'INSERT INTO cl_rate_reason (crr_product, crr_rate, crr_reason) VALUES (?, ?, ?)', 'sss', array($product, $rate, $reason));
        }
        return array('ok' => (bool) $ok, 'error' => $ok ? '' : 'บันทึกไม่สำเร็จ');
    }
}

if (!function_exists('mn_cls_delete_bundle')) {
    function mn_cls_delete_bundle($connect, $product, $bundle)
    {
        $ok = mn_cls_exec($connect, 'DELETE FROM cl_rate_bundle WHERE crb_product = ? AND crb_bundle = ?', 'ss', array($product, trim((string) $bundle)));
        return array('ok' => (bool) $ok, 'error' => $ok ? '' : 'ลบไม่สำเร็จ');
    }
}

if (!function_exists('mn_cls_belongs')) {
    function mn_cls_belongs($connect, $table, $id, $product)
    {
        $map = array(
            'symptom' => 'SELECT cs_id FROM cl_symptom WHERE cs_id = ? AND cs_product = ?',
            'group'   => 'SELECT cg_id FROM cl_group WHERE cg_id = ? AND cg_product = ?',
            'item'    => 'SELECT ci_id FROM cl_item WHERE ci_id = ? AND ci_product = ?',
        );
        return count(mn_cls_query_all($connect, $map[$table], 'is', array((int) $id, $product))) > 0;
    }
}

if (!function_exists('mn_cls_clip')) {
    function mn_cls_clip($s, $max)
    {
        $s = trim(preg_replace('/\s+/u', ' ', (string) $s));
        return mb_substr($s, 0, $max, 'UTF-8');
    }
}

/**
 * บันทึกข้อตรวจ 1 ข้อ (เพิ่มใหม่เมื่อ id = 0) — คืน array('ok'=>bool,'error'=>string,'id'=>int)
 */
if (!function_exists('mn_cls_save_item')) {
    function mn_cls_save_item($connect, $product, array $in)
    {
        $id = isset($in['id']) ? (int) $in['id'] : 0;
        $symptom_id = isset($in['symptom_id']) ? (int) $in['symptom_id'] : 0;
        $group_id = isset($in['group_id']) ? (int) $in['group_id'] : 0;
        $question = mn_cls_clip(isset($in['question']) ? $in['question'] : '', 300);
        $hint = mn_cls_clip(isset($in['hint']) ? $in['hint'] : '', 300);
        $type = isset($in['type']) ? (string) $in['type'] : '';
        $enabled = !empty($in['enabled']) ? 1 : 0;

        if ($question === '') { return array('ok' => false, 'error' => 'กรอกสิ่งที่ตรวจ (คำถาม)'); }
        if (!in_array($type, mn_cls_types(), true)) { return array('ok' => false, 'error' => 'ประเภทคำตอบไม่ถูกต้อง'); }
        if ($id > 0 && !mn_cls_belongs($connect, 'item', $id, $product)) { return array('ok' => false, 'error' => 'ไม่พบข้อตรวจนี้'); }
        if ($symptom_id > 0 && !mn_cls_belongs($connect, 'symptom', $symptom_id, $product)) { return array('ok' => false, 'error' => 'ไม่พบอาการนี้ในรุ่น'); }
        if ($group_id > 0 && !mn_cls_belongs($connect, 'group', $group_id, $product)) { return array('ok' => false, 'error' => 'ไม่พบกลุ่มชิ้นส่วนนี้ในรุ่น'); }

        $opts = null;
        $opt_rates = null;
        $opt_colors = null;
        $opt_notes = null;
        $opt_groups = null;
        $opt_photos = null;
        $opt_hides = null;
        $opt_oks = null;
        $photo_fail = 1;
        $multi = 0;
        $unit = '';
        $min = null;
        $max = null;
        $auto = null;
        $rate_fail = mn_cls_clip(isset($in['rate_fail']) ? $in['rate_fail'] : '', 200);

        if ($type === 'options') {
            $labels = array();
            $rates = array();
            $colors = array();
            $notes = array();
            $groups = array();
            $photos = array();
            $hides = array();
            $oks = array();
            // ข้อที่ซ่อนได้ = ข้อของรุ่นเดียวกัน (ยกเว้นข้อตัวเอง)
            $valid_ids = array();
            foreach (mn_cls_query_all($connect, 'SELECT ci_id FROM cl_item WHERE ci_product = ?', 's', array($product)) as $vr) { $valid_ids[(int) $vr['ci_id']] = true; }
            foreach ((isset($in['options']) && is_array($in['options']) ? $in['options'] : array()) as $o) {
                $label = str_replace(array('|', ':note'), array('/', ''), mn_cls_clip(isset($o['label']) ? $o['label'] : '', 100));
                if ($label === '') { continue; }
                $labels[] = $label . (!empty($o['note']) ? ':note' : '');
                // นับเป็นผลปกติ (ตัวเลือกที่ 2 ขึ้นไป): ไม่แนะนำอะไหล่ ไม่แนบรูป ไม่มีกลุ่ม
                $is_ok = count($labels) > 1 && !empty($o['ok']);
                $oks[] = $is_ok ? 1 : 0;
                $rates[] = count($rates) === 0 || $is_ok ? '' : mn_cls_clip(isset($o['rate']) ? $o['rate'] : '', 200);
                $c = isset($o['color']) ? (string) $o['color'] : '';
                $colors[] = in_array($c, mn_cls_colors(), true) ? $c : '';
                // ค่าเริ่มต้นช่องรายละเอียด — ยาวไม่เกินช่อง cji_note (200)
                $notes[] = !empty($o['note']) && count($labels) > 1 ? mn_cls_clip(isset($o['note_default']) ? $o['note_default'] : '', 200) : '';
                $g = isset($o['group']) ? (int) $o['group'] : 0;
                $groups[] = count($labels) > 1 && !$is_ok && $g >= 1 && $g <= 3 ? $g : 0;
                $ph = isset($o['photo']) ? (int) $o['photo'] : 1;
                $photos[] = count($labels) > 1 && !$is_ok ? max(0, min(2, $ph)) : 0;
                $hs = array();
                foreach ((isset($o['hides']) && is_array($o['hides']) ? $o['hides'] : array()) as $hid) {
                    $hid = (int) $hid;
                    if ($hid > 0 && $hid !== $id && isset($valid_ids[$hid]) && !in_array($hid, $hs, true)) { $hs[] = $hid; }
                }
                $hides[] = $hs;
            }
            if (count($labels) < 2) { return array('ok' => false, 'error' => 'ปุ่มตัวเลือกต้องมีอย่างน้อย 2 ตัวเลือก'); }
            if (count($labels) > 6) { return array('ok' => false, 'error' => 'ตัวเลือกได้สูงสุด 6 ตัว'); }
            $opts = implode('|', $labels);
            $opt_rates = json_encode($rates, JSON_UNESCAPED_UNICODE);
            $opt_colors = implode('', $colors) !== '' ? json_encode($colors) : null;
            $opt_notes = implode('', $notes) !== '' ? json_encode($notes, JSON_UNESCAPED_UNICODE) : null;
            $multi = !empty($in['multi']) ? 1 : 0;
            $opt_groups = $multi && array_sum($groups) > 0 ? json_encode($groups) : null;
            $opt_photos = json_encode($photos);
            $has_hide = false;
            foreach ($hides as $hs) { if ($hs) { $has_hide = true; } }
            $opt_hides = $has_hide ? json_encode($hides) : null;
            $opt_oks = array_sum($oks) > 0 ? json_encode($oks) : null;
            $rate_fail = '';
            foreach ($rates as $r) { if ($r !== '') { $rate_fail = $r; break; } }
        } elseif ($type === 'number') {
            $unit = mn_cls_clip(isset($in['unit']) ? $in['unit'] : '', 20);
            if ($unit === '') { return array('ok' => false, 'error' => 'กรอกหน่วยของค่าที่วัด'); }
            if (!isset($in['min']) || !is_numeric($in['min']) || !isset($in['max']) || !is_numeric($in['max'])) {
                return array('ok' => false, 'error' => 'กรอกค่าต่ำสุดและค่าสูงสุดเป็นตัวเลข');
            }
            $min = (float) $in['min'];
            $max = (float) $in['max'];
            if ($min > $max) { return array('ok' => false, 'error' => 'ค่าต่ำสุดต้องไม่มากกว่าค่าสูงสุด'); }
            $extra = str_replace(array('|', ':note'), array('/', ''), mn_cls_clip(isset($in['extra_opt']) ? $in['extra_opt'] : '', 100));
            $opts = $extra !== '' ? $extra : null;
        } elseif ($type === 'auto') {
            $auto = isset($in['auto']) ? (string) $in['auto'] : '';
            if (!in_array($auto, array('buy_date', 'buy_date_1y', 'last_ma'), true)) { return array('ok' => false, 'error' => 'เลือกแหล่งข้อมูลอัตโนมัติ'); }
        }

        if ($type === 'passfail' || $type === 'number') {
            $photo_fail = isset($in['photo_fail']) ? max(0, min(2, (int) $in['photo_fail'])) : 1;
        }

        if ($id > 0) {
            $ok = mn_cls_exec($connect,
                'UPDATE cl_item SET ci_symptom_id=?, ci_group_id=?, ci_question=?, ci_hint=?, ci_rate_on_fail=?, ci_unit=?,'
                . ' ci_val_min=?, ci_val_max=?, ci_opts=?, ci_opt_rates=?, ci_opt_colors=?, ci_multi=?, ci_opt_notes=?, ci_opt_groups=?, ci_opt_photos=?, ci_opt_hides=?, ci_opt_oks=?, ci_photo_fail=?, ci_auto_source=?, ci_enabled=?'
                . ' WHERE ci_id=? AND ci_product=?',
                'iissssddsssisssssisiis',
                array($symptom_id, $group_id, $question, $hint, $rate_fail, $unit, $min, $max, $opts, $opt_rates, $opt_colors, $multi, $opt_notes, $opt_groups, $opt_photos, $opt_hides, $opt_oks, $photo_fail, $auto, $enabled, $id, $product)
            );
            return array('ok' => (bool) $ok, 'error' => $ok ? '' : 'บันทึกไม่สำเร็จ', 'id' => $id);
        }

        $next = mn_cls_query_all($connect,
            'SELECT COALESCE(MAX(ci_step), 0) + 1 AS n FROM cl_item WHERE ci_product = ? AND ci_symptom_id = ?',
            'si', array($product, $symptom_id)
        );
        $step = $next ? (int) $next[0]['n'] : 1;
        $ok = mn_cls_exec($connect,
            'INSERT INTO cl_item (ci_product, ci_symptom_id, ci_group_id, ci_step, ci_question, ci_hint, ci_rate_on_fail, ci_unit,'
            . ' ci_val_min, ci_val_max, ci_opts, ci_opt_rates, ci_opt_colors, ci_multi, ci_opt_notes, ci_opt_groups, ci_opt_photos, ci_opt_hides, ci_opt_oks, ci_photo_fail, ci_auto_source, ci_enabled)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            'siiissssddsssisssssisi',
            array($product, $symptom_id, $group_id, $step, $question, $hint, $rate_fail, $unit, $min, $max, $opts, $opt_rates, $opt_colors, $multi, $opt_notes, $opt_groups, $opt_photos, $opt_hides, $opt_oks, $photo_fail, $auto, $enabled)
        );
        return array('ok' => (bool) $ok, 'error' => $ok ? '' : 'บันทึกไม่สำเร็จ', 'id' => $ok ? (int) mysqli_insert_id($connect) : 0);
    }
}

/**
 * ลบข้อตรวจ — ถ้าเคยถูกใช้ในใบงานแล้วจะปิดการใช้งานแทน เพื่อไม่ให้ผลตรวจเดิมหาย
 * $force = ลบถาวรพร้อมผลตรวจของข้อนี้ในทุกใบงาน (ผู้ใช้ยืนยันแล้ว)
 */
if (!function_exists('mn_cls_delete_item')) {
    function mn_cls_delete_item($connect, $product, $id, $force = false)
    {
        if (!mn_cls_belongs($connect, 'item', $id, $product)) { return array('ok' => false, 'error' => 'ไม่พบข้อตรวจนี้'); }
        $used = mn_cls_query_all($connect, 'SELECT COUNT(*) AS n FROM cl_job_item WHERE cji_item_id = ?', 'i', array((int) $id));
        if ($force) {
            mn_cls_exec($connect, 'DELETE FROM cl_job_item WHERE cji_item_id = ?', 'i', array((int) $id));
        } elseif ($used && (int) $used[0]['n'] > 0) {
            mn_cls_exec($connect, 'UPDATE cl_item SET ci_enabled = 0 WHERE ci_id = ? AND ci_product = ?', 'is', array((int) $id, $product));
            return array('ok' => true, 'disabled' => true, 'used' => (int) $used[0]['n']);
        }
        $ok = mn_cls_exec($connect, 'DELETE FROM cl_item WHERE ci_id = ? AND ci_product = ?', 'is', array((int) $id, $product));
        return array('ok' => (bool) $ok, 'disabled' => false);
    }
}

if (!function_exists('mn_cls_reorder')) {
    function mn_cls_reorder($connect, $product, $kind, array $ids)
    {
        $sql = array(
            'item'    => 'UPDATE cl_item SET ci_step = ? WHERE ci_id = ? AND ci_product = ?',
            'symptom' => 'UPDATE cl_symptom SET cs_order = ? WHERE cs_id = ? AND cs_product = ?',
            'group'   => 'UPDATE cl_group SET cg_order = ? WHERE cg_id = ? AND cg_product = ?',
        );
        if (!isset($sql[$kind])) { return array('ok' => false, 'error' => 'ประเภทไม่ถูกต้อง'); }
        $n = 0;
        foreach ($ids as $id) {
            $n++;
            mn_cls_exec($connect, $sql[$kind], 'iis', array($n, (int) $id, $product));
        }
        return array('ok' => true);
    }
}

if (!function_exists('mn_cls_save_named')) {
    function mn_cls_save_named($connect, $product, $kind, array $in)
    {
        $id = isset($in['id']) ? (int) $in['id'] : 0;
        $name = mn_cls_clip(isset($in['name']) ? $in['name'] : '', 100);
        $note = mn_cls_clip(isset($in['note']) ? $in['note'] : '', 300);
        if ($name === '') { return array('ok' => false, 'error' => 'กรอกชื่อ'); }
        $t = $kind === 'symptom'
            ? array('tbl' => 'cl_symptom', 'id' => 'cs_id', 'name' => 'cs_name', 'prod' => 'cs_product', 'ord' => 'cs_order')
            : array('tbl' => 'cl_group', 'id' => 'cg_id', 'name' => 'cg_name', 'prod' => 'cg_product', 'ord' => 'cg_order');

        $dup = mn_cls_query_all($connect,
            "SELECT {$t['id']} AS id FROM {$t['tbl']} WHERE {$t['prod']} = ? AND {$t['name']} = ? AND {$t['id']} <> ?",
            'ssi', array($product, $name, $id)
        );
        if ($dup) { return array('ok' => false, 'error' => 'มีชื่อนี้อยู่แล้ว'); }

        if ($id > 0) {
            if (!mn_cls_belongs($connect, $kind, $id, $product)) { return array('ok' => false, 'error' => 'ไม่พบรายการนี้'); }
            $ok = $kind === 'symptom'
                ? mn_cls_exec($connect, 'UPDATE cl_symptom SET cs_name = ? WHERE cs_id = ? AND cs_product = ?', 'sis', array($name, $id, $product))
                : mn_cls_exec($connect, 'UPDATE cl_group SET cg_name = ?, cg_note = ? WHERE cg_id = ? AND cg_product = ?', 'ssis', array($name, $note, $id, $product));
            return array('ok' => (bool) $ok, 'id' => $id);
        }
        $next = mn_cls_query_all($connect, "SELECT COALESCE(MAX({$t['ord']}), 0) + 1 AS n FROM {$t['tbl']} WHERE {$t['prod']} = ?", 's', array($product));
        $ord = $next ? (int) $next[0]['n'] : 1;
        $ok = $kind === 'symptom'
            ? mn_cls_exec($connect, 'INSERT INTO cl_symptom (cs_product, cs_name, cs_order) VALUES (?, ?, ?)', 'ssi', array($product, $name, $ord))
            : mn_cls_exec($connect, 'INSERT INTO cl_group (cg_product, cg_name, cg_order, cg_note) VALUES (?, ?, ?, ?)', 'ssis', array($product, $name, $ord, $note));
        return array('ok' => (bool) $ok, 'id' => $ok ? (int) mysqli_insert_id($connect) : 0);
    }
}

if (!function_exists('mn_cls_delete_named')) {
    function mn_cls_delete_named($connect, $product, $kind, $id)
    {
        if (!mn_cls_belongs($connect, $kind, $id, $product)) { return array('ok' => false, 'error' => 'ไม่พบรายการนี้'); }
        if ($kind === 'symptom') {
            $n = mn_cls_query_all($connect, 'SELECT COUNT(*) AS n FROM cl_item WHERE ci_symptom_id = ? AND ci_product = ?', 'is', array((int) $id, $product));
            if ($n && (int) $n[0]['n'] > 0) {
                return array('ok' => false, 'error' => 'อาการนี้ยังมีข้อตรวจ ' . (int) $n[0]['n'] . ' ข้อ — ย้ายหรือลบข้อตรวจก่อน');
            }
            $ok = mn_cls_exec($connect, 'DELETE FROM cl_symptom WHERE cs_id = ? AND cs_product = ?', 'is', array((int) $id, $product));
            return array('ok' => (bool) $ok);
        }
        mn_cls_exec($connect, 'UPDATE cl_item SET ci_group_id = 0 WHERE ci_group_id = ? AND ci_product = ?', 'is', array((int) $id, $product));
        $ok = mn_cls_exec($connect, 'DELETE FROM cl_group WHERE cg_id = ? AND cg_product = ?', 'is', array((int) $id, $product));
        return array('ok' => (bool) $ok);
    }
}

/**
 * หาหรือสร้างอาการตามชื่อบนรุ่นปลายทาง — symptom_id 0 = ตรวจพื้นฐาน ไม่สร้างแถว
 *
 * @return int cs_id หรือ 0
 */
if (!function_exists('mn_cls_find_or_create_symptom')) {
    function mn_cls_find_or_create_symptom($connect, $product, $symptom_id, $symptom_name)
    {
        if ((int) $symptom_id === 0) {
            return 0;
        }
        $name = mn_cls_clip($symptom_name, 100);
        if ($name === '') {
            return 0;
        }
        $rows = mn_cls_query_all($connect,
            'SELECT cs_id FROM cl_symptom WHERE cs_product = ? AND cs_name = ? LIMIT 1',
            'ss', array($product, $name)
        );
        if ($rows) {
            return (int) $rows[0]['cs_id'];
        }
        $r = mn_cls_save_named($connect, $product, 'symptom', array('id' => 0, 'name' => $name));

        return $r['ok'] ? (int) $r['id'] : 0;
    }
}

/**
 * หาหรือสร้างกลุ่มชิ้นส่วนตามชื่อบนรุ่นปลายทาง — group_id 0 = ไม่ระบุกลุ่ม
 */
if (!function_exists('mn_cls_find_or_create_group')) {
    function mn_cls_find_or_create_group($connect, $product, $group_id, $group_name, $group_note)
    {
        if ((int) $group_id === 0) {
            return 0;
        }
        $name = mn_cls_clip($group_name, 100);
        if ($name === '') {
            return 0;
        }
        $rows = mn_cls_query_all($connect,
            'SELECT cg_id FROM cl_group WHERE cg_product = ? AND cg_name = ? LIMIT 1',
            'ss', array($product, $name)
        );
        if ($rows) {
            return (int) $rows[0]['cg_id'];
        }
        $r = mn_cls_save_named($connect, $product, 'group', array('id' => 0, 'name' => $name, 'note' => $group_note));

        return $r['ok'] ? (int) $r['id'] : 0;
    }
}

/**
 * คัดลอกข้อตรวจที่เลือกจากรุ่นต้นทางไปหลายรุ่น — สร้างอาการ/กลุ่มชื่อเดียวกันถ้ายังไม่มี ข้ามข้อซ้ำ (คำถาม+อาการ+กลุ่มเดียวกัน)
 *
 * @param array<int> $item_ids
 * @param array<int, string> $targets รายชื่อรุ่นปลายทาง
 * @return array{ok:bool,error?:string,copied?:int,skipped?:int,warnings?:array}
 */
if (!function_exists('mn_cls_copy_items')) {
    function mn_cls_copy_items($connect, $source, array $item_ids, array $targets, $by)
    {
        $source = trim((string) $source);
        if ($source === '' || !mn_cls_product_exists($connect, $source)) {
            return array('ok' => false, 'error' => 'ไม่พบรุ่นต้นทาง');
        }
        $item_ids = array_values(array_unique(array_filter(array_map('intval', $item_ids), function ($v) { return $v > 0; })));
        if ($item_ids === array()) {
            return array('ok' => false, 'error' => 'เลือกอย่างน้อย 1 ข้อตรวจ');
        }
        $tgt = array();
        foreach ($targets as $t) {
            $t = trim((string) $t);
            if ($t === '' || $t === $source) { continue; }
            if (!mn_cls_product_exists($connect, $t)) { continue; }
            $tgt[$t] = true;
        }
        $tgt = array_keys($tgt);
        if ($tgt === array()) {
            return array('ok' => false, 'error' => 'เลือกอย่างน้อย 1 รุ่นปลายทาง');
        }

        $sym_rows = mn_cls_query_all($connect,
            'SELECT cs_id, cs_name FROM cl_symptom WHERE cs_product = ?',
            's', array($source)
        );
        $sym_name = array();
        foreach ($sym_rows as $r) { $sym_name[(int) $r['cs_id']] = (string) $r['cs_name']; }

        $grp_rows = mn_cls_query_all($connect,
            'SELECT cg_id, cg_name, cg_note FROM cl_group WHERE cg_product = ?',
            's', array($source)
        );
        $grp_name = array();
        $grp_note = array();
        foreach ($grp_rows as $r) {
            $gid = (int) $r['cg_id'];
            $grp_name[$gid] = (string) $r['cg_name'];
            $grp_note[$gid] = (string) $r['cg_note'];
        }

        $item_rows = array();
        foreach ($item_ids as $id) {
            if (!mn_cls_belongs($connect, 'item', $id, $source)) {
                return array('ok' => false, 'error' => 'ไม่พบข้อตรวจ #' . $id . ' ในรุ่นนี้');
            }
            $rows = mn_cls_query_all($connect, 'SELECT * FROM cl_item WHERE ci_id = ? AND ci_product = ? LIMIT 1', 'is', array($id, $source));
            if ($rows) { $item_rows[] = $rows[0]; }
        }

        $warnings = array();
        $copied = 0;
        $skipped = 0;
        mysqli_begin_transaction($connect);
        try {
            foreach ($tgt as $product) {
                $share = mn_cls_query_all($connect, 'SELECT cp_share_from FROM cl_product WHERE cp_product = ?', 's', array($product));
                if ($share && trim((string) $share[0]['cp_share_from']) !== '') {
                    $warnings[] = 'ข้าม ' . $product . ' (ใช้รายการตรวจร่วมกับรุ่นอื่นอยู่)';
                    continue;
                }
                foreach ($item_rows as $row) {
                    $src_sym = (int) $row['ci_symptom_id'];
                    $src_grp = (int) $row['ci_group_id'];
                    $sym_id = mn_cls_find_or_create_symptom(
                        $connect,
                        $product,
                        $src_sym,
                        isset($sym_name[$src_sym]) ? $sym_name[$src_sym] : ''
                    );
                    $grp_id = mn_cls_find_or_create_group(
                        $connect,
                        $product,
                        $src_grp,
                        isset($grp_name[$src_grp]) ? $grp_name[$src_grp] : '',
                        isset($grp_note[$src_grp]) ? $grp_note[$src_grp] : ''
                    );
                    if ($src_sym > 0 && $sym_id === 0) {
                        $warnings[] = 'ข้ามข้อ "' . mn_cls_clip($row['ci_question'], 80) . '" ที่ ' . $product . ' (สร้างอาการไม่สำเร็จ)';
                        $skipped++;
                        continue;
                    }
                    $question = (string) $row['ci_question'];
                    $dup = mn_cls_query_all($connect,
                        'SELECT ci_id FROM cl_item WHERE ci_product = ? AND ci_symptom_id = ? AND ci_group_id = ? AND ci_question = ? LIMIT 1',
                        'siis', array($product, $sym_id, $grp_id, $question)
                    );
                    if ($dup) {
                        $skipped++;
                        continue;
                    }
                    $next = mn_cls_query_all($connect,
                        'SELECT COALESCE(MAX(ci_step), 0) + 1 AS n FROM cl_item WHERE ci_product = ? AND ci_symptom_id = ?',
                        'si', array($product, $sym_id)
                    );
                    $step = $next ? (int) $next[0]['n'] : 1;
                    $ok = mn_cls_exec($connect,
                        'INSERT INTO cl_item (ci_product, ci_symptom_id, ci_group_id, ci_step, ci_question, ci_hint, ci_rate_on_fail, ci_unit,'
                        . ' ci_val_min, ci_val_max, ci_opts, ci_opt_rates, ci_opt_colors, ci_multi, ci_opt_notes, ci_opt_groups, ci_opt_photos, ci_opt_hides, ci_opt_oks, ci_photo_fail, ci_auto_source, ci_enabled)'
                        . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, ?)',
                        'siiissssddsssissssiis',
                        array(
                            $product, $sym_id, $grp_id, $step,
                            $row['ci_question'], $row['ci_hint'], $row['ci_rate_on_fail'], $row['ci_unit'],
                            $row['ci_val_min'], $row['ci_val_max'], $row['ci_opts'], $row['ci_opt_rates'], $row['ci_opt_colors'],
                            (int) $row['ci_multi'], $row['ci_opt_notes'], $row['ci_opt_groups'], $row['ci_opt_photos'],
                            $row['ci_opt_oks'], (int) $row['ci_photo_fail'], $row['ci_auto_source'], (int) $row['ci_enabled'],
                        )
                    );
                    if (!$ok) {
                        throw new Exception('บันทึกข้อตรวจที่ ' . $product . ' ไม่สำเร็จ');
                    }
                    $copied++;
                }
                $now = date('Y-m-d H:i');
                $by_s = mb_substr((string) $by, 0, 100, 'UTF-8');
                mn_cls_exec($connect,
                    'INSERT INTO cl_product (cp_product, cp_share_from, cp_updated_at, cp_updated_by) VALUES (?, \'\', ?, ?)'
                    . ' ON DUPLICATE KEY UPDATE cp_updated_at = VALUES(cp_updated_at), cp_updated_by = VALUES(cp_updated_by)',
                    'sss', array($product, $now, $by_s)
                );
            }
            mysqli_commit($connect);
        } catch (Exception $e) {
            mysqli_rollback($connect);

            return array('ok' => false, 'error' => $e->getMessage());
        }
        if ($copied === 0 && $skipped === 0 && $warnings !== array()) {
            return array('ok' => false, 'error' => implode("\n", $warnings));
        }

        return array('ok' => true, 'copied' => $copied, 'skipped' => $skipped, 'warnings' => $warnings);
    }
}

if (!function_exists('mn_cls_set_share')) {
    function mn_cls_set_share($connect, $product, $from, $by)
    {
        $from = trim((string) $from);
        if ($from !== '') {
            if ($from === $product) { return array('ok' => false, 'error' => 'เลือกรุ่นอื่นที่ไม่ใช่รุ่นนี้'); }
            if (!mn_cls_product_exists($connect, $from)) { return array('ok' => false, 'error' => 'ไม่พบรุ่นที่เลือก'); }
            $chain = mn_cls_query_all($connect, 'SELECT cp_share_from FROM cl_product WHERE cp_product = ?', 's', array($from));
            if ($chain && trim((string) $chain[0]['cp_share_from']) !== '') {
                return array('ok' => false, 'error' => 'รุ่น ' . $from . ' ใช้ร่วมกับรุ่นอื่นอยู่แล้ว — เลือกรุ่นต้นทางแทน');
            }
            $dep = mn_cls_query_all($connect, 'SELECT cp_product FROM cl_product WHERE cp_share_from = ?', 's', array($product));
            if ($dep) { return array('ok' => false, 'error' => 'มีรุ่นอื่นใช้รายการตรวจของรุ่นนี้อยู่ จึงตั้งให้รุ่นนี้ใช้ร่วมกับรุ่นอื่นไม่ได้'); }
        }
        $now = date('Y-m-d H:i');
        $by = mb_substr((string) $by, 0, 100, 'UTF-8');
        $ok = mn_cls_exec($connect,
            'INSERT INTO cl_product (cp_product, cp_share_from, cp_updated_at, cp_updated_by) VALUES (?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE cp_share_from = VALUES(cp_share_from), cp_updated_at = VALUES(cp_updated_at), cp_updated_by = VALUES(cp_updated_by)',
            'ssss', array($product, $from, $now, $by)
        );
        return array('ok' => (bool) $ok);
    }
}

/**
 * สรุปประวัติการซ่อมของรุ่น: รายการซ่อมที่ใช้บ่อย + ชุดรายการซ่อมที่พบบ่อย
 */
if (!function_exists('mn_cls_history')) {
    function mn_cls_history($connect, $product)
    {
        $cols = array();
        for ($i = 1; $i <= 10; $i++) { $cols[] = 'trp_repair_no' . $i; }
        $rows = mn_cls_query_all($connect,
            'SELECT trp_receive_date, trp_repair_inform, trp_repair_technician, ' . implode(', ', $cols)
            . ' FROM transac_repair WHERE trp_product = ? ORDER BY trp_id DESC LIMIT 3000',
            's', array($product)
        );
        $jobs = array();
        foreach ($rows as $r) {
            $parts = array();
            foreach ($cols as $c) {
                $v = trim((string) $r[$c]);
                if ($v !== '' && !in_array($v, $parts, true)) { $parts[] = $v; }
            }
            if (!$parts) { continue; }
            $jobs[] = array(
                'd' => (string) $r['trp_receive_date'],
                'inf' => mn_cls_clip($r['trp_repair_inform'], 500),
                'tech' => mn_cls_clip($r['trp_repair_technician'], 500),
                'parts' => $parts,
            );
        }
        $good = function ($t) { return mb_strlen(preg_replace('/[\s\-.]/u', '', $t), 'UTF-8') >= 6; };
        $freq = array();
        foreach ($jobs as $j) { foreach ($j['parts'] as $p) { $freq[$p] = isset($freq[$p]) ? $freq[$p] + 1 : 1; } }
        arsort($freq);

        $parts = array();
        $used = array();
        foreach (array_slice($freq, 0, 15, true) as $name => $n) {
            $ex = '';
            foreach ($jobs as $j) {
                if (in_array((string) $name, $j['parts'], true) && $good($j['tech']) && !isset($used[$j['tech']])) {
                    $ex = $j['tech'];
                    $used[$j['tech']] = true;
                    break;
                }
            }
            $parts[] = array('name' => (string) $name, 'n' => (int) $n, 'ex' => mb_substr($ex, 0, 180, 'UTF-8'));
        }

        $combos = array();
        foreach ($jobs as $j) {
            $k = $j['parts'];
            sort($k);
            $key = implode('|', $k);
            if (!isset($combos[$key])) { $combos[$key] = array(); }
            $combos[$key][] = $j;
        }
        uasort($combos, function ($a, $b) { return count($b) - count($a); });
        $combo_out = array();
        foreach (array_slice($combos, 0, 12, true) as $key => $list) {
            $label = explode('|', (string) $key);
            usort($label, function ($a, $b) use ($freq) { return $freq[$b] - $freq[$a]; });
            $inf = array();
            foreach ($list as $j) {
                if (!$good($j['inf'])) { continue; }
                $k2 = mb_strtolower($j['inf'], 'UTF-8');
                if (!isset($inf[$k2])) { $inf[$k2] = array('text' => mb_substr($j['inf'], 0, 70, 'UTF-8'), 'n' => 0); }
                $inf[$k2]['n']++;
            }
            uasort($inf, function ($a, $b) { return $b['n'] - $a['n']; });
            $ex = array();
            $seen = array();
            foreach ($list as $j) {
                if (count($ex) >= 2) { break; }
                if (!$good($j['tech']) || isset($seen[$j['tech']])) { continue; }
                $seen[$j['tech']] = true;
                $ex[] = array('d' => $j['d'], 'text' => mb_substr($j['tech'], 0, 160, 'UTF-8'));
            }
            $combo_out[] = array('parts' => $label, 'n' => count($list), 'inform' => array_values(array_slice($inf, 0, 3)), 'examples' => $ex);
        }
        return array('total' => count($jobs), 'parts' => $parts, 'combos' => $combo_out);
    }
}
