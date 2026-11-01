<?php
declare(strict_types=1);
require __DIR__ . '/common.php';
try {
    $input = readTiaInput();
    $id = requireTiaUuid($input['moduleId'] ?? null, 'moduleId');
    emitTiaResult(tiaPick(fetchTiaJson("/elearning/modules/{$id}"), ['formateur_id', 'module']));
} catch (Throwable $error) {
    failTiaTool($error);
}
