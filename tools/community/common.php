<?php

declare(strict_types=1);

function readToolInput(): array
{
    $input = stream_get_contents(STDIN);
    try {
        $data = json_decode($input, true, 64, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new InvalidArgumentException('Input must be valid JSON: ' . $error->getMessage());
    }
    if (!is_array($data) || array_is_list($data)) {
        throw new InvalidArgumentException('Input must be a JSON object.');
    }
    return $data;
}

function cleanCommunityText(mixed $value, int $maximumLength = 500): string
{
    if (!is_string($value)) {
        return '';
    }
    $text = str_ireplace(['<br>', '<br/>', '<br />'], "\n", $value);
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = preg_replace('/[\t ]+/', ' ', $text) ?? $text;
    $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;
    $text = trim($text);
    if (mb_strlen($text) > $maximumLength) {
        $text = mb_substr($text, 0, $maximumLength - 1) . '…';
    }
    return $text;
}

function fetchCommunityJson(string $url): array
{
    $allowedPattern = '~^https://a\.4cdn\.org/[a-z0-9]{1,12}/(?:catalog\.json|thread/[1-9][0-9]*\.json)$~D';
    if (preg_match($allowedPattern, $url) !== 1) {
        throw new InvalidArgumentException('Refused non-allowlisted community source URL.');
    }

    $handle = curl_init($url);
    if ($handle === false) {
        throw new RuntimeException('Unable to initialize HTTP request.');
    }
    curl_setopt_array($handle, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_MAXFILESIZE => 8 * 1024 * 1024,
        CURLOPT_USERAGENT => 'RandomToolsMCP/0.1 (+https://github.com/SixCamille/random-tools-mcp)',
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ]);
    $body = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $error = curl_error($handle);
    curl_close($handle);

    if (!is_string($body)) {
        throw new RuntimeException('Community source request failed: ' . ($error ?: 'unknown transport error'));
    }
    if ($status !== 200) {
        throw new RuntimeException("Community source returned HTTP {$status}.");
    }
    if (strlen($body) > 8 * 1024 * 1024) {
        throw new RuntimeException('Community source response exceeded 8 MiB.');
    }

    $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data)) {
        throw new RuntimeException('Community source returned an unexpected payload.');
    }
    return $data;
}

function emitToolResult(array $result): never
{
    fwrite(STDOUT, json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    exit(0);
}

function failTool(Throwable $error): never
{
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
