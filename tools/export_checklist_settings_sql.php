<?php
/**
 * ส่งออกค่าตั้ง checklist จากระบบทดลอง (test-tom → biton_maintenance_test) เป็นไฟล์ .sql สำหรับ import เข้าฐานจริง biton_maintenance
 *
 * ดึงผ่าน checklist_export บน server (token ใน config/checklist_sync.local.php) — ไม่ต้องเข้า phpMyAdmin ฝั่งทดสอบ
 * เอาเฉพาะค่าตั้ง ไม่มีข้อมูลใบงาน/รูป | ไม่มี hash รหัสล็อกหน้าตั้งค่า (checklist_export ไม่ส่งออกให้อยู่แล้ว)
 *
 * ใช้: php tools/export_checklist_settings_sql.php
 *      php tools/export_checklist_settings_sql.php --from-local   (ใช้ค่าในฐาน localhost แทน server)
 * ผลลัพธ์: deploy/prod/checklist_settings_<วันเวลา>.sql
 */

date_default_timezone_set('Asia/Bangkok');
$_SERVER['HTTP_HOST'] = 'localhost';
$root = dirname(__DIR__);
require $root . '/includes/mysql_odbc_compat.php';
require_once $root . '/includes/checklist_helpers.php';
require_once $root . '/includes/checklist_sync_helpers.php';

// ค่าตั้งที่ย้าย (logistics_carrier ไม่ย้าย — ฐานจริงมีข้อมูลขนส่งของตัวเองอยู่แล้ว)
$tables = array('cl_product', 'cl_symptom', 'cl_group', 'cl_item', 'cl_rate_bundle', 'cl_rate_reason', 'cl_rate_doc', 'cl_group_doc', 'cl_item_doc', 'cl_setting', 'product_warranty');

$from_local = in_array('--from-local', $argv, true);
if ($from_local) {
    maintenance_checklist_ensure_tables($connect);
    $data = mn_cl_sync_export($connect);
    $source = 'ฐาน localhost';
} else {
    list($data, $err) = mn_cl_sync_fetch_remote(mn_cl_sync_config());
    if (!$data) { fwrite(STDERR, "ดึงจาก server ไม่ได้: $err\n"); exit(1); }
    $source = 'server ระบบทดลอง (test-tom / biton_maintenance_test) ส่งออกเมื่อ ' . $data['exported_at'];
}

// โครงตารางใช้แบบเดียวกับที่โค้ดสร้าง (จากฐาน localhost) — ตรงกับที่ระบบจริงจะใช้
maintenance_checklist_ensure_tables($connect);
mn_cl_sync_ensure($connect);

function ex_q($connect, $v)
{
    return $v === null ? 'NULL' : "'" . mysqli_real_escape_string($connect, (string) $v) . "'";
}

$sql = array(
    '-- ค่าตั้ง checklist สำหรับ import เข้าฐานจริง biton_maintenance',
    '-- ที่มา: ' . $source,
    '-- สร้างเมื่อ: ' . date('Y-m-d H:i:s'),
    '-- ไม่มีข้อมูลใบงาน / รูป / hash รหัสล็อกหน้าตั้งค่า',
    '-- import แล้วตารางเหล่านี้จะถูกแทนที่ทั้งตาราง (DROP + CREATE) — ตารางอื่นไม่ถูกแตะ',
    '',
    'SET NAMES utf8mb4;',
    'SET FOREIGN_KEY_CHECKS = 0;',
    '',
);
$summary = array();
foreach ($tables as $t) {
    if (!isset($data['tables'][$t])) { fwrite(STDERR, "ไม่มีตาราง $t ในข้อมูลที่ดึงมา\n"); exit(1); }
    $cols = $data['tables'][$t]['columns'];
    $rows = $data['tables'][$t]['rows'];
    $res = mysqli_query($connect, 'SHOW CREATE TABLE `' . $t . '`');
    $row = $res ? mysqli_fetch_row($res) : null;
    if (!$row) { fwrite(STDERR, "อ่านโครงตาราง $t ในเครื่องไม่ได้\n"); exit(1); }
    $local_cols = mn_cl_sync_columns($connect, $t);
    $missing = array_diff($cols, $local_cols);
    if ($missing) { fwrite(STDERR, "ตาราง $t บน server มีคอลัมน์ที่ในเครื่องไม่มี: " . implode(', ', $missing) . "\n"); exit(1); }
    $create = preg_replace('/ AUTO_INCREMENT=\d+/', '', $row[1]);
    // server จริงเป็น MariaDB 10.11 — ไม่รู้จัก collation ของ MySQL 8 (utf8mb4_0900_*) ใช้ utf8mb4_unicode_ci แทน
    $create = preg_replace('/utf8mb4_0900_[a-z_]+/', 'utf8mb4_unicode_ci', $create);
    $create = str_replace(' /*!80016 DEFAULT ENCRYPTION=\'N\' */', '', $create);
    $sql[] = '-- ' . $t . ' (' . count($rows) . ' แถว)';
    $sql[] = 'DROP TABLE IF EXISTS `' . $t . '`;';
    $sql[] = $create . ';';
    $collist = '`' . implode('`, `', $cols) . '`';
    foreach (array_chunk($rows, 200) as $chunk) {
        $vals = array();
        foreach ($chunk as $r) {
            $vals[] = '(' . implode(', ', array_map(function ($v) use ($connect) { return ex_q($connect, $v); }, $r)) . ')';
        }
        $sql[] = 'INSERT INTO `' . $t . '` (' . $collist . ") VALUES\n" . implode(",\n", $vals) . ';';
    }
    $sql[] = '';
    $summary[] = str_pad($t, 18) . count($rows) . ' แถว';
}
$sql[] = 'SET FOREIGN_KEY_CHECKS = 1;';

$dir = $root . '/deploy/prod';
if (!is_dir($dir)) { mkdir($dir, 0777, true); }
$file = $dir . '/checklist_settings_' . date('Y-m-d_H-i') . '.sql';
file_put_contents($file, implode("\n", $sql) . "\n");
maintenance_db_odbc_close($connect);

echo "ที่มา: $source\n" . implode("\n", $summary) . "\n";
echo 'ไฟล์: ' . str_replace('\\', '/', substr($file, strlen($root) + 1)) . ' (' . round(filesize($file) / 1024, 1) . " KB)\n";
