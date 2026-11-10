<?php

declare(strict_types=1);

const IMAGE_DEFAULT_MAX_BYTES = 10 * 1024 * 1024;

function readImageToolInput(): array
{
    $raw = stream_get_contents(STDIN);
    try {
        $input = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new InvalidArgumentException('Input must be valid JSON: ' . $error->getMessage());
    }
    if (!is_array($input) || ($input !== [] && array_is_list($input))) {
        throw new InvalidArgumentException('Input must be a JSON object.');
    }
    return $input;
}

function decodeImageData(string $data, int $maximumBytes): string
{
    if (str_starts_with($data, 'data:')) {
        if (preg_match('~^data:image/[a-z0-9.+-]+;base64,(.*)$~isD', $data, $matches) !== 1) {
            throw new InvalidArgumentException('data must be base64 or an image data URL using base64.');
        }
        $data = $matches[1];
    }

    $estimatedBytes = intdiv(strlen($data) * 3, 4);
    if ($estimatedBytes > $maximumBytes + 2) {
        throw new InvalidArgumentException("Image exceeds the {$maximumBytes}-byte limit.");
    }
    $binary = base64_decode($data, true);
    if ($binary === false || $binary === '') {
        throw new InvalidArgumentException('data is not valid non-empty base64.');
    }
    if (strlen($binary) > $maximumBytes) {
        throw new InvalidArgumentException("Image exceeds the {$maximumBytes}-byte limit.");
    }
    return $binary;
}

function detectImageType(string $binary): array
{
    $info = @getimagesizefromstring($binary);
    if ($info === false) {
        throw new InvalidArgumentException('Decoded data is not a supported image.');
    }

    $types = [
        IMAGETYPE_GIF => ['image/gif', 'gif'],
        IMAGETYPE_JPEG => ['image/jpeg', 'jpg'],
        IMAGETYPE_PNG => ['image/png', 'png'],
        IMAGETYPE_WEBP => ['image/webp', 'webp'],
    ];
    if (defined('IMAGETYPE_AVIF')) {
        $types[constant('IMAGETYPE_AVIF')] = ['image/avif', 'avif'];
    }
    $type = $types[$info[2] ?? 0] ?? null;
    if ($type === null) {
        throw new InvalidArgumentException('Supported formats are GIF, JPEG, PNG, WebP and AVIF.');
    }
    return [
        'mediaType' => $type[0],
        'extension' => $type[1],
        'width' => (int) $info[0],
        'height' => (int) $info[1],
    ];
}

function imageStorageDirectory(): string
{
    $configured = trim((string) getenv('RANDOM_TOOLS_IMAGE_DIRECTORY'));
    return $configured !== '' ? $configured : dirname(__DIR__, 2) . '/storage/images';
}

function imagePublicBaseUrl(): string
{
    $baseUrl = rtrim(trim((string) getenv('RANDOM_TOOLS_PUBLIC_BASE_URL')), '/');
    if ($baseUrl === '' || filter_var($baseUrl, FILTER_VALIDATE_URL) === false) {
        throw new RuntimeException('RANDOM_TOOLS_PUBLIC_BASE_URL must contain the public server URL.');
    }
    $parts = parse_url($baseUrl);
    $host = strtolower((string) ($parts['host'] ?? ''));
    $local = in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
    if (($parts['scheme'] ?? '') !== 'https' && !$local) {
        throw new RuntimeException('RANDOM_TOOLS_PUBLIC_BASE_URL must use HTTPS outside localhost.');
    }
    return $baseUrl;
}

function storeImageBytes(string $binary, string $extension): string
{
    $directory = imageStorageDirectory();
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('Unable to create the image storage directory.');
    }
    if (!is_writable($directory)) {
        throw new RuntimeException('Image storage directory is not writable.');
    }

    for ($attempt = 0; $attempt < 5; $attempt++) {
        $name = bin2hex(random_bytes(16)) . '.' . $extension;
        $path = $directory . DIRECTORY_SEPARATOR . $name;
        $temporaryPath = $path . '.tmp';
        if (file_exists($path)) {
            continue;
        }
        $handle = @fopen($temporaryPath, 'xb');
        if ($handle === false) {
            continue;
        }
        try {
            $written = fwrite($handle, $binary);
            if ($written !== strlen($binary) || !fflush($handle)) {
                throw new RuntimeException('Unable to persist the complete image.');
            }
        } catch (Throwable $error) {
            fclose($handle);
            @unlink($temporaryPath);
            throw $error;
        }
        fclose($handle);
        if (!rename($temporaryPath, $path)) {
            @unlink($temporaryPath);
            throw new RuntimeException('Unable to publish the stored image atomically.');
        }
        return $name;
    }
    throw new RuntimeException('Unable to allocate a unique image identifier.');
}

function failImageTool(Throwable $error): never
{
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
