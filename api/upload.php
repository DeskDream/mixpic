<?php
/**
 * POST /api/upload.php  批量上传，字段名 files[] 或 file
 */
declare(strict_types=1);

require dirname(__DIR__) . '/inc/functions.php';
boot();

header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_fail('请使用 POST 上传', 405);
}

$limit = (int) cfg('rate_limit', 60);
if (!rate_allow('upload', $limit)) {
    json_fail('上传太频繁了，请稍后再试', 429);
}

$files = $_FILES['files'] ?? $_FILES['file'] ?? null;
if (!$files) {
    // 常见于超过 post_max_size，PHP 直接丢弃了 $_FILES 与 $_POST
    json_fail('没有收到文件，可能超过了服务器 post_max_size 限制', 400);
}

// 统一成多文件结构
$batch = [];
if (is_array($files['name'])) {
    foreach ($files['name'] as $i => $name) {
        $batch[] = [
            'name'     => $name,
            'type'     => $files['type'][$i] ?? '',
            'tmp_name' => $files['tmp_name'][$i] ?? '',
            'error'    => $files['error'][$i] ?? UPLOAD_ERR_NO_FILE,
            'size'     => $files['size'][$i] ?? 0,
        ];
    }
} else {
    $batch[] = $files;
}

if (count($batch) > 20) {
    json_fail('一次最多上传 20 张', 400);
}

$ok = [];
$errors = [];
foreach ($batch as $file) {
    try {
        $row = save_upload($file, client_ip());
        $payload = image_payload($row);
        $payload['token'] = $row['token'];
        $ok[] = $payload;
    } catch (Throwable $ex) {
        $errors[] = ($file['name'] ?: '文件') . '：' . $ex->getMessage();
    }
}

if (!$ok) {
    json_fail($errors[0] ?? '上传失败', 400);
}

json_out([
    'ok'     => true,
    'items'  => $ok,
    'errors' => $errors,
    'stats'  => format_stats(store()->stats()),
]);
