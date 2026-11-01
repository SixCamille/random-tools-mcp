<?php
declare(strict_types=1);
require __DIR__ . '/common.php';
try {
    $input = readTiaInput();
    $id = requireTiaUuid($input['dossierId'] ?? null, 'dossierId');
    $query = [
        'appels' => optionalTiaInteger($input, 'appels', 20, 1, 100),
        'messages' => optionalTiaInteger($input, 'messages', 50, 1, 200),
    ];
    emitTiaResult(tiaPick(fetchTiaJson("/dossiers/{$id}/crm", $query), ['formateur_id', 'contacts', 'appels', 'messages']));
} catch (Throwable $error) {
    failTiaTool($error);
}
