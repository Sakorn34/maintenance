<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * ช่วยแปลงชื่อรายการซ่อมภายใน (Rate / trp_repair_no) เป็นข้อความในเอกสาร PDF
 * อ่านจาก cl_rate_doc ผ่าน maintenance_checklist_fetch_rate_docs
 */

if (!function_exists('mn_doc_rate_key')) {
    /**
     * คีย์จับคู่ชื่อรายการซ่อม — ยุบช่องว่าง
     */
    function mn_doc_rate_key($name)
    {
        $s = trim(preg_replace('/\s+/u', ' ', (string) $name));

        return $s === '' ? '' : $s;
    }
}

if (!function_exists('mn_doc_rate_map')) {
    /**
     * โหลดแมปข้อความเอกสารต่อรุ่น (พร้อมรุ่นต้นทางจาก share)
     *
     * @return array<string, array{assess: string, qv: string}>
     */
    function mn_doc_rate_map($connect, $product)
    {
        if (!function_exists('maintenance_checklist_fetch_rate_docs')) {
            require_once __DIR__ . '/checklist_helpers.php';
        }
        maintenance_checklist_ensure_tables($connect);

        return maintenance_checklist_fetch_rate_docs($connect, (string) $product);
    }
}

if (!function_exists('mn_doc_rate_label')) {
    /**
     * ข้อความแสดงในเอกสาร — $which = assess|qv
     */
    function mn_doc_rate_label(array $map, $internalName, $which = 'assess')
    {
        $key = mn_doc_rate_key($internalName);
        if ($key === '') { return ''; }
        $which = $which === 'qv' ? 'qv' : 'assess';
        if (isset($map[$key])) {
            $row = $map[$key];
            $txt = $which === 'qv'
                ? ($row['qv'] !== '' ? $row['qv'] : $row['assess'])
                : $row['assess'];
            if ($txt !== '') { return $txt; }
        }

        return $key;
    }
}

if (!function_exists('mn_doc_rate_labels_for_job')) {
    /**
     * แปลงรายการซ่อมจากแถว transac_repair สำหรับเอกสาร (รวม clean/solder/spray/fw)
     *
     * @return array<int, array{key: string, label: string}>
     */
    function mn_doc_rate_labels_for_job($connect, $product, array $row, $which = 'qv')
    {
        $map = mn_doc_rate_map($connect, $product);
        $out = array();
        for ($n = 1; $n <= 10; $n++) {
            $k = 'trp_repair_no' . $n;
            if (empty($row[$k])) { continue; }
            $name = (string) $row[$k];
            $out[] = array('key' => $name, 'label' => mn_doc_rate_label($map, $name, $which));
        }
        foreach (array('trp_clean', 'trp_repeat_solder', 'trp_spray', 'trp_fw') as $k) {
            if (empty($row[$k])) { continue; }
            $name = (string) $row[$k];
            $out[] = array('key' => $name, 'label' => mn_doc_rate_label($map, $name, $which));
        }

        return $out;
    }
}

if (!function_exists('mn_doc_qv_repair_lines')) {
    /**
     * รายการซ่อมสำหรับใบเสนอราคา — แยกชุดอะไหล่พร้อมรายการย่อย
     *
     * @return array<int, array{type: string, key: string, label: string, members?: array}>
     */
    function mn_doc_qv_repair_lines($connect, $product, array $row, $which = 'qv')
    {
        $map = mn_doc_rate_map($connect, $product);
        $bundleMap = array();
        foreach (maintenance_checklist_fetch_bundles($connect, $product) as $b) {
            $bn = isset($b['bundle']) ? trim((string) $b['bundle']) : '';
            if ($bn === '') { continue; }
            $bundleMap[$bn] = isset($b['members']) && is_array($b['members']) ? $b['members'] : array();
        }
        $keys = array();
        for ($n = 1; $n <= 10; $n++) {
            $k = 'trp_repair_no' . $n;
            if (empty($row[$k])) { continue; }
            $name = trim((string) $row[$k]);
            if ($name !== '' && !in_array($name, $keys, true)) { $keys[] = $name; }
        }
        foreach (array('trp_clean', 'trp_repeat_solder', 'trp_spray', 'trp_fw') as $fk) {
            if (empty($row[$fk])) { continue; }
            $name = trim((string) $row[$fk]);
            if ($name !== '' && !in_array($name, $keys, true)) { $keys[] = $name; }
        }
        $out = array();
        foreach ($keys as $name) {
            if (isset($bundleMap[$name])) {
                $memOut = array();
                foreach ($bundleMap[$name] as $m) {
                    $m = trim((string) $m);
                    if ($m === '') { continue; }
                    $memOut[] = array('key' => $m, 'label' => mn_doc_rate_label($map, $m, $which));
                }
                $out[] = array(
                    'type'    => 'bundle',
                    'key'     => $name,
                    'label'   => mn_doc_rate_label($map, $name, $which),
                    'members' => $memOut,
                );
                continue;
            }
            $out[] = array(
                'type'  => 'single',
                'key'   => $name,
                'label' => mn_doc_rate_label($map, $name, $which),
            );
        }

        return $out;
    }
}