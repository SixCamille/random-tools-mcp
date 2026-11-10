<?php

declare(strict_types=1);

require __DIR__ . '/common.php';

try {
    $input = readImageToolInput();
    $data = $input['data'] ?? null;
    if (!is_string($data) || $data === '') {
        throw new InvalidArgumentException('data must be a non-empty base64 string or image data URL.');
    }

    $maximumBytes = (int) (getenv('RANDOM_TOOLS_MAX_IMAGE_BYTES') ?: IMAGE_DEFAULT_MAX_BYTES);
    $maximumBytes = max(1024, min(20 * 1024 * 1024, $maximumBytes));
    $binary = decodeImageData($data, $maximumBytes);
    $image = detectImageType($binary);
    $baseUrl = imagePublicBaseUrl();
    $name = storeImageBytes($binary, $image['extension']);

    fwrite(STDOUT, json_encode([
        'url' => $baseUrl . '/images/' . $name,
        'mediaType' => $image['mediaType'],
        'bytes' => strlen($binary),
        'width' => $image['width'],
        'height' => $image['height'],
        'sha256' => hash('sha256', $binary),
        'preservedExactly' => true,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
} catch (Throwable $error) {
    failImageTool($error);
}
