<?php
declare(strict_types=1);
require __DIR__ . '/common.php';
try {
    $input = readTiaInput();
    $piece = $input['piece'] ?? null;
    $allowed = ['deroule-seance', 'skill-slides', 'lib-slides-python', 'exemple-deck', 'verif-slides', 'illustrer-facultatif'];
    if (!is_string($piece) || !in_array($piece, $allowed, true)) {
        throw new InvalidArgumentException('piece is not an allowed TIA kit component.');
    }
    emitTiaResult(tiaPick(fetchTiaJson('/kit', ['piece' => $piece]), ['formateur_id', 'genere_le', 'piece']));
} catch (Throwable $error) {
    failTiaTool($error);
}
