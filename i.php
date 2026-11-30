<?php
/**
 * 图片出口：/i/xxxx/文件名.jpg 或 /i.php?c=xxxx
 * 负责计次、缓存协商与强制下载。
 */
declare(strict_types=1);

require __DIR__ . '/inc/functions.php';
boot();

$code = preg_replace('/[^a-z0-9]/i', '', (string) ($_GET['c'] ?? ''));
$variant = (string) ($_GET['v'] ?? '');
$row = $code !== '' ? store()->find($code) : null;

if (!$row) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '404 · 图片不存在或已被删除';
    exit;
}

$rel = match ($variant) {
    'thumb' => $row['thumb'] ?: $row['file'],
    'webp'  => $row['webp'] ?: $row['file'],
    default => $row['file'],
};

$path = uploads_dir() . '/' . ltrim((string) $rel, '/');
if (!is_file($path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '404 · 文件已丢失';
    exit;
}

$ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mime = [
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png'  => 'image/png',
    'gif'  => 'image/gif',
    'webp' => 'image/webp',
    'avif' => 'image/avif',
][$ext] ?? 'application/octet-stream';

$mtime = (int) filemtime($path);
$size  = (int) filesize($path);
$etag  = '"' . md5($code . '|' . $variant . '|' . $mtime . '|' . $size) . '"';

header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=31536000, immutable');
header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');

if (isset($_GET['dl'])) {
    $dl = $row['name'] !== '' ? $row['name'] : ($code . '.' . $ext);
    header('Content-Disposition: attachment; filename="' . rawurlencode($dl) . '"; filename*=UTF-8\'\'' . rawurlencode($dl));
} else {
    header('Content-Disposition: inline');
}

$inm = trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''));
if ($inm !== '' && trim($inm, '"') === trim($etag, '"')) {
    http_response_code(304);
    exit;
}

// 只统计原图请求
if ($variant === '' && !isset($_GET['dl'])) {
    store()->incView($code);
}

header('Content-Length: ' . $size);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
    exit;
}

$fp = fopen($path, 'rb');
if ($fp) {
    while (!feof($fp)) {
        echo fread($fp, 262144);
        flush();
    }
    fclose($fp);
}
