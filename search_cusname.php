<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * Endpoint autocomplete ค้นชื่อ End user / ผู้ว่าจ้าง — ส่งกลับ `<p>` ต่อแถว
 * อ่านจาก MySQL biton_leasing ผ่าน includes/mysql_customer_search.php
 * ถ้าชื่อตรง Blacklist จะมีไอคอน fa-ban ท้ายรายการ
 */

date_default_timezone_set('Asia/Bangkok');
require_once __DIR__ . '/includes/require_auth.php';
header('Content-Type: text/html; charset=utf-8');
require_once __DIR__ . '/includes/mysql_odbc_compat.php';
require_once __DIR__ . '/includes/mysql_customer_search.php';
require_once __DIR__ . '/includes/customer_blacklist_helpers.php';

$term = isset($_REQUEST['term']) ? (string) $_REQUEST['term'] : '';
foreach (maintenance_new_mysql_search_customer_enduser_lines($term) as $line) {
    mn_customer_blacklist_echo_suggest_p($connect, $line);
}