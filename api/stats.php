<?php
/**
 * GET /api/stats.php
 */
declare(strict_types=1);

require dirname(__DIR__) . '/inc/functions.php';
boot();

json_out([
    'ok'    => true,
    'stats' => format_stats(store()->stats()),
]);
