<?php
declare(strict_types=1);
require __DIR__ . '/common.php';
try {
    $input = readTiaInput();
    $id = requireTiaUuid($input['dossierId'] ?? null, 'dossierId');
    $query = ['limit' => optionalTiaInteger($input, 'limit', 20, 1, 50)];
    if (($cursor = optionalTiaCursor($input)) !== null) {
        $query['cursor'] = $cursor;
    }
    emitTiaResult(tiaPick(fetchTiaJson("/dossiers/{$id}/seances", $query), ['formateur_id', 'data', 'count', 'next_cursor', 'complete']));
} catch (Throwable $error) {
    failTiaTool($error);
}
