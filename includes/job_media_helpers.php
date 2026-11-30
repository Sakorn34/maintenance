<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * รูป/วิดีโออาการที่แนบตอนเปิดใบซ่อม (ไม่บังคับ) — ตาราง cl_job_media
 *  - แนบทันทีที่เลือก (ยังไม่มีใบงาน) เก็บแบบ "รอผูก" ด้วย token ของฟอร์ม + ลำดับเครื่อง (cm_trp_id = 0)
 *  - กดบันทึกใบซ่อม → insert_job เรียก mn_jm_claim() ผูกกับเครื่องที่สร้าง
 *      รูป: เพิ่มเข้า cl_photo (ระบบรูปเดิม เห็นที่หน้าประเมิน ส่งขึ้น Google Drive ตามปกติ) cm_photo_id ชี้ไปแถวนั้น
 *      วิดีโอ: เก็บบน server ใน mn_photo_dir() (ปิดการเข้าถึงตรง) เปิดดูผ่าน add_job_attach?v=<id>
 *  - แนบค้างไม่ได้บันทึกเกิน 2 วัน ลบทิ้งเอง (mn_jm_cleanup)
 * ขนาด/จำนวน: รูปย่อจากเบราว์เซอร์ (เกณฑ์เดียวกับ cl_photo) วิดีโอไม่เกิน video_max_mb ต่อไฟล์ (config/photo_storage.local.php)
 */

require_once __DIR__ . '/checklist_photo_helpers.php';

if (!function_exists('mn_jm_limits')) {
    /** → array(images ต่อเครื่อง, videos ต่อเครื่อง, MB ต่อวิดีโอ, MB รวมวิดีโอทั้งระบบ) */
    function mn_jm_limits()
    {
        $cfg = array('video_max_mb' => 100, 'video_total_mb' => 3000);
        $file = dirname(__DIR__) . '/config/photo_storage.local.php';
        if (is_file($file)) {
            $loaded = require $file;
            if (is_array($loaded)) {
                foreach (array('video_max_mb', 'video_total_mb') as $k) { if (!empty($loaded[$k])) { $cfg[$k] = max(5, (int) $loaded[$k]); } }
            }
        }
        // วิดีโอส่งเป็นท่อน (ไม่ติดเพดาน upload_max_filesize/post_max_size ของ php.ini) ท่อนละไม่เกิน 4 MB หรือเล็กกว่าเพดาน
        $up = min(mn_jm_ini_bytes(ini_get('upload_max_filesize')), mn_jm_ini_bytes(ini_get('post_max_size')));
        $chunk = 4 * 1024 * 1024;
        if ($up > 0) { $chunk = max(256 * 1024, min($chunk, $up - 256 * 1024)); }
        return array('images' => 10, 'videos' => 3, 'video_mb' => $cfg['video_max_mb'], 'video_total_mb' => $cfg['video_total_mb'], 'chunk' => $chunk);
    }
}

if (!function_exists('mn_jm_ini_bytes')) {
    function mn_jm_ini_bytes($v)
    {
        $v = trim((string) $v);
        if ($v === '') { return 0; }
        $n = (float) $v;
        switch (strtolower(substr($v, -1))) {
            case 'g': $n *= 1024;
            // no break
            case 'm': $n *= 1024;
            // no break
            case 'k': $n *= 1024;
        }
        return (int) $n;
    }
}

if (!function_exists('mn_jm_ensure_table')) {
    function mn_jm_ensure_table($connect)
    {
        static $done = false;
        if ($done) { return; }
        $done = true;
        mn_photo_ensure_table($connect);
        mysqli_query($connect, 'CREATE TABLE IF NOT EXISTS `cl_job_media` ('
            . '`cm_id` INT NOT NULL AUTO_INCREMENT,'
            . '`cm_token` VARCHAR(40) NOT NULL DEFAULT \'\','
            . '`cm_row` TINYINT NOT NULL DEFAULT 1,'
            . '`cm_trp_id` INT NOT NULL DEFAULT 0,'
            . '`cm_kind` VARCHAR(10) NOT NULL DEFAULT \'image\','
            . '`cm_photo_id` INT NOT NULL DEFAULT 0,'
            . '`cm_file` VARCHAR(64) NOT NULL DEFAULT \'\','
            . '`cm_thumb` VARCHAR(64) NOT NULL DEFAULT \'\','
            . '`cm_name` VARCHAR(200) NOT NULL DEFAULT \'\','
            . '`cm_mime` VARCHAR(50) NOT NULL DEFAULT \'\','
            . '`cm_w` SMALLINT NOT NULL DEFAULT 0,'
            . '`cm_h` SMALLINT NOT NULL DEFAULT 0,'
            . '`cm_size` INT NOT NULL DEFAULT 0,'
            . '`cm_thumb_size` INT NOT NULL DEFAULT 0,'
            . '`cm_by` VARCHAR(100) NOT NULL DEFAULT \'\','
            . '`cm_at` DATETIME NULL DEFAULT NULL,'
            . 'PRIMARY KEY (`cm_id`),'
            . 'INDEX `idx_cm_token` (`cm_token`),'
            . 'INDEX `idx_cm_trp` (`cm_trp_id`)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }
}

if (!function_exists('mn_jm_token_ok')) {
    function mn_jm_token_ok($t)
    {
        return is_string($t) && preg_match('/^[a-f0-9]{32}$/', $t) === 1;
    }
}

if (!function_exists('mn_jm_row')) {
    function mn_jm_row($connect, $id)
    {
        mn_jm_ensure_table($connect);
        $stmt = mysqli_prepare($connect, 'SELECT * FROM cl_job_media WHERE cm_id = ?');
        if (!$stmt) { return null; }
        $i = (int) $id;
        mysqli_stmt_bind_param($stmt, 'i', $i);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $r = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        return $r ?: null;
    }
}

if (!function_exists('mn_jm_out')) {
    /** แถว → ข้อมูลสำหรับหน้าเว็บ */
    function mn_jm_out(array $r)
    {
        $id = (int) $r['cm_id'];
        $img = $r['cm_kind'] === 'image';
        $pid = (int) $r['cm_photo_id'];
        return array('id' => $id, 'row' => (int) $r['cm_row'], 'kind' => $r['cm_kind'], 'name' => (string) $r['cm_name'], 'size' => (int) $r['cm_size'],
            'thumb' => $img ? ($pid > 0 ? 'checklist_photo?id=' . $pid . '&s=t' : 'add_job_attach?v=' . $id . '&s=t') : '',
            'url' => $img ? ($pid > 0 ? 'checklist_photo?id=' . $pid . '&s=f' : 'add_job_attach?v=' . $id) : 'add_job_attach?v=' . $id,
            'photo_id' => $pid);
    }
}

if (!function_exists('mn_jm_list_token')) {
    function mn_jm_list_token($connect, $token)
    {
        mn_jm_ensure_table($connect);
        if (!mn_jm_token_ok($token)) { return array(); }
        $stmt = mysqli_prepare($connect, 'SELECT * FROM cl_job_media WHERE cm_token = ? AND cm_trp_id = 0 ORDER BY cm_row, cm_id');
        if (!$stmt) { return array(); }
        mysqli_stmt_bind_param($stmt, 's', $token);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $out = array();
        while ($res && ($r = mysqli_fetch_assoc($res))) { $out[] = mn_jm_out($r); }
        mysqli_stmt_close($stmt);
        return $out;
    }
}

if (!function_exists('mn_jm_by_trps')) {
    /** ไฟล์ที่แนบตอนเปิดใบของแต่ละเครื่อง → array(trp_id => list) */
    function mn_jm_by_trps($connect, array $trp_ids)
    {
        $ids = array();
        foreach ($trp_ids as $t) { if ((int) $t > 0) { $ids[] = (int) $t; } }
        if (!$ids) { return array(); }
        mn_jm_ensure_table($connect);
        $res = mysqli_query($connect, 'SELECT * FROM cl_job_media WHERE cm_trp_id IN (' . implode(',', $ids) . ') ORDER BY cm_trp_id, cm_id');
        $out = array();
        while ($res && ($r = mysqli_fetch_assoc($res))) { $out[(int) $r['cm_trp_id']][] = mn_jm_out($r); }
        return $out;
    }
}

if (!function_exists('mn_jm_count')) {
    function mn_jm_count($connect, $token, $row, $kind)
    {
        $stmt = mysqli_prepare($connect, 'SELECT COUNT(*) FROM cl_job_media WHERE cm_token = ? AND cm_row = ? AND cm_kind = ? AND cm_trp_id = 0');
        if (!$stmt) { return 0; }
        mysqli_stmt_bind_param($stmt, 'sis', $token, $row, $kind);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $n = $res ? (int) mysqli_fetch_row($res)[0] : 0;
        mysqli_stmt_close($stmt);
        return $n;
    }
}

if (!function_exists('mn_jm_insert')) {
    function mn_jm_insert($connect, array $f)
    {
        $stmt = mysqli_prepare($connect, 'INSERT INTO cl_job_media (cm_token, cm_row, cm_kind, cm_file, cm_thumb, cm_name, cm_mime, cm_w, cm_h, cm_size, cm_thumb_size, cm_by, cm_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())');
        if (!$stmt) { return 0; }
        mysqli_stmt_bind_param($stmt, 'sisssssiiiis', $f['token'], $f['row'], $f['kind'], $f['file'], $f['thumb'], $f['name'], $f['mime'], $f['w'], $f['h'], $f['size'], $f['thumb_size'], $f['by']);
        $ok = mysqli_stmt_execute($stmt);
        $id = $ok ? (int) mysqli_insert_id($connect) : 0;
        mysqli_stmt_close($stmt);
        return $id;
    }
}

if (!function_exists('mn_jm_add_image')) {
    /** รูปที่ย่อแล้วจากเบราว์เซอร์ (photo + thumb) → array(ok, error, item) */
    function mn_jm_add_image($connect, $token, $row, array $photo, array $thumb, $name, $by)
    {
        mn_jm_ensure_table($connect);
        $lim = mn_jm_limits();
        if (mn_jm_count($connect, $token, $row, 'image') >= $lim['images']) { return array(false, 'แนบรูปได้ไม่เกิน ' . $lim['images'] . ' รูปต่อเครื่อง', null); }
        $tmp = isset($photo['tmp_name']) ? (string) $photo['tmp_name'] : '';
        $tmp_t = isset($thumb['tmp_name']) ? (string) $thumb['tmp_name'] : '';
        if ($tmp === '' || !is_uploaded_file($tmp) || $tmp_t === '' || !is_uploaded_file($tmp_t)) { return array(false, 'ไม่ได้รับไฟล์รูป', null); }
        $img = mn_photo_check_image($tmp, 3 * 1024 * 1024, 2600);
        $img_t = mn_photo_check_image($tmp_t, 300 * 1024, 800);
        if (!$img || !$img_t) { return array(false, 'ไฟล์ไม่ใช่รูป หรือใหญ่เกินกำหนด', null); }
        $cfg = mn_photo_config();
        $used = mysqli_query($connect, 'SELECT COALESCE(SUM(cp_size + cp_thumb_size), 0) FROM cl_photo');
        $used_bytes = $used ? (int) mysqli_fetch_row($used)[0] : 0;
        if ($used_bytes + $img[3] + $img_t[3] > $cfg['max_mb'] * 1024 * 1024) { return array(false, 'พื้นที่เก็บรูปเต็ม แจ้งผู้ดูแลระบบ', null); }
        $dir = mn_photo_dir();
        if (!is_dir($dir) || !is_writable($dir)) { return array(false, 'โฟลเดอร์เก็บรูปเขียนไม่ได้', null); }
        $file = bin2hex(random_bytes(16)) . '.img';
        $file_t = bin2hex(random_bytes(16)) . '.img';
        if (!move_uploaded_file($tmp, $dir . '/' . $file) || !move_uploaded_file($tmp_t, $dir . '/' . $file_t)) {
            @unlink($dir . '/' . $file);
            @unlink($dir . '/' . $file_t);
            return array(false, 'บันทึกรูปไม่สำเร็จ', null);
        }
        $id = mn_jm_insert($connect, array('token' => $token, 'row' => $row, 'kind' => 'image', 'file' => $file, 'thumb' => $file_t,
            'name' => mb_substr((string) $name, 0, 200, 'UTF-8'), 'mime' => $img[0], 'w' => $img[1], 'h' => $img[2], 'size' => $img[3], 'thumb_size' => $img_t[3],
            'by' => mb_substr((string) $by, 0, 100, 'UTF-8')));
        if ($id < 1) { @unlink($dir . '/' . $file); @unlink($dir . '/' . $file_t); return array(false, 'บันทึกข้อมูลรูปไม่สำเร็จ', null); }
        return array(true, '', mn_jm_out(mn_jm_row($connect, $id)));
    }
}

if (!function_exists('mn_jm_video_mime')) {
    /** ตรวจว่าเป็นวิดีโอจริงจากเนื้อไฟล์ (ไม่เชื่อนามสกุล) → mime หรือ '' */
    function mn_jm_video_mime($path)
    {
        $h = @fopen($path, 'rb');
        if (!$h) { return ''; }
        $head = (string) fread($h, 64);
        fclose($h);
        if (strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp') {
            $brand = substr($head, 8, 4);
            if ($brand === 'qt  ') { return 'video/quicktime'; }
            if (strncmp($brand, '3g', 2) === 0) { return 'video/3gpp'; }
            return 'video/mp4';
        }
        if (strncmp($head, "\x1A\x45\xDF\xA3", 4) === 0) { return 'video/webm'; }
        if (strncmp($head, 'RIFF', 4) === 0 && substr($head, 8, 4) === 'AVI ') { return 'video/x-msvideo'; }
        return '';
    }
}

if (!function_exists('mn_jm_add_video')) {
    function mn_jm_add_video($connect, $token, $row, array $video, $by)
    {
        mn_jm_ensure_table($connect);
        $lim = mn_jm_limits();
        if (mn_jm_count($connect, $token, $row, 'video') >= $lim['videos']) { return array(false, 'แนบวิดีโอได้ไม่เกิน ' . $lim['videos'] . ' ไฟล์ต่อเครื่อง', null); }
        $err = isset($video['error']) ? (int) $video['error'] : UPLOAD_ERR_NO_FILE;
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) { return array(false, 'วิดีโอใหญ่เกิน ' . $lim['video_mb'] . ' MB', null); }
        $tmp = isset($video['tmp_name']) ? (string) $video['tmp_name'] : '';
        if ($err !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) { return array(false, 'ไม่ได้รับไฟล์วิดีโอ', null); }
        $size = (int) filesize($tmp);
        if ($size <= 0 || $size > $lim['video_mb'] * 1024 * 1024) { return array(false, 'วิดีโอใหญ่เกิน ' . $lim['video_mb'] . ' MB', null); }
        $mime = mn_jm_video_mime($tmp);
        if ($mime === '') { return array(false, 'ไฟล์นี้ไม่ใช่วิดีโอที่รองรับ (mp4, mov, webm, 3gp)', null); }
        $used = mysqli_query($connect, 'SELECT COALESCE(SUM(cm_size), 0) FROM cl_job_media WHERE cm_kind = \'video\'');
        $used_bytes = $used ? (int) mysqli_fetch_row($used)[0] : 0;
        if ($used_bytes + $size > $lim['video_total_mb'] * 1024 * 1024) { return array(false, 'พื้นที่เก็บวิดีโอเต็ม แจ้งผู้ดูแลระบบ', null); }
        $dir = mn_photo_dir();
        if (!is_dir($dir) || !is_writable($dir)) { return array(false, 'โฟลเดอร์เก็บไฟล์เขียนไม่ได้', null); }
        $file = bin2hex(random_bytes(16)) . '.vid';
        if (!move_uploaded_file($tmp, $dir . '/' . $file)) { return array(false, 'บันทึกวิดีโอไม่สำเร็จ', null); }
        $id = mn_jm_insert($connect, array('token' => $token, 'row' => $row, 'kind' => 'video', 'file' => $file, 'thumb' => '',
            'name' => mb_substr((string) (isset($video['name']) ? $video['name'] : ''), 0, 200, 'UTF-8'), 'mime' => $mime, 'w' => 0, 'h' => 0,
            'size' => $size, 'thumb_size' => 0, 'by' => mb_substr((string) $by, 0, 100, 'UTF-8')));
        if ($id < 1) { @unlink($dir . '/' . $file); return array(false, 'บันทึกข้อมูลวิดีโอไม่สำเร็จ', null); }
        return array(true, '', mn_jm_out(mn_jm_row($connect, $id)));
    }
}

if (!function_exists('mn_jm_video_chunk')) {
    /**
     * วิดีโอแบบส่งเป็นท่อน: ท่อนแรกตรวจสิทธิ์/โควตาจากขนาดที่แจ้ง ต่อท้ายไฟล์ <uid>.part ท่อนสุดท้ายตรวจขนาดจริง+ชนิดไฟล์ แล้วบันทึก
     * → array(ok, error, item|null) item มีค่าเมื่อครบทุกท่อน
     */
    function mn_jm_video_chunk($connect, $token, $row, $uid, $idx, $total, $size, $name, array $chunk, $by)
    {
        mn_jm_ensure_table($connect);
        $lim = mn_jm_limits();
        if (!preg_match('/^[a-f0-9]{24}$/', (string) $uid) || $idx < 0 || $total < 1 || $idx >= $total || $total > 2000) { return array(false, 'ข้อมูลการส่งไม่ถูกต้อง', null); }
        if ($size <= 0 || $size > $lim['video_mb'] * 1024 * 1024) { return array(false, 'วิดีโอใหญ่เกิน ' . $lim['video_mb'] . ' MB', null); }
        $tmp = isset($chunk['tmp_name']) ? (string) $chunk['tmp_name'] : '';
        if (!isset($chunk['error']) || (int) $chunk['error'] !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) { return array(false, 'ส่งไฟล์ไม่สำเร็จ ลองใหม่', null); }
        $dir = mn_photo_dir();
        if (!is_dir($dir) || !is_writable($dir)) { return array(false, 'โฟลเดอร์เก็บไฟล์เขียนไม่ได้', null); }
        $part = $dir . '/' . $uid . '.part';
        if ($idx === 0) {
            if (mn_jm_count($connect, $token, $row, 'video') >= $lim['videos']) { return array(false, 'แนบวิดีโอได้ไม่เกิน ' . $lim['videos'] . ' ไฟล์ต่อเครื่อง', null); }
            $used = mysqli_query($connect, 'SELECT COALESCE(SUM(cm_size), 0) FROM cl_job_media WHERE cm_kind = \'video\'');
            $used_bytes = $used ? (int) mysqli_fetch_row($used)[0] : 0;
            if ($used_bytes + $size > $lim['video_total_mb'] * 1024 * 1024) { return array(false, 'พื้นที่เก็บวิดีโอเต็ม แจ้งผู้ดูแลระบบ', null); }
            @unlink($part);
        } elseif (!is_file($part)) {
            return array(false, 'การส่งขาดตอน ลองแนบใหม่', null);
        }
        $in = @fopen($tmp, 'rb');
        $out = @fopen($part, 'ab');
        if (!$in || !$out) { return array(false, 'บันทึกวิดีโอไม่สำเร็จ', null); }
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
        clearstatcache(true, $part);
        if (filesize($part) > $size) { @unlink($part); return array(false, 'ขนาดไฟล์ไม่ตรง ลองแนบใหม่', null); }
        if ($idx < $total - 1) { return array(true, '', null); }

        // ท่อนสุดท้าย
        if (filesize($part) !== $size) { @unlink($part); return array(false, 'ไฟล์ไม่ครบ ลองแนบใหม่', null); }
        $mime = mn_jm_video_mime($part);
        if ($mime === '') { @unlink($part); return array(false, 'ไฟล์นี้ไม่ใช่วิดีโอที่รองรับ (mp4, mov, webm, 3gp)', null); }
        $file = bin2hex(random_bytes(16)) . '.vid';
        if (!@rename($part, $dir . '/' . $file)) { @unlink($part); return array(false, 'บันทึกวิดีโอไม่สำเร็จ', null); }
        $id = mn_jm_insert($connect, array('token' => $token, 'row' => $row, 'kind' => 'video', 'file' => $file, 'thumb' => '',
            'name' => mb_substr((string) $name, 0, 200, 'UTF-8'), 'mime' => $mime, 'w' => 0, 'h' => 0, 'size' => (int) $size, 'thumb_size' => 0,
            'by' => mb_substr((string) $by, 0, 100, 'UTF-8')));
        if ($id < 1) { @unlink($dir . '/' . $file); return array(false, 'บันทึกข้อมูลวิดีโอไม่สำเร็จ', null); }
        return array(true, '', mn_jm_out(mn_jm_row($connect, $id)));
    }
}

if (!function_exists('mn_jm_delete_files')) {
    function mn_jm_delete_files(array $r)
    {
        $dir = mn_photo_dir();
        foreach (array('cm_file', 'cm_thumb') as $k) {
            $f = (string) $r[$k];
            if (preg_match('/^[a-f0-9]{32}\.(img|vid)$/', $f)) { @unlink($dir . '/' . $f); }
        }
    }
}

if (!function_exists('mn_jm_remove')) {
    /** ลบไฟล์ที่ยังไม่ได้ผูกใบงาน (ต้องมี token ของฟอร์มเดียวกัน) */
    function mn_jm_remove($connect, $id, $token)
    {
        $r = mn_jm_row($connect, $id);
        if (!$r || (int) $r['cm_trp_id'] !== 0 || !hash_equals((string) $r['cm_token'], (string) $token)) { return false; }
        mn_jm_delete_files($r);
        $stmt = mysqli_prepare($connect, 'DELETE FROM cl_job_media WHERE cm_id = ? AND cm_trp_id = 0');
        $i = (int) $id;
        mysqli_stmt_bind_param($stmt, 'i', $i);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    }
}

if (!function_exists('mn_jm_cleanup')) {
    /** ไฟล์แนบที่ไม่ได้บันทึกใบงานเกิน 2 วัน → ลบ */
    function mn_jm_cleanup($connect)
    {
        mn_jm_ensure_table($connect);
        // ท่อนวิดีโอที่ส่งค้างไว้เกิน 1 วัน
        foreach ((array) glob(mn_photo_dir() . '/*.part') as $p) { if (is_file($p) && filemtime($p) < time() - 86400) { @unlink($p); } }
        $res = mysqli_query($connect, 'SELECT * FROM cl_job_media WHERE cm_trp_id = 0 AND cm_at < (NOW() - INTERVAL 2 DAY) LIMIT 50');
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            mn_jm_delete_files($r);
            mysqli_query($connect, 'DELETE FROM cl_job_media WHERE cm_id = ' . (int) $r['cm_id']);
        }
    }
}

if (!function_exists('mn_jm_claim')) {
    /**
     * ผูกไฟล์แนบของเครื่องลำดับ $row กับใบงาน $trp_id (เรียกจาก insert_job หลังสร้างแถวเครื่อง)
     * รูป → เพิ่มแถว cl_photo (ไฟล์เดิม ไม่ต้องย้าย) | วิดีโอ → ผูก trp_id
     * @return int จำนวนไฟล์ที่ผูก
     */
    function mn_jm_claim($connect, $token, $row, $trp_id, $by)
    {
        $trp_id = (int) $trp_id;
        $row = (int) $row;
        if ($trp_id < 1 || !mn_jm_token_ok($token)) { return 0; }
        mn_jm_ensure_table($connect);
        $stmt = mysqli_prepare($connect, 'SELECT * FROM cl_job_media WHERE cm_token = ? AND cm_row = ? AND cm_trp_id = 0 ORDER BY cm_id');
        if (!$stmt) { return 0; }
        mysqli_stmt_bind_param($stmt, 'si', $token, $row);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $rows = array();
        while ($res && ($r = mysqli_fetch_assoc($res))) { $rows[] = $r; }
        mysqli_stmt_close($stmt);
        $n = 0;
        foreach ($rows as $r) {
            $pid = 0;
            if ($r['cm_kind'] === 'image') {
                $ins = mysqli_prepare($connect, 'INSERT INTO cl_photo (cp_trp_id, cp_item_id, cp_file, cp_thumb, cp_mime, cp_w, cp_h, cp_size, cp_thumb_size, cp_by, cp_at)'
                    . ' VALUES (?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                if (!$ins) { continue; }
                $w = (int) $r['cm_w']; $h = (int) $r['cm_h']; $s = (int) $r['cm_size']; $st = (int) $r['cm_thumb_size'];
                $who = (string) $by !== '' ? (string) $by : (string) $r['cm_by'];
                $at = (string) $r['cm_at'];
                mysqli_stmt_bind_param($ins, 'isssiiiiss', $trp_id, $r['cm_file'], $r['cm_thumb'], $r['cm_mime'], $w, $h, $s, $st, $who, $at);
                if (!mysqli_stmt_execute($ins)) { mysqli_stmt_close($ins); continue; }
                $pid = (int) mysqli_insert_id($connect);
                mysqli_stmt_close($ins);
            }
            $up = mysqli_prepare($connect, 'UPDATE cl_job_media SET cm_trp_id = ?, cm_photo_id = ? WHERE cm_id = ? AND cm_trp_id = 0');
            $cid = (int) $r['cm_id'];
            mysqli_stmt_bind_param($up, 'iii', $trp_id, $pid, $cid);
            if (mysqli_stmt_execute($up)) { $n++; }
            mysqli_stmt_close($up);
        }
        return $n;
    }
}

if (!function_exists('mn_jm_stream')) {
    /** ส่งไฟล์ (รูปที่ยังไม่ผูก / วิดีโอ) รองรับ Range ให้เลื่อนดูวิดีโอได้ */
    function mn_jm_stream(array $r, $thumb)
    {
        $f = $thumb && $r['cm_thumb'] !== '' ? (string) $r['cm_thumb'] : (string) $r['cm_file'];
        $path = mn_photo_dir() . '/' . $f;
        if (!preg_match('/^[a-f0-9]{32}\.(img|vid)$/', $f) || !is_file($path)) { http_response_code(404); exit; }
        $size = filesize($path);
        $mime = $r['cm_kind'] === 'image' ? 'image/jpeg' : (string) $r['cm_mime'];
        $start = 0;
        $end = $size - 1;
        header('Content-Type: ' . $mime);
        header('Accept-Ranges: bytes');
        header('Cache-Control: private, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        if ($r['cm_kind'] === 'video') {
            $name = (string) $r['cm_name'] !== '' ? (string) $r['cm_name'] : 'video';
            header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($name));
        }
        if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', (string) $_SERVER['HTTP_RANGE'], $m)) {
            if ($m[1] !== '') { $start = (int) $m[1]; }
            if ($m[2] !== '') { $end = min((int) $m[2], $size - 1); }
            if ($m[1] === '' && $m[2] !== '') { $start = max(0, $size - (int) $m[2]); $end = $size - 1; }
            if ($start > $end || $start >= $size) { http_response_code(416); header('Content-Range: bytes */' . $size); exit; }
            http_response_code(206);
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        }
        header('Content-Length: ' . ($end - $start + 1));
        $h = fopen($path, 'rb');
        fseek($h, $start);
        $left = $end - $start + 1;
        while ($left > 0 && !feof($h)) {
            $chunk = fread($h, (int) min(1048576, $left));
            echo $chunk;
            $left -= strlen($chunk);
            flush();
        }
        fclose($h);
        exit;
    }
}

// ─ ลิงก์มือถือ (QR) สำหรับแนบรูป/วิดีโอตอนเปิดใบซ่อม — แบบเดียวกับ photo_upload ของหน้าประเมิน ──────────
// cl_job_media_link: cml_token (ใน URL ไม่ต้องล็อกอิน) → cml_attach (attach_token ของฟอร์ม) หมดอายุตาม qr_hours
// cml_rows = รายการเครื่องในฟอร์ม [{row, label}] ให้มือถือเลือกว่าแนบให้เครื่องไหน

if (!function_exists('mn_jml_ensure_table')) {
    function mn_jml_ensure_table($connect)
    {
        static $done = false;
        if ($done) { return; }
        $done = true;
        mysqli_query($connect, 'CREATE TABLE IF NOT EXISTS `cl_job_media_link` ('
            . '`cml_token` CHAR(32) NOT NULL,'
            . '`cml_attach` CHAR(32) NOT NULL,'
            . '`cml_rows` TEXT NULL,'
            . '`cml_by` VARCHAR(100) NOT NULL DEFAULT \'\','
            . '`cml_created` DATETIME NOT NULL,'
            . '`cml_expires` DATETIME NOT NULL,'
            . '`cml_revoked` TINYINT NOT NULL DEFAULT 0,'
            . 'PRIMARY KEY (`cml_token`),'
            . 'INDEX `idx_cml_attach` (`cml_attach`)'
            . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }
}

if (!function_exists('mn_jml_clean_rows')) {
    /** รายการเครื่องจากหน้าคอม → JSON [{row, label}] */
    function mn_jml_clean_rows($raw)
    {
        $list = is_string($raw) ? json_decode($raw, true) : $raw;
        $out = array();
        if (is_array($list)) {
            foreach ($list as $x) {
                if (!is_array($x) || !isset($x['row'])) { continue; }
                $r = (int) $x['row'];
                if ($r < 1 || $r > 8) { continue; }
                $out[] = array('row' => $r, 'label' => mb_substr(trim((string) (isset($x['label']) ? $x['label'] : '')), 0, 120, 'UTF-8'));
            }
        }
        return json_encode($out ? $out : array(array('row' => 1, 'label' => '')), JSON_UNESCAPED_UNICODE);
    }
}

if (!function_exists('mn_jml_active')) {
    function mn_jml_active($connect, $attach)
    {
        mn_jml_ensure_table($connect);
        $stmt = mysqli_prepare($connect, 'SELECT * FROM cl_job_media_link WHERE cml_attach = ? AND cml_revoked = 0 AND cml_expires > NOW() ORDER BY cml_expires DESC LIMIT 1');
        if (!$stmt) { return null; }
        mysqli_stmt_bind_param($stmt, 's', $attach);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $r = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        return $r ?: null;
    }
}

if (!function_exists('mn_jml_out')) {
    function mn_jml_out(array $r)
    {
        $exp = strtotime((string) $r['cml_expires']);
        return array('token' => (string) $r['cml_token'], 'expires' => $exp * 1000, 'expiresText' => date('H:i', $exp));
    }
}

if (!function_exists('mn_jml_create')) {
    /** ลิงก์ที่ยังใช้ได้ (เหลือเกิน 30 นาที) ใช้ต่อ ไม่งั้นสร้างใหม่ → array(row|null, error) */
    function mn_jml_create($connect, $attach, $rows_raw, $by, $renew = false)
    {
        mn_jml_ensure_table($connect);
        if (!mn_jm_token_ok($attach)) { return array(null, 'ฟอร์มหมดอายุ รีเฟรชหน้าแล้วลองใหม่'); }
        $rows = mn_jml_clean_rows($rows_raw);
        if ($renew) {
            mn_jml_revoke($connect, $attach);
        } else {
            $cur = mn_jml_active($connect, $attach);
            if ($cur && strtotime((string) $cur['cml_expires']) - time() > 30 * 60) {
                mn_jml_set_rows($connect, $attach, $rows);
                $cur['cml_rows'] = $rows;
                return array($cur, '');
            }
        }
        if (!function_exists('mn_sys_setting')) { require_once __DIR__ . '/system_settings_helpers.php'; }
        $token = bin2hex(random_bytes(16));
        $now = date('Y-m-d H:i:s');
        $exp = date('Y-m-d H:i:s', time() + (int) mn_sys_setting($connect, 'qr_hours') * 3600);
        $who = mb_substr(trim((string) $by), 0, 100, 'UTF-8');
        $stmt = mysqli_prepare($connect, 'INSERT INTO cl_job_media_link (cml_token, cml_attach, cml_rows, cml_by, cml_created, cml_expires) VALUES (?, ?, ?, ?, ?, ?)');
        if (!$stmt) { return array(null, 'สร้างลิงก์ไม่สำเร็จ'); }
        mysqli_stmt_bind_param($stmt, 'ssssss', $token, $attach, $rows, $who, $now, $exp);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        if (!$ok) { return array(null, 'สร้างลิงก์ไม่สำเร็จ'); }
        return array(array('cml_token' => $token, 'cml_attach' => $attach, 'cml_rows' => $rows, 'cml_by' => $who, 'cml_expires' => $exp), '');
    }
}

if (!function_exists('mn_jml_set_rows')) {
    function mn_jml_set_rows($connect, $attach, $rows_json)
    {
        mn_jml_ensure_table($connect);
        $stmt = mysqli_prepare($connect, 'UPDATE cl_job_media_link SET cml_rows = ? WHERE cml_attach = ? AND cml_revoked = 0');
        if (!$stmt) { return false; }
        mysqli_stmt_bind_param($stmt, 'ss', $rows_json, $attach);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    }
}

if (!function_exists('mn_jml_revoke')) {
    function mn_jml_revoke($connect, $attach)
    {
        mn_jml_ensure_table($connect);
        $stmt = mysqli_prepare($connect, 'UPDATE cl_job_media_link SET cml_revoked = 1 WHERE cml_attach = ? AND cml_revoked = 0');
        if (!$stmt) { return false; }
        mysqli_stmt_bind_param($stmt, 's', $attach);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $ok;
    }
}

if (!function_exists('mn_jml_get')) {
    /** token จาก URL มือถือ → array(row|null, error) */
    function mn_jml_get($connect, $token)
    {
        mn_jml_ensure_table($connect);
        if (!is_string($token) || !preg_match('/^[a-f0-9]{32}$/', $token)) { return array(null, 'ลิงก์ไม่ถูกต้อง'); }
        $stmt = mysqli_prepare($connect, 'SELECT * FROM cl_job_media_link WHERE cml_token = ?');
        if (!$stmt) { return array(null, 'ตรวจลิงก์ไม่สำเร็จ'); }
        mysqli_stmt_bind_param($stmt, 's', $token);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $r = $res ? mysqli_fetch_assoc($res) : null;
        mysqli_stmt_close($stmt);
        if (!$r) { return array(null, 'ไม่พบลิงก์นี้'); }
        if ((int) $r['cml_revoked'] === 1) { return array(null, 'ลิงก์นี้ปิดแล้ว (บันทึกใบซ่อมแล้ว หรือสร้าง QR ใหม่)'); }
        if (strtotime((string) $r['cml_expires']) < time()) { return array(null, 'ลิงก์หมดอายุแล้ว'); }
        return array($r, '');
    }
}
