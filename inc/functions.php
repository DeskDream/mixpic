<?php
/**
 * 公共函数库：配置、路径、URL、校验、图片处理、上传入库、管理员会话。
 */
declare(strict_types=1);

require_once __DIR__ . '/db.php';

const MIX_VERSION = '1.0.0';

/* ---------------- 配置与启动 ---------------- */

function cfg(?string $key = null, $default = null)
{
    static $all = null;
    if ($all === null) {
        $all = array_merge(settings_defaults(), settings_overrides());
    }
    if ($key === null) {
        return $all;
    }
    return $all[$key] ?? $default;
}

/** config.php 里的出厂默认值 */
function settings_defaults(): array
{
    static $d = null;
    if ($d === null) {
        $d = require __DIR__ . '/config.php';
    }
    return $d;
}

function settings_file(): string
{
    return data_dir() . '/settings.json';
}

/** 后台保存的覆盖值（不可执行，随 data 目录一起被保护） */
function settings_overrides(): array
{
    static $o = null;
    if ($o === null) {
        $o = [];
        if (is_file(settings_file())) {
            $j = json_decode((string) @file_get_contents(settings_file()), true);
            if (is_array($j)) {
                $o = $j;
            }
        }
    }
    return $o;
}

function settings_save(array $patch): void
{
    $next = array_merge(settings_overrides(), $patch);
    $json = json_encode($next, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (@file_put_contents(settings_file(), $json . "\n", LOCK_EX) === false) {
        throw new RuntimeException('设置文件写入失败，请检查 data 目录权限');
    }
    @chmod(settings_file(), 0640);
}

function app_root(): string
{
    return dirname(__DIR__);
}

function data_dir(): string
{
    return app_root() . '/data';
}

function uploads_dir(): string
{
    return data_dir() . '/uploads';
}

function boot(): void
{
    date_default_timezone_set((string) cfg('timezone', 'Asia/Shanghai'));
    if (function_exists('mb_internal_encoding')) {
        mb_internal_encoding('UTF-8');
    }

    foreach ([data_dir(), uploads_dir()] as $dir) {
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
    }

    // 数据目录禁止外部直接访问（Apache）
    $guard = data_dir() . '/.htaccess';
    if (!is_file($guard)) {
        @file_put_contents($guard, "Require all denied\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
    }

    if (session_status() !== PHP_SESSION_ACTIVE) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        @session_start();
    }
}

/* ---------------- 小工具 ---------------- */

function e($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_fail(string $msg, int $status = 400): void
{
    json_out(['ok' => false, 'error' => $msg], $status);
}

function human_size(int $b): string
{
    if ($b < 1024) {
        return $b . ' B';
    }
    $units = ['KB', 'MB', 'GB', 'TB'];
    $n = $b / 1024;
    $i = 0;
    while ($n >= 1024 && $i < 3) {
        $n /= 1024;
        $i++;
    }
    $digits = $n >= 100 ? 0 : ($n >= 10 ? 1 : 2);
    $s = number_format($n, $digits);
    if (strpos($s, '.') !== false) {
        $s = rtrim(rtrim($s, '0'), '.');
    }
    return $s . ' ' . $units[$i];
}

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function base_url(): string
{
    $custom = trim((string) cfg('base_url', ''));
    if ($custom !== '') {
        return rtrim($custom, '/');
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir  = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
    if (preg_match('#/api$#', $dir)) {
        $dir = str_replace('/api', '', $dir);
    }
    $dir = rtrim($dir, '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

/** 静态资源地址，带文件时间戳，避免浏览器缓存旧样式 */
function asset_url(string $rel): string
{
    $rel  = ltrim($rel, '/');
    $file = app_root() . '/' . $rel;
    $v    = is_file($file) ? (int) filemtime($file) : MIX_VERSION;
    return base_url() . '/' . $rel . '?v=' . $v;
}

/** 页面地址：index / admin / login / logout / api/upload 等（自动隐藏 .php） */
function page_url(string $path = 'index'): string
{
    $path = trim($path, '/');
    if ($path === '' || $path === 'index') {
        return base_url() . (cfg('clean_urls', true) ? '/' : '/index.php');
    }
    return base_url() . '/' . $path . (cfg('clean_urls', true) ? '' : '.php');
}

/** 生成图片访问地址：$variant 为空 / thumb / webp */
function img_url(array $img, string $variant = ''): string
{
    $code = (string) $img['code'];
    if (cfg('link_style', 'path') === 'query') {
        $url = base_url() . '/i.php?c=' . rawurlencode($code);
        return $variant === '' ? $url : $url . '&v=' . $variant;
    }
    $name = $img['name'] !== '' ? $img['name'] : ($code . '.' . $img['ext']);
    $url  = base_url() . '/i/' . rawurlencode($code) . '/' . rawurlencode($name);
    return $variant === '' ? $url : $url . '?v=' . $variant;
}

function markdown_for(array $img): string
{
    $alt = pathinfo((string) $img['name'], PATHINFO_FILENAME);
    $alt = str_replace(['[', ']', '(', ')'], '', $alt);
    return '![' . $alt . '](' . img_url($img) . ')';
}

/* ---------------- CSRF / 管理员 ---------------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_ok(?string $t): bool
{
    return !empty($_SESSION['csrf']) && is_string($t) && hash_equals($_SESSION['csrf'], $t);
}

function admin_hash_file(): string
{
    return data_dir() . '/admin.hash';
}

function admin_exists(): bool
{
    return is_file(admin_hash_file()) && filesize(admin_hash_file()) > 10;
}

function admin_set_password(string $pw): void
{
    file_put_contents(admin_hash_file(), password_hash($pw, PASSWORD_DEFAULT), LOCK_EX);
}

function admin_verify(string $pw): bool
{
    return admin_exists() && password_verify($pw, (string) file_get_contents(admin_hash_file()));
}

function admin_logged(): bool
{
    return !empty($_SESSION['admin']);
}

/* ---------------- 限流 ---------------- */

function rate_allow(string $limitKey, int $limit, int $window = 3600): bool
{
    $file = data_dir() . '/rate.json';
    $ip   = client_ip();
    $fp   = @fopen($file, 'c+');
    if (!$fp) {
        return true;
    }
    flock($fp, LOCK_EX);
    $data = json_decode((string) stream_get_contents($fp), true);
    if (!is_array($data)) {
        $data = [];
    }
    $now = time();
    foreach ($data as $k => $list) {
        $data[$k] = array_values(array_filter((array) $list, static fn($t) => $t > $now - $window));
        if (!$data[$k]) {
            unset($data[$k]);
        }
    }
    $entry = $data[$limitKey . '|' . $ip] ?? [];
    $allow = count($entry) < $limit;
    if ($allow) {
        $entry[] = $now;
        $data[$limitKey . '|' . $ip] = $entry;
    }
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $allow;
}

/* ---------------- 图片处理 ---------------- */

function load_image(string $file, string $ext)
{
    $fn = [
        'jpg'  => 'imagecreatefromjpeg',
        'png'  => 'imagecreatefrompng',
        'gif'  => 'imagecreatefromgif',
        'webp' => 'imagecreatefromwebp',
        'avif' => 'imagecreatefromavif',
    ][$ext] ?? null;
    if ($fn === null || !function_exists($fn)) {
        return null;
    }
    return @$fn($file) ?: null;
}

function save_image($im, string $file, string $ext): bool
{
    $fn = [
        'jpg'  => 'imagejpeg',
        'png'  => 'imagepng',
        'gif'  => 'imagegif',
        'webp' => 'imagewebp',
        'avif' => 'imageavif',
    ][$ext] ?? null;
    if ($fn === null || !function_exists($fn)) {
        return false;
    }
    return (bool) $fn($im, $file, 88);
}

/** 按 EXIF 方向摆正（仅 JPEG） */
function orient_image($im, string $file, string $ext)
{
    if ($ext !== 'jpg' || !function_exists('exif_read_data')) {
        return $im;
    }
    $exif = @exif_read_data($file);
    $deg  = 0;
    switch ((int) ($exif['Orientation'] ?? 1)) {
        case 3:
            $deg = 180;
            break;
        case 6:
            $deg = -90;
            break;
        case 8:
            $deg = 90;
            break;
    }
    if ($deg === 0) {
        return $im;
    }
    $rot = @imagerotate($im, $deg, 0);
    if ($rot) {
        imagedestroy($im);
        return $rot;
    }
    return $im;
}

/** 等比缩放到最长边 $max，输出 WebP（GD 不支持时返回 false） */
function make_variant(string $src, string $ext, string $out, int $max, int $quality = 84): bool
{
    if (!function_exists('imagewebp')) {
        return false;
    }
    $im = load_image($src, $ext);
    if (!$im) {
        return false;
    }
    $im = orient_image($im, $src, $ext);
    $w  = imagesx($im);
    $h  = imagesy($im);
    $scale = min(1, $max / max($w, $h));
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));

    $dst = imagecreatetruecolor($nw, $nh);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagecopyresampled($dst, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    $ok = @imagewebp($dst, $out, $quality);
    imagedestroy($dst);
    imagedestroy($im);

    if (!$ok) {
        @unlink($out);
    }
    return (bool) $ok;
}

/* ---------------- 上传 ---------------- */

/**
 * 处理单张上传并写入索引。
 * @throws RuntimeException
 */
function save_upload(array $file, string $ip): array
{
    if (!isset($file['error']) || is_array($file['error'])) {
        throw new RuntimeException('上传参数异常');
    }
    switch ($file['error']) {
        case UPLOAD_ERR_OK:
            break;
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            throw new RuntimeException('文件超过服务器允许的大小');
        case UPLOAD_ERR_NO_FILE:
            throw new RuntimeException('没有收到文件');
        default:
            throw new RuntimeException('上传失败，请重试');
    }

    $max = (int) cfg('max_size', 20 * 1024 * 1024);
    if ($file['size'] <= 0) {
        throw new RuntimeException('文件为空');
    }
    if ($file['size'] > $max) {
        throw new RuntimeException('超过 ' . human_size($max) . ' 上限');
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('非法的上传请求');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = (string) $finfo->file($file['tmp_name']);
    $map   = (array) cfg('allowed');
    $ext   = $map[$mime] ?? null;
    if ($ext === null) {
        throw new RuntimeException('只支持 JPG / PNG / GIF / WebP / AVIF');
    }

    $info = @getimagesize($file['tmp_name']);
    if (!$info || empty($info[0]) || empty($info[1])) {
        throw new RuntimeException('这不是一张有效的图片');
    }
    if (!empty($info['mime']) && $info['mime'] !== $mime && !($mime === 'image/jpg')) {
        throw new RuntimeException('图片内容与格式不符');
    }

    $origName = sanitize_name((string) ($file['name'] ?? 'image.' . $ext), $ext);
    $code     = new_code();

    $sub  = date('Y/m');
    $dir  = uploads_dir() . '/' . $sub;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        throw new RuntimeException('存储目录创建失败');
    }

    $fileRel = $sub . '/' . $code . '.' . $ext;
    $target  = uploads_dir() . '/' . $fileRel;
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('文件保存失败');
    }
    @chmod($target, 0644);

    // 缩略图
    $thumbRel = null;
    if (cfg('thumbnails', true) && $ext !== 'gif') {
        $thumbRel = $sub . '/' . $code . '.t.webp';
        if (!make_variant($target, $ext, uploads_dir() . '/' . $thumbRel, (int) cfg('thumb_size', 720), 82)) {
            $thumbRel = null;
        }
    }

    // 原图 WebP 副本
    $webpRel = null;
    if (cfg('webp_copy', true) && $ext !== 'webp' && $ext !== 'gif') {
        $webpRel = $sub . '/' . $code . '.webp';
        if (!make_variant($target, $ext, uploads_dir() . '/' . $webpRel, 2560, 86)) {
            $webpRel = null;
        }
    }

    $row = [
        'code'       => $code,
        'name'       => $origName,
        'ext'        => $ext,
        'mime'       => $mime,
        'size'       => filesize($target),
        'width'      => (int) $info[0],
        'height'     => (int) $info[1],
        'file'       => $fileRel,
        'thumb'      => $thumbRel,
        'webp'       => $webpRel,
        'views'      => 0,
        'token'      => bin2hex(random_bytes(16)),
        'ip'         => hash('sha256', $ip),
        'created_at' => time(),
    ];
    store()->insert($row);
    return $row;
}

function sanitize_name(string $name, string $ext): string
{
    $name = str_replace('\\', '/', $name);
    $name = basename($name);
    $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
    $name = trim($name);
    if ($name === '' || $name === '.' || $name === '..') {
        $name = 'image.' . $ext;
    }
    if (str_len($name) > 90 && function_exists('mb_substr')) {
        $dot  = mb_strrpos($name, '.');
        $base = $dot ? mb_substr($name, 0, $dot) : $name;
        $tail = $dot ? mb_substr($name, $dot) : '';
        $name = mb_substr($base, 0, 90 - str_len($tail)) . $tail;
    }
    if (!preg_match('/\.[a-z0-9]{1,5}$/i', $name)) {
        $name .= '.' . $ext;
    }
    return $name;
}

function new_code(): string
{
    do {
        $code = bin2hex(random_bytes(4));
    } while (store()->find($code) !== null);
    return $code;
}

/** 统计结构（前台数据卡与接口共用） */
function format_stats(array $s): array
{
    $quota = max(1, (int) cfg('quota_bytes', 500 * 1024 ** 3));
    $used  = (int) $s['bytes'];
    $pct   = min(100, round($used / $quota * 100, 1));
    $prev  = (int) $s['prev_views'];
    $cur   = (int) $s['month_views'];
    $delta = $prev > 0 ? round(($cur - $prev) / $prev * 100, 1) : null;

    return [
        'images'        => (int) $s['images'],
        'today'         => (int) $s['today'],
        'bytes'         => $used,
        'bytes_h'       => human_size($used),
        'quota'         => $quota,
        'quota_h'       => human_size($quota),
        'free_h'        => human_size(max(0, $quota - $used)),
        'pct'           => $pct,
        'month_views'   => $cur,
        'month_views_h' => number_format($cur),
        'delta'         => $delta,
        'week_ups'      => $s['week_ups'],
        'week_views'    => $s['week_views'],
    ];
}

/** 把索引行整形成前端/接口用的结构 */
function image_payload(array $row): array
{
    $name = (string) $row['name'];
    return [
        'code'    => $row['code'],
        'name'    => $name,
        'url'     => img_url($row),
        'thumb'   => img_url($row, 'thumb'),
        'webp'    => img_url($row, 'webp'),
        'md'      => markdown_for($row),
        'width'   => (int) $row['width'],
        'height'  => (int) $row['height'],
        'size'    => (int) $row['size'],
        'size_h'  => human_size((int) $row['size']),
        'ext'      => strtoupper((string) $row['ext']),
        'views'    => (int) $row['views'],
        'has_webp' => !empty($row['webp']),
        'created'  => (int) $row['created_at'],
    ];
}
