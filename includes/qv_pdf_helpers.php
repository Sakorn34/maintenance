<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * ฉบับแก้ไขของใบเสนอราคา (PDF) ต่อรายการซ่อม — เก็บ HTML จากตัวอย่างก่อนพิมพ์ ไม่แตะ trp_qv_*
 *
 * ตาราง cl_qv_pdf_edit: qe_trp_id (PK), qe_html, qe_sig, qe_by, qe_at
 */

require_once __DIR__ . '/assess_pdf_helpers.php';

if (!defined('MN_QV_PDF_MAX')) { define('MN_QV_PDF_MAX', MN_ASSESS_PDF_MAX); }

if (!function_exists('mn_qv_pdf_ensure')) {
    function mn_qv_pdf_ensure($connect)
    {
        static $done = false;
        if ($done) { return; }
        $done = true;
        mysqli_query($connect,
            'CREATE TABLE IF NOT EXISTS `cl_qv_pdf_edit` ('
            . '`qe_trp_id` INT NOT NULL PRIMARY KEY,'
            . '`qe_html` MEDIUMTEXT NOT NULL,'
            . '`qe_sig` VARCHAR(16) NOT NULL DEFAULT \'\','
            . '`qe_by` VARCHAR(100) NOT NULL DEFAULT \'\','
            . '`qe_at` DATETIME NOT NULL'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }
}

if (!function_exists('mn_qv_pdf_fetch')) {
    function mn_qv_pdf_fetch($connect, $trp_id)
    {
        $id = (int) $trp_id;
        if ($id < 1) { return null; }
        mn_qv_pdf_ensure($connect);
        $stmt = mysqli_prepare($connect, 'SELECT qe_html, qe_sig, qe_by, qe_at FROM cl_qv_pdf_edit WHERE qe_trp_id = ? LIMIT 1');
        if (!$stmt) { return null; }
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        if (!$row) { return null; }

        return array('html' => (string) $row['qe_html'], 'sig' => (string) $row['qe_sig'], 'by' => (string) $row['qe_by'], 'at' => (string) $row['qe_at']);
    }
}

if (!function_exists('mn_qv_pdf_save')) {
    function mn_qv_pdf_save($connect, $trp_id, $html, $sig, $by)
    {
        mn_qv_pdf_ensure($connect);
        $id = (int) $trp_id;
        $clean = mn_assess_pdf_sanitize($html);
        $sig = substr(preg_replace('/[^0-9a-f]/', '', strtolower((string) $sig)), 0, 16);
        $who = mb_substr(trim((string) $by), 0, 100, 'UTF-8');
        $now = date('Y-m-d H:i:s');
        $stmt = mysqli_prepare($connect,
            'INSERT INTO cl_qv_pdf_edit (qe_trp_id, qe_html, qe_sig, qe_by, qe_at) VALUES (?, ?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE qe_html = VALUES(qe_html), qe_sig = VALUES(qe_sig), qe_by = VALUES(qe_by), qe_at = VALUES(qe_at)');
        if (!$stmt) { return null; }
        mysqli_stmt_bind_param($stmt, 'issss', $id, $clean, $sig, $who, $now);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        return $ok ? array('html' => $clean, 'sig' => $sig, 'by' => $who, 'at' => $now) : null;
    }
}

if (!function_exists('mn_qv_pdf_delete')) {
    function mn_qv_pdf_delete($connect, $trp_id)
    {
        mn_qv_pdf_ensure($connect);
        $id = (int) $trp_id;
        $stmt = mysqli_prepare($connect, 'DELETE FROM cl_qv_pdf_edit WHERE qe_trp_id = ?');
        if (!$stmt) { return false; }
        mysqli_stmt_bind_param($stmt, 'i', $id);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        return (bool) $ok;
    }
}