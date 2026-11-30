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
            $raw = (string) @file_get_contents(settings_file());
            // 去掉可能被编辑器写入的 UTF-8 BOM，否则整份配置会被判为无效
            $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
            $j = json_decode($raw, true);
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
/* ---------- 内容审核 ---------- */

/** 敏感词库：优先读 data/words.txt（一行一个，# 开头忽略），否则用 config 默认值 */
function sensitive_words(): array
{
    static $words = null;
    if ($words !== null) {
        return $words;
    }
    $file = data_dir() . '/words.txt';
    if (is_file($file)) {
        $words = [];
        foreach (preg_split('/\R/u', (string) file_get_contents($file)) ?: [] as $line) {
            $line = trim(preg_replace('/^\xEF\xBB\xBF/', '', $line) ?? $line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            $words[] = function_exists('mb_strtolower') ? mb_strtolower($line, 'UTF-8') : strtolower($line);
        }
        return $words;
    }
    $words = array_map(static function ($w) {
        $w = (string) $w;
        return function_exists('mb_strtolower') ? mb_strtolower($w, 'UTF-8') : strtolower($w);
    }, (array) cfg('bad_words', []));
    return $words;
}

/** 命中返回该词，未命中返回 null */
function words_hit(string $text): ?string
{
    if (!function_exists('mb_strtolower')) {
        return null;
    }
    $text = mb_strtolower($text, 'UTF-8');
    foreach (sensitive_words() as $w) {
        if ($w !== '' && mb_strpos($text, $w) !== false) {
            return $w;
        }
    }
    return null;
}

function mod_log(string $line): void
{
    @file_put_contents(data_dir() . '/moderation.log', '[' . date('Y-m-d H:i:s') . '] ' . $line . "\n", FILE_APPEND | LOCK_EX);
}

/** 上传图片到审核接口：优先 cURL，没有 cURL 时退回 stream（兼容没装 curl 的主机） */
function mod_http_post(string $url, array $fields, string $filePath): array
{
    if (function_exists('curl_init')) {
        $post = $fields;
        $post['media'] = new CURLFile($filePath);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT        => 8,
        ]);
        $body = curl_exec($ch);
        $err  = (string) curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return [$code, $body === false ? '' : (string) $body, $body === false ? $err : ''];
    }

    if (!ini_get('allow_url_fopen')) {
        return [0, '', '服务器未启用 cURL，也未开启 allow_url_fopen'];
    }

    $boundary = '----mix' . bin2hex(random_bytes(8));
    $body = '';
    foreach ($fields as $k => $v) {
        $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$k}\"\r\n\r\n{$v}\r\n";
    }
    $body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"media\"; filename=\"" . basename($filePath) . "\"\r\n"
        . "Content-Type: application/octet-stream\r\n\r\n" . (string) file_get_contents($filePath) . "\r\n--{$boundary}--\r\n";

    $ctx = stream_context_create(['http' => [
        'method'        => 'POST',
        'header'        => "Content-Type: multipart/form-data; boundary={$boundary}\r\n",
        'content'       => $body,
        'timeout'       => 8,
        'ignore_errors' => true,
    ]]);
    $resp = @file_get_contents($url, false, $ctx);
    $code = 0;
    foreach ($http_response_header ?? [] as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
            $code = (int) $m[1];
        }
    }
    return [$code, $resp === false ? '' : $resp, $resp === false ? '请求失败' : ''];
}

/**
 * 调用 Sightengine 审核一张图片
 * 返回 ['state' => ok|flag|skip|error, 'score' => float, 'label' => string, 'reason' => string]
 */
function moderate_image(string $path, string $name = ''): array
{
    if (!cfg('moderation', false)) {
        return ['state' => 'skip'];
    }
    $user   = (string) cfg('se_user', '');
    $secret = (string) cfg('se_secret', '');
    if ($user === '' || $secret === '') {
        return ['state' => 'skip', 'reason' => '未配置密钥'];
    }

    [$code, $raw, $err] = mod_http_post(
        (string) cfg('mod_endpoint', 'https://api.sightengine.com/1.0/check.json'),
        [
            'models'     => (string) cfg('mod_models', 'nsfw,wad'),
            'api_user'   => $user,
            'api_secret' => $secret,
        ],
        $path
    );

    if ($err !== '' || $code !== 200) {
        $reason = $err !== '' ? $err : 'HTTP ' . $code;
        mod_log('审核接口异常（' . $reason . '），已放行：' . $name);
        return ['state' => 'error', 'reason' => $reason];
    }

    $json = json_decode((string) $raw, true);
    if (!is_array($json) || ($json['status'] ?? '') !== 'success') {
        $reason = is_array($json) ? (string) ($json['error']['message'] ?? '返回异常') : '返回异常';
        mod_log('审核失败（' . $reason . '），已放行：' . $name);
        return ['state' => 'error', 'reason' => $reason];
    }

    $result = mod_evaluate($json, (float) cfg('mod_threshold', 0.6));
    if ($result['state'] === 'flag') {
        mod_log(sprintf('命中 %s=%.3f（阈值 %.2f）：%s', $result['label'], $result['score'], (float) cfg('mod_threshold', 0.6), $name));
    }
    return $result;
}

/** 从 Sightengine 响应里取各项分数并对比阈值（纯函数，方便单独测试） */
function mod_evaluate(array $json, float $limit): array
{
    $nudity = is_array($json['nudity'] ?? null) ? $json['nudity'] : [];
    // wad 模型返回扁平分数（weapon / drugs / alcohol），gore 返回 {prob}，两种形态都兼容
    $flat = static function ($v): float {
        if (is_array($v)) {
            return (float) ($v['prob'] ?? 0);
        }
        return is_numeric($v) ? (float) $v : 0.0;
    };
    $scores = [
        'sexual_activity' => (float) ($nudity['sexual_activity'] ?? 0),
        'sexual_display'  => (float) ($nudity['sexual_display'] ?? 0),
        'erotica'         => (float) ($nudity['erotica'] ?? 0),
        'gore'            => $flat($json['gore'] ?? 0),
        'weapon'          => $flat($json['weapon'] ?? 0),
        'drugs'           => $flat($json['drugs'] ?? 0),
    ];
    $max   = max($scores);
    $label = (string) array_search($max, $scores, true);
    return ['state' => $max >= $limit ? 'flag' : 'ok', 'score' => $max, 'label' => $label];
}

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

    // 敏感词：只检查文件名，命中直接拒绝
    $hit = words_hit($origName);
    if ($hit !== null) {
        mod_log('文件名命中敏感词「' . $hit . '」：' . $origName);
        throw new RuntimeException('文件名包含违禁词「' . $hit . '」，请改名后再传');
    }

    // 图片内容审核：接口异常时放行，避免第三方故障导致无法上传
    $mod = moderate_image($file['tmp_name'], $origName);
    if ($mod['state'] === 'flag' && (string) cfg('mod_mode', 'block') === 'block') {
        throw new RuntimeException('图片未通过内容审核，已拒绝');
    }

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
