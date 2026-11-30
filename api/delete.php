<?php
/**
 * POST /api/delete.php  { code, token }
 * 管理员登录态可删除任意图片；访客需要该图片的上传 token。
 */
declare(strict_types=1);

require dirname(__DIR__) . '/inc/functions.php';
boot();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_fail('请使用 POST', 405);
}

$raw = file_get_contents('php://input');
$in  = json_decode((string) $raw, true);
if (!is_array($in)) {
    $in = $_POST;
}

$code  = preg_replace('/[^a-z0-9]/i', '', (string) ($in['code'] ?? ''));
$token = (string) ($in['token'] ?? '');
$row   = $code !== '' ? store()->find($code) : null;

if (!$row) {
    json_fail('图片不存在', 404);
}

$owned = $token !== '' && hash_equals((string) $row['token'], $token);
if (!admin_logged() && !$owned) {
    json_fail('没有删除权限', 403);
}

foreach (['file', 'thumb', 'webp'] as $k) {
    if (!empty($row[$k])) {
        $p = uploads_dir() . '/' . ltrim((string) $row[$k], '/');
        if (is_file($p)) {
            @unlink($p);
        }
    }
}

store()->remove($code);

json_out([
    'ok'    => true,
    'code'  => $code,
    'stats' => format_stats(store()->stats()),
]);
