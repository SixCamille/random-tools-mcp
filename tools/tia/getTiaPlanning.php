<?php
declare(strict_types=1);
require __DIR__ . '/common.php';
try {
    $input = readTiaInput();
    $query = ['limit' => optionalTiaInteger($input, 'limit', 100, 1, 100)];
    if (($date = optionalTiaDate($input, 'depuis')) !== null) {
        $query['depuis'] = $date;
    }
    if (($cursor = optionalTiaCursor($input)) !== null) {
        $query['cursor'] = $cursor;
    }
    emitTiaResult(tiaPick(fetchTiaJson('/planning', $query), ['formateur_id', 'data', 'count', 'next_cursor', 'complete']));
} catch (Throwable $error) {
    failTiaTool($error);
}
