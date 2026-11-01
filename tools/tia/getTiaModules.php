<?php
declare(strict_types=1);
require __DIR__ . '/common.php';
try {
    readTiaInput();
    emitTiaResult(tiaPick(fetchTiaJson('/elearning/modules'), ['formateur_id', 'data', 'count', 'complete']));
} catch (Throwable $error) {
    failTiaTool($error);
}
