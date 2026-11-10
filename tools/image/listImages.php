<?php

declare(strict_types=1);

require __DIR__ . '/common.php';

try {
    $input = readImageToolInput();
    $limit = $input['limit'] ?? 50;
    $cursor = $input['cursor'] ?? null;
    if (!is_int($limit) || $limit < 1 || $limit > 100) {
        throw new InvalidArgumentException('limit must be an integer between 1 and 100.');
    }
    if ($cursor !== null && (!is_string($cursor) || preg_match('/^[a-f0-9]{32}\.(?:gif|jpg|png|webp|avif)$/D', $cursor) !== 1)) {
        throw new InvalidArgumentException('cursor has an invalid format.');
    }

    $directory = imageStorageDirectory();
    $names = [];
    if (is_dir($directory)) {
        foreach (new DirectoryIterator($directory) as $file) {
            $name = $file->getFilename();
            if ($file->isFile() && !$file->isLink() && preg_match('/^[a-f0-9]{32}\.(?:gif|jpg|png|webp|avif)$/D', $name) === 1) {
                $names[] = $name;
            }
        }
    }
    sort($names, SORT_STRING);
    if ($cursor !== null) {
        $names = array_values(array_filter($names, static fn (string $name): bool => strcmp($name, $cursor) > 0));
    }

    $page = array_slice($names, 0, $limit + 1);
    $hasMore = count($page) > $limit;
    $page = array_slice($page, 0, $limit);
    $baseUrl = imagePublicBaseUrl();
    $mediaTypes = ['gif' => 'image/gif', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'avif' => 'image/avif'];
    $images = [];
    foreach ($page as $name) {
        $path = $directory . DIRECTORY_SEPARATOR . $name;
        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $images[] = [
            'url' => $baseUrl . '/images/' . $name,
            'mediaType' => $mediaTypes[$extension],
            'bytes' => filesize($path),
            'storedAt' => gmdate(DATE_ATOM, filemtime($path)),
        ];
    }

    fwrite(STDOUT, json_encode([
        'images' => $images,
        'returned' => count($images),
        'hasMore' => $hasMore,
        'nextCursor' => $hasMore && $page !== [] ? end($page) : null,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
} catch (Throwable $error) {
    failImageTool($error);
}
