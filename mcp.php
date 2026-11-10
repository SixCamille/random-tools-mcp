<?php

declare(strict_types=1);

require __DIR__ . '/src/runtime.php';

loadLocalEnvironment(__DIR__ . '/.env');

function requestHeadersLowercase(): array
{
    $headers = [];
    foreach (getallheaders() ?: [] as $name => $value) {
        $headers[strtolower($name)] = $value;
    }
    return $headers;
}

function sendHttpJson(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

function servePublicImage(string $requestPath): never
{
    if (preg_match('~^/images/([a-f0-9]{32})\.(gif|jpg|png|webp|avif)$~D', $requestPath, $matches) !== 1) {
        http_response_code(404);
        exit;
    }
    $directory = imageStorageDirectoryForHttp();
    $path = $directory . DIRECTORY_SEPARATOR . $matches[1] . '.' . $matches[2];
    if (!is_file($path) || !is_readable($path)) {
        http_response_code(404);
        exit;
    }
    $mediaTypes = ['gif' => 'image/gif', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'avif' => 'image/avif'];
    header('Content-Type: ' . $mediaTypes[$matches[2]]);
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: public, max-age=31536000, immutable');
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

function imageStorageDirectoryForHttp(): string
{
    $configured = trim(envString('RANDOM_TOOLS_IMAGE_DIRECTORY'));
    return $configured !== '' ? $configured : __DIR__ . '/storage/images';
}

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && str_starts_with($requestPath, '/images/')) {
    servePublicImage($requestPath);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    sendHttpJson(jsonRpcError(null, -32600, 'Only POST is supported.'), 405);
}

$headers = requestHeadersLowercase();
$origin = $headers['origin'] ?? '';
$allowedOrigins = array_values(array_filter(array_map('trim', explode(',', envString('RANDOM_TOOLS_ALLOWED_ORIGINS')))));
if ($origin !== '' && !in_array($origin, $allowedOrigins, true)) {
    sendHttpJson(jsonRpcError(null, -32600, 'Origin is not allowed.'), 403);
}

$token = envString('RANDOM_TOOLS_TOKEN');
if ($token !== '') {
    $authorization = $headers['authorization'] ?? '';
    if (!str_starts_with($authorization, 'Bearer ') || !hash_equals($token, substr($authorization, 7))) {
        header('WWW-Authenticate: Bearer');
        sendHttpJson(jsonRpcError(null, -32001, 'Unauthorized'), 401);
    }
}

$contentType = strtolower(explode(';', $headers['content-type'] ?? '')[0]);
if ($contentType !== 'application/json') {
    sendHttpJson(jsonRpcError(null, -32600, 'Content-Type must be application/json.'), 415);
}

$maxRequestBytes = envInt('RANDOM_TOOLS_MAX_REQUEST_BYTES', 16777216, 1024, 33554432);
$contentLength = (int) ($headers['content-length'] ?? 0);
if ($contentLength > $maxRequestBytes) {
    sendHttpJson(jsonRpcError(null, -32600, 'Request body is too large.'), 413);
}

$body = file_get_contents('php://input', false, null, 0, $maxRequestBytes + 1);
if ($body === false || strlen($body) > $maxRequestBytes) {
    sendHttpJson(jsonRpcError(null, -32600, 'Request body is too large.'), 413);
}

try {
    $request = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
} catch (JsonException $error) {
    sendHttpJson(jsonRpcError(null, -32700, 'Parse error', $error->getMessage()), 400);
}
if (!is_array($request) || array_is_list($request)) {
    sendHttpJson(jsonRpcError(null, -32600, 'Request must be a JSON object.'), 400);
}

$response = dispatchJsonRpc($request, $headers);
if ($response === null) {
    http_response_code(202);
    exit;
}
sendHttpJson($response);
