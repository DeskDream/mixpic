<?php
/**
 * GET /api/list.php?q=&sort=new|views&offset=0&limit=16
 */
declare(strict_types=1);

require dirname(__DIR__) . '/inc/functions.php';
boot();

$q      = trim((string) ($_GET['q'] ?? ''));
$sort   = ($_GET['sort'] ?? 'new') === 'views' ? 'views' : 'new';
$offset = max(0, (int) ($_GET['offset'] ?? 0));
$limit  = min(48, max(1, (int) ($_GET['limit'] ?? 16)));

$rows  = store()->listing($q, $sort, $limit, $offset);
$total = store()->count($q);

json_out([
    'ok'       => true,
    'items'    => array_map('image_payload', $rows),
    'total'    => $total,
    'offset'   => $offset,
    'has_more' => $offset + count($rows) < $total,
]);
