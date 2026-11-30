<?php
/**
 * กติกากลาง "ไฟล์ไหนขึ้น server ได้" — ใช้ร่วมกันทั้งชุด production และชุดทดลอง test-tom
 * แก้ที่ไฟล์นี้ที่เดียว ทุกสคริปต์ build จะได้กติกาเดียวกัน
 *
 * ไม่ใส่ในชุดเด็ดขาด: ซอร์สคอนโทรล, เอกสาร, เครื่องมือ, ฐานข้อมูลดิบ (มีข้อมูลลูกค้า),
 * แพ็กเก่า, ไฟล์รหัสผ่าน/กุญแจ, ข้อมูลใน storage
 */

/** โฟลเดอร์ที่ไม่ขึ้น server */
function mn_deploy_skip_dirs()
{
    return array('.git', '.cursor', '.claude', '.vscode', 'deploy', 'DB-project', 'database', 'docs', 'tools', 'config/server', 'node_modules', 'old_system');
}

/** นามสกุลที่ไม่ขึ้น server */
function mn_deploy_skip_ext()
{
    return array('md', 'sql', 'mdb', 'accdb', 'xlsx', 'xls', 'csv', 'bak', 'log', 'zip', 'ps1', 'pem', 'key', 'env');
}

/** ไฟล์เดี่ยวที่ไม่ขึ้น server */
function mn_deploy_skip_files()
{
    return array('.gitignore', '.gitattributes', 'AGENTS.md', 'CLAUDE.md', 'VERSION.txt');
}

/**
 * config ที่ "อยู่บน server แล้ว ห้ามทับ" (มีรหัสผ่านจริงของ server)
 * ชุดทดลองสร้างไฟล์เหล่านี้จากแม่แบบ *.example.php แทน
 */
function mn_deploy_server_owned_config()
{
    return array('config/database.php', 'config/customer_mysql.php', 'config/inventory_mysql.php');
}

/** path ที่ดูเป็นความลับ — เจอในชุดเมื่อไหร่ให้ยกเลิก build */
function mn_deploy_is_secret($rel)
{
    return (bool) preg_match('#(credentials|token)[^/]*\.json$|\.local\.php$|(^|/)\.env$|\.(pem|key)$|^config/server/#i', $rel);
}

/**
 * รายการไฟล์ทั้งหมดที่ขึ้น server ได้ (ยังไม่รวม config ที่ server เป็นเจ้าของ)
 *
 * @param string $root รากโปรเจกต์
 * @return array<string, string> rel => absolute path (เรียงตามชื่อ)
 */
function mn_deploy_collect($root)
{
    $skip_dirs = mn_deploy_skip_dirs();
    $skip_ext = mn_deploy_skip_ext();
    $skip_files = mn_deploy_skip_files();
    $server_owned = mn_deploy_server_owned_config();
    $out = array();
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile()) { continue; }
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($root) + 1));
        $skip = false;
        foreach ($skip_dirs as $d) {
            if ($rel === $d || strpos($rel, $d . '/') === 0) { $skip = true; break; }
        }
        if ($skip || in_array($rel, $skip_files, true)) { continue; }
        if (in_array(strtolower(pathinfo($rel, PATHINFO_EXTENSION)), $skip_ext, true)) { continue; }
        // storage: ใส่แค่ .htaccess (log / รูป / สำรอง เป็นข้อมูลของเครื่องนั้น)
        if (strpos($rel, 'storage/') === 0 && $rel !== 'storage/.htaccess') { continue; }
        if (strpos($rel, 'config/') === 0) {
            if (in_array($rel, $server_owned, true)) { continue; }
            if (preg_match('/\.local\.php$/', $rel) || preg_match('/\.json$/i', $rel)) { continue; }
        }
        $out[$rel] = $f->getPathname();
    }
    ksort($out);
    return $out;
}

/** md5 แบบไม่สน CRLF/LF (ไฟล์ข้อความ) — กันนับว่า "เปลี่ยน" เพราะ git แปลงบรรทัด */
function mn_deploy_hash($abs)
{
    $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
    $text = array('php', 'js', 'css', 'html', 'htm', 'txt', 'htaccess', 'svg', 'json', 'xml', '');
    $data = file_get_contents($abs);
    if (in_array($ext, $text, true) || basename($abs) === '.htaccess') {
        $data = str_replace("\r\n", "\n", $data);
    }
    return md5($data);
}
