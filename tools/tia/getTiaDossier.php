<?php
declare(strict_types=1);
require __DIR__ . '/common.php';
try {
    $input = readTiaInput();
    $id = requireTiaUuid($input['dossierId'] ?? null, 'dossierId');
    emitTiaResult(tiaPick(fetchTiaJson("/dossiers/{$id}"), ['formateur_id', 'dossier', 'contexte_client', 'programme', 'apprenants', 'sessions']));
} catch (Throwable $error) {
    failTiaTool($error);
}
