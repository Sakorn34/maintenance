<?php
/**
 * วัตถุประสงค์และขอบเขต:
 * แทรก `<link rel="icon">` สำหรับแท็บเบราว์เซอร์ — ใช้ `favicon.png` ที่รากโปรเจกต์
 *
 * Parameters จากหน้าเรียก (optional):
 * - string $mnFaviconAssetPrefix: เช่น '' หรือ '../' เมื่อหน้าอยู่ subfolder (default ใช้ maintenance_web_base)
 */

if (!function_exists('maintenance_new_maintenance_web_base')) {
    require_once __DIR__ . '/../config/app_environment.php';
}

$mnFaviconFile = __DIR__ . '/../favicon.png';
$mnFaviconVer = is_file($mnFaviconFile) ? (int) filemtime($mnFaviconFile) : 0;
$mnFaviconHref = '';
if (isset($mnFaviconAssetPrefix) && is_string($mnFaviconAssetPrefix) && $mnFaviconAssetPrefix !== '') {
    $mnFaviconHref = rtrim($mnFaviconAssetPrefix, '/') . '/favicon.png';
} else {
    $mnFaviconHref = rtrim(maintenance_new_maintenance_web_base(), '/') . '/favicon.png';
}
if ($mnFaviconVer > 0) {
    $mnFaviconHref .= '?v=' . $mnFaviconVer;
}
$mnFaviconEsc = htmlspecialchars($mnFaviconHref, ENT_QUOTES, 'UTF-8');
?>
<link rel="icon" type="image/png" href="<?php echo $mnFaviconEsc; ?>" sizes="32x32" />
<link rel="apple-touch-icon" href="<?php echo $mnFaviconEsc; ?>" />