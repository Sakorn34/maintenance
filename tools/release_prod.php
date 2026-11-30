<?php
/**
 * ชุดอัปโหลดขึ้น server ใช้งานจริง (production /maintenance) แบบมีเวอร์ชันกำกับ
 * ขั้นตอนเต็มอยู่ใน docs/DEPLOY_PRODUCTION.md — AI ทุกตัวใช้คำสั่งนี้เท่านั้น ห้ามคัดไฟล์เอง
 *
 *   php tools/release_prod.php status
 *       ดูว่า server อยู่เวอร์ชันไหน และมีไฟล์รออัปโหลดกี่ไฟล์
 *
 *   php tools/release_prod.php build 2026-11-30-p1 --baseline-dir="DB-project/maintenance30_11_2569"
 *       ครั้งแรก: เทียบกับสำเนาที่โหลดมาจาก server
 *
 *   php tools/release_prod.php build 2026-12-05-p2
 *       ครั้งต่อไป: เทียบกับ docs/deploy/server_state.txt (สิ่งที่อยู่บน server ตามที่บันทึกไว้)
 *       ได้เฉพาะไฟล์ใหม่ + ไฟล์ที่แก้ไข
 *
 *   php tools/release_prod.php build 2026-12-05-p2 --full
 *       ทุกไฟล์ (ใช้เมื่อไม่แน่ใจว่า server ตรงกับที่บันทึกไว้)
 *
 *   ... build <เวอร์ชัน> --rebuild
 *       สร้างชุดเดิมใหม่ (เฉพาะชุดที่ยังไม่ mark ว่าอัปโหลด) เมื่อแก้โค้ดเพิ่มก่อนอัปโหลด
 *
 *   php tools/release_prod.php mark 2026-11-30-p1 [--deleted]
 *       หลังผู้ใช้แจ้งว่า "อัปโหลดแล้ว" เท่านั้น: บันทึกสถานะ server + ประวัติ
 *       --deleted = ผู้ใช้ลบไฟล์ใน DELETE_ON_SERVER.txt แล้ว
 *
 * ผลลัพธ์ build: deploy/prod/<เวอร์ชัน>/
 *   www/                  copy ทับรากโฟลเดอร์ maintenance บน server
 *   DEPLOY.txt            ขั้นตอนอัปโหลด + ตรวจ + ย้อนกลับ
 *   MANIFEST.txt          รายการไฟล์ + md5 + สถานะ (ใหม่/แก้ไข)
 *   DELETE_ON_SERVER.txt  ไฟล์ที่มีบน server แต่ไม่ใช้แล้ว (ให้ผู้ใช้ตัดสินใจลบ)
 *   RELEASE_NOTES.txt     คัดจาก docs/RELEASES.md หัวข้อเวอร์ชันนี้
 */

require __DIR__ . '/deploy_rules.php';

$root = dirname(__DIR__);
$state_file = $root . '/docs/deploy/server_state.txt';
$history_file = $root . '/docs/deploy/history.txt';
$releases_md = $root . '/docs/RELEASES.md';

function rp_fail($msg) { fwrite(STDERR, $msg . "\n"); exit(1); }

function rp_opt($argv, $name)
{
    foreach ($argv as $a) {
        if ($a === '--' . $name) { return true; }
        if (strpos($a, '--' . $name . '=') === 0) { return trim(substr($a, strlen($name) + 3), "\"' "); }
    }
    return null;
}

/** @return array{version:string, files:array<string,string>} */
function rp_load_state($file)
{
    $st = array('version' => '', 'files' => array());
    if (!is_file($file)) { return $st; }
    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        if (strpos($line, '# version=') === 0) { $st['version'] = trim(substr($line, 10)); continue; }
        if ($line === '' || $line[0] === '#') { continue; }
        $p = array_map('trim', explode('|', $line));
        if (count($p) >= 2 && preg_match('/^[a-f0-9]{32}$/', $p[1])) { $st['files'][$p[0]] = $p[1]; }
    }
    return $st;
}

function rp_save_state($file, $version, array $files)
{
    ksort($files);
    $lines = array(
        '# สิ่งที่อยู่บน server production /maintenance ตอนนี้ (เขียนโดย tools/release_prod.php mark — ห้ามแก้มือ)',
        '# version=' . $version,
        '# updated=' . date('Y-m-d H:i:s'),
        '# path | md5 (ไม่สน CRLF/LF)',
    );
    foreach ($files as $rel => $h) { $lines[] = $rel . ' | ' . $h; }
    if (!is_dir(dirname($file))) { mkdir(dirname($file), 0777, true); }
    file_put_contents($file, implode("\n", $lines) . "\n");
}

/** สแกนสำเนาที่โหลดจาก server: ทุกไฟล์ */
function rp_scan_dir($dir)
{
    $out = array();
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile()) { continue; }
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1));
        $out[$rel] = mn_deploy_hash($f->getPathname());
    }
    ksort($out);
    return $out;
}

function rp_git($root, $args)
{
    $out = @shell_exec('git -C ' . escapeshellarg($root) . ' ' . $args . ' 2>&1');
    return trim((string) $out);
}

function rp_notes($md, $version)
{
    if (!is_file($md)) { return ''; }
    $txt = str_replace("\r\n", "\n", file_get_contents($md));
    if (!preg_match('/^## ' . preg_quote($version, '/') . '\b.*?(?=^## |\z)/ms', $txt, $m)) { return ''; }
    return trim($m[0]);
}

$cmd = isset($argv[1]) ? $argv[1] : '';
$version = isset($argv[2]) && strpos($argv[2], '--') !== 0 ? $argv[2] : '';

// ─ status ───────────────────────────────────────────────────────────────────
if ($cmd === 'status') {
    $st = rp_load_state($state_file);
    $local = mn_deploy_collect($root);
    $new = $chg = 0;
    foreach ($local as $rel => $abs) {
        if (!isset($st['files'][$rel])) { $new++; } elseif ($st['files'][$rel] !== mn_deploy_hash($abs)) { $chg++; }
    }
    echo 'เวอร์ชันบน server: ' . ($st['version'] !== '' ? $st['version'] : '(ยังไม่เคยบันทึก — ครั้งแรกใช้ --baseline-dir)') . "\n";
    echo 'รออัปโหลด: ใหม่ ' . $new . ' ไฟล์, แก้ไข ' . $chg . " ไฟล์\n";
    $built = glob($root . '/deploy/prod/*', GLOB_ONLYDIR);
    $hist = is_file($history_file) ? file_get_contents($history_file) : '';
    foreach ($built ? $built : array() as $d) {
        $v = basename($d);
        if (strpos($hist, '| ' . $v . ' |') === false) { echo 'สร้างแล้วแต่ยังไม่ mark ว่าอัปโหลด: ' . $v . "\n"; }
    }
    exit(0);
}

// ─ build ────────────────────────────────────────────────────────────────────
if ($cmd === 'build') {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}-p\d+$/', $version)) {
        rp_fail('ชื่อเวอร์ชันต้องเป็น ปปปป-ดด-วว-pN เช่น ' . date('Y-m-d') . '-p1');
    }
    $out = $root . '/deploy/prod/' . $version;
    $hist = is_file($history_file) ? file_get_contents($history_file) : '';
    if (strpos($hist, '| ' . $version . ' |') !== false) { rp_fail("เวอร์ชัน $version อัปโหลดไปแล้วตาม docs/deploy/history.txt — ตั้งเวอร์ชันใหม่ (เพิ่มเลข pN)"); }
    if (is_dir($out)) {
        // ยังไม่ได้อัปโหลด (ไม่อยู่ใน history) → สร้างทับได้ถ้าสั่ง --rebuild
        if (rp_opt($argv, 'rebuild') !== true) { rp_fail("มี deploy/prod/$version อยู่แล้ว — ยังไม่อัปโหลดและแก้โค้ดเพิ่ม: ใส่ --rebuild"); }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($out, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) { $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
        rmdir($out);
    }

    $full = rp_opt($argv, 'full') === true;
    $bdir = rp_opt($argv, 'baseline-dir');
    if (is_string($bdir) && $bdir !== '') {
        $abs = preg_match('#^([a-zA-Z]:|/)#', $bdir) ? $bdir : $root . '/' . $bdir;
        if (!is_dir($abs)) { rp_fail("ไม่พบโฟลเดอร์ baseline: $abs"); }
        $base = rp_scan_dir(rtrim(str_replace('\\', '/', $abs), '/'));
        $base_label = 'สำเนาจาก server: ' . $bdir;
        $base_version = '(ก่อนใช้ระบบเวอร์ชัน)';
    } else {
        $st = rp_load_state($state_file);
        if ($st['version'] === '' && !$full) {
            rp_fail("ยังไม่มี docs/deploy/server_state.txt — ครั้งแรกให้ใส่ --baseline-dir=<สำเนาจาก server> หรือ --full");
        }
        $base = $st['files'];
        $base_label = 'docs/deploy/server_state.txt';
        $base_version = $st['version'];
    }

    $local = mn_deploy_collect($root);
    $rows = array();
    foreach ($local as $rel => $abs) {
        $h = mn_deploy_hash($abs);
        if (!isset($base[$rel])) { $rows[$rel] = array('ใหม่', $h); continue; }
        if ($full || $base[$rel] !== $h) { $rows[$rel] = array($base[$rel] === $h ? 'เหมือนเดิม' : 'แก้ไข', $h); }
    }
    // ไฟล์บน server ที่ไม่อยู่ในชุดเราแล้ว (ไม่นับ config ที่ server เป็นเจ้าของ / storage / ไฟล์ .local)
    $owned = mn_deploy_server_owned_config();
    $gone = array();
    foreach ($base as $rel => $h) {
        if (isset($local[$rel]) || $rel === 'VERSION.txt' || in_array($rel, $owned, true)) { continue; }
        if (strpos($rel, 'storage/') === 0 || preg_match('/\.local\.php$/', $rel) || preg_match('#^config/.+\.json$#', $rel)) { continue; }
        $gone[] = $rel;
    }

    foreach (array_keys($rows) as $rel) {
        if (mn_deploy_is_secret($rel)) { rp_fail('พบไฟล์ลับในชุด — ยกเลิก: ' . $rel); }
    }
    // รหัสล็อกหน้าตั้งค่า (เก็บแค่ hash ไม่ใช่รหัสจริง) — ใส่เฉพาะเมื่อ server ยังไม่มี
    // ถ้าไม่มีไฟล์นี้และฐานยังไม่มี cl_setting.settings_pin_hash = หน้าตั้งค่าไม่ล็อก ใครล็อกอินก็แก้ได้
    $pin_rel = 'config/settings_pin.local.php';
    if (is_file($root . '/' . $pin_rel) && !isset($base[$pin_rel])) {
        $local[$pin_rel] = $root . '/' . $pin_rel;
        $rows[$pin_rel] = array('ใหม่', mn_deploy_hash($local[$pin_rel]));
    }
    if (!$rows) { rp_fail('ไม่มีไฟล์เปลี่ยนจาก ' . $base_label . ' — ไม่ต้องสร้างชุด'); }

    $www = $out . '/www';
    foreach ($rows as $rel => $r) {
        $dst = $www . '/' . $rel;
        if (!is_dir(dirname($dst))) { mkdir(dirname($dst), 0777, true); }
        if (!copy($local[$rel], $dst)) { rp_fail('copy ไม่สำเร็จ: ' . $rel); }
    }
    // เลขเวอร์ชันบน server (แสดงท้ายการ์ดโปรไฟล์ + หน้าตั้งค่า) — ใส่ทุกชุด
    file_put_contents($www . '/VERSION.txt', $version . "\n");
    $rows['VERSION.txt'] = array(isset($base['VERSION.txt']) ? 'แก้ไข' : 'ใหม่', md5($version . "\n"));
    ksort($rows);

    $commit = rp_git($root, 'rev-parse --short HEAD');
    $dirty = rp_git($root, 'status --porcelain') !== '';
    $cnt = array('ใหม่' => 0, 'แก้ไข' => 0, 'เหมือนเดิม' => 0);
    $m = array(
        '# MANIFEST ' . $version,
        '# สร้างเมื่อ ' . date('Y-m-d H:i:s') . ' | git ' . $commit . ($dirty ? ' + งานที่ยังไม่ commit' : ''),
        '# เทียบกับ ' . $base_label . ' (เวอร์ชัน ' . $base_version . ')' . ($full ? ' | โหมด --full' : ''),
        '# สถานะ | path | md5',
    );
    foreach ($rows as $rel => $r) { $cnt[$r[0]]++; $m[] = $r[0] . ' | ' . $rel . ' | ' . $r[1]; }
    file_put_contents($out . '/MANIFEST.txt', implode("\n", $m) . "\n");

    $d = array('# ไฟล์ที่มีบน server แต่ระบบไม่ใช้แล้ว — ลบเองบน server (ไม่บังคับ ยกเว้นที่ระบุว่า "ควรลบ")', '');
    foreach ($gone as $rel) {
        $why = preg_match('#^database/|\.(sql|mdb|accdb)$#i', $rel) ? '  ← ควรลบ: ข้อมูลฐาน/ลูกค้า เปิดดาวน์โหลดจากเว็บได้'
            : (preg_match('/\.md$|^\.cursor\/|^\.gitignore$/', $rel) ? '  ← เอกสาร/ไฟล์เครื่องมือ ลบได้' : '');
        $d[] = $rel . $why;
    }
    if (!$gone) { $d[] = '(ไม่มี)'; }
    file_put_contents($out . '/DELETE_ON_SERVER.txt', implode("\n", $d) . "\n");

    $notes = rp_notes($releases_md, $version);
    file_put_contents($out . '/RELEASE_NOTES.txt', ($notes !== '' ? $notes : "(ยังไม่มีหัวข้อ \"## $version\" ใน docs/RELEASES.md — เขียนก่อนส่งให้ผู้ใช้)") . "\n");

    $first = is_string($bdir) && $bdir !== '';
    $total = count($rows);
    $firstNote = $first ? <<<TXT

【ครั้งแรก】 ทำตาม docs/DEPLOY_PRODUCTION.md หัวข้อ "อัปโหลดครั้งแรก" ให้ครบก่อน
  (สำรองฐาน + ลบโฟลเดอร์ database/ + import ค่าตั้ง checklist_settings_*.sql + ตั้ง env.local.php เพิ่ม)

TXT
        : '';
    file_put_contents($out . '/DEPLOY.txt', <<<TXT
================================================================================
ชุดอัปโหลด production — $version
ปลายทาง: bit-online.net/maintenance (ระบบจริง)
ไฟล์ในชุด $total ไฟล์ (ใหม่ {$cnt['ใหม่']} / แก้ไข {$cnt['แก้ไข']})
เทียบกับ $base_label
================================================================================
$firstNote
1) สำรองก่อนอัปโหลด
  [ ] phpMyAdmin → biton_maintenance → Export (SQL) เก็บไว้ในเครื่อง
  [ ] File Manager → โหลดโฟลเดอร์ maintenance ทั้งโฟลเดอร์ (zip) เก็บไว้ = จุดย้อนกลับ

2) อัปโหลด
  [ ] copy ทุกอย่างใน www/ ทับรากโฟลเดอร์ maintenance (รวม .htaccess ที่ซ่อนอยู่)
  [ ] ไม่มีไฟล์รหัสผ่านในชุด — config/database.php, customer_mysql.php, inventory_mysql.php
      และ config/env.local.php บน server ไม่ถูกทับ

3) ลบไฟล์เก่า (ถ้ามี) ตาม DELETE_ON_SERVER.txt

4) ตรวจหลังอัปโหลด
  [ ] เปิด /maintenance/ ล็อกอินได้ ปุ่มโปรไฟล์ (มุมขวาบน) แสดงเวอร์ชัน $version
  [ ] หน้ารายการงาน / เปิดใบซ่อม / รอรับเครื่อง / รอประเมิน / รอส่งคืน เปิดได้ ไม่มี error
  [ ] /maintenance/database/ และ /maintenance/AGENTS.md ต้องขึ้น 403 Forbidden
  [ ] ไฟล์ตรง MANIFEST.txt (ขนาด/วันที่แก้ไข บน File Manager)

5) แจ้ง AI ว่า "อัปโหลด $version แล้ว" → AI รัน
     php tools/release_prod.php mark $version          (ไม่ได้ลบไฟล์เก่า)
     php tools/release_prod.php mark $version --deleted (ลบตาม DELETE_ON_SERVER.txt แล้ว)

ย้อนกลับ (มีปัญหาหลังอัปโหลด)
  - เอา zip จากข้อ 1 วางทับ → ระบบกลับเป็นเวอร์ชัน $base_version
  - ตารางใหม่ที่ระบบสร้างเอง (cl_*) ปล่อยไว้ได้ ไม่กระทบโค้ดเก่า
  - ไม่ต้อง mark — แล้วแจ้ง AI ว่าย้อนกลับแล้ว
TXT
    );

    echo "สร้างแล้ว: deploy/prod/$version\n";
    echo "ไฟล์ในชุด $total (ใหม่ {$cnt['ใหม่']} / แก้ไข {$cnt['แก้ไข']}" . ($full ? " / เหมือนเดิม {$cnt['เหมือนเดิม']}" : '') . ")\n";
    echo 'ไฟล์บน server ที่ไม่ใช้แล้ว: ' . count($gone) . " (ดู DELETE_ON_SERVER.txt)\n";
    if ($dirty) { echo "เตือน: มีงานที่ยังไม่ commit — ควร commit ก่อนอัปโหลด เพื่อย้อนดูได้ว่าเวอร์ชันนี้คือโค้ดไหน\n"; }
    if ($notes === '') { echo "เตือน: ยังไม่มี \"## $version\" ใน docs/RELEASES.md\n"; }
    exit(0);
}

// ─ mark ─────────────────────────────────────────────────────────────────────
if ($cmd === 'mark') {
    $out = $root . '/deploy/prod/' . $version;
    if ($version === '' || !is_file($out . '/MANIFEST.txt')) { rp_fail("ไม่พบ deploy/prod/$version/MANIFEST.txt"); }
    $hist = is_file($history_file) ? file_get_contents($history_file) : '';
    if (strpos($hist, '| ' . $version . ' |') !== false) { rp_fail("$version บันทึกไปแล้ว"); }

    $st = rp_load_state($state_file);
    $files = $st['files'];
    $first = $st['version'] === '';
    $manifest = file($out . '/MANIFEST.txt', FILE_IGNORE_NEW_LINES);
    $base_line = '';
    $n = 0;
    foreach ($manifest as $line) {
        if (strpos($line, '# เทียบกับ ') === 0) { $base_line = $line; }
        if ($line === '' || $line[0] === '#') { continue; }
        $p = array_map('trim', explode('|', $line));
        if (count($p) === 3) { $files[$p[1]] = $p[2]; $n++; }
    }
    // ครั้งแรก (เทียบกับสำเนา server): ไฟล์ที่ "เหมือนกัน" ไม่อยู่ในชุด แต่มีบน server — นับรวมในสถานะด้วย
    if ($first) {
        foreach (mn_deploy_collect($root) as $rel => $abs) {
            if (!isset($files[$rel])) { $files[$rel] = mn_deploy_hash($abs); }
        }
    }
    $deleted = rp_opt($argv, 'deleted') === true;
    if ($deleted) {
        foreach (file($out . '/DELETE_ON_SERVER.txt', FILE_IGNORE_NEW_LINES) as $line) {
            $rel = trim(preg_replace('/\s+←.*$/u', '', $line));
            if ($rel !== '' && $rel[0] !== '#') { unset($files[$rel]); }
        }
    }
    rp_save_state($state_file, $version, $files);

    if (!is_file($history_file)) {
        file_put_contents($history_file, "# ประวัติอัปโหลด production (เขียนโดย tools/release_prod.php mark)\n# วันที่บันทึก | เวอร์ชัน | ไฟล์ | git | หมายเหตุ\n");
    }
    $commit = rp_git($root, 'rev-parse --short HEAD');
    file_put_contents($history_file, date('Y-m-d H:i') . ' | ' . $version . ' | ' . $n . ' ไฟล์ | ' . $commit . ' | '
        . ($deleted ? 'ลบไฟล์เก่าแล้ว' : 'ยังไม่ลบไฟล์เก่า') . "\n", FILE_APPEND);

    echo "บันทึกแล้ว: server = $version ($n ไฟล์ในชุด)\n";
    echo "อัปเดต docs/deploy/server_state.txt + docs/deploy/history.txt — ควร commit 2 ไฟล์นี้\n";
    exit(0);
}

rp_fail("ใช้: php tools/release_prod.php status | build <ปปปป-ดด-วว-pN> [--baseline-dir=..] [--full] | mark <เวอร์ชัน> [--deleted]");
