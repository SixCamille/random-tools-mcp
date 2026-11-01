<?php

declare(strict_types=1);

const TIA_API_BASE = 'https://www.the-intelligence-academy.com/api/formateur-agent';
const TIA_MAX_HTTP_BYTES = 8 * 1024 * 1024;
const TIA_MAX_OUTPUT_BYTES = 768 * 1024;

function readTiaInput(): array
{
    $input = stream_get_contents(STDIN);
    try {
        $data = json_decode($input, true, 64, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new InvalidArgumentException('Input must be valid JSON: ' . $error->getMessage());
    }
    if (!is_array($data) || ($data !== [] && array_is_list($data))) {
        throw new InvalidArgumentException('Input must be a JSON object.');
    }
    return $data;
}

function requireTiaUuid(mixed $value, string $name): string
{
    if (!is_string($value) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/iD', $value) !== 1) {
        throw new InvalidArgumentException("{$name} must be a UUID.");
    }
    return strtolower($value);
}

function optionalTiaInteger(array $input, string $name, int $default, int $minimum, int $maximum): int
{
    $value = $input[$name] ?? $default;
    if (!is_int($value) || $value < $minimum || $value > $maximum) {
        throw new InvalidArgumentException("{$name} must be an integer between {$minimum} and {$maximum}.");
    }
    return $value;
}

function optionalTiaCursor(array $input): ?string
{
    if (!array_key_exists('cursor', $input)) {
        return null;
    }
    $cursor = $input['cursor'];
    if (!is_string($cursor) || $cursor === '' || strlen($cursor) > 512 || preg_match('/[\x00-\x1F\x7F]/', $cursor)) {
        throw new InvalidArgumentException('cursor has an invalid format.');
    }
    return $cursor;
}

function optionalTiaDate(array $input, string $name): ?string
{
    if (!array_key_exists($name, $input)) {
        return null;
    }
    $value = $input[$name];
    if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
        throw new InvalidArgumentException("{$name} must use YYYY-MM-DD.");
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if ($date === false || $date->format('Y-m-d') !== $value) {
        throw new InvalidArgumentException("{$name} is not a valid date.");
    }
    return $value;
}

function tiaBuildUrl(string $path, array $query = []): string
{
    if (preg_match('~^/(?:index|planning|kit|elearning/modules(?:/[0-9a-f-]{36})?|dossiers/[0-9a-f-]{36}(?:/(?:crm|seances))?)$~iD', $path) !== 1) {
        throw new InvalidArgumentException('Refused non-allowlisted TIA API path.');
    }
    foreach ($query as $name => $value) {
        if (!in_array($name, ['limit', 'cursor', 'depuis', 'appels', 'messages', 'piece'], true)) {
            throw new InvalidArgumentException('Refused non-allowlisted TIA query parameter.');
        }
        if (!is_int($value) && !is_string($value)) {
            throw new InvalidArgumentException('Invalid TIA query parameter value.');
        }
    }
    return TIA_API_BASE . $path . ($query === [] ? '' : '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986));
}

function fetchTiaJson(string $path, array $query = []): array
{
    $token = getenv('TIA_FORMATEUR_TOKEN');
    if (!is_string($token) || trim($token) === '') {
        throw new RuntimeException('TIA_FORMATEUR_TOKEN is missing from the environment.');
    }
    $url = tiaBuildUrl($path, $query);
    $attempt = 0;
    do {
        $attempt++;
        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException('Unable to initialize the TIA API request.');
        }
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_MAXFILESIZE => TIA_MAX_HTTP_BYTES,
            CURLOPT_USERAGENT => 'RandomToolsMCP/0.1',
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Authorization: Bearer ' . trim($token),
            ],
        ]);
        $body = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);

        if (!is_string($body)) {
            throw new RuntimeException('TIA API request failed: ' . ($error ?: 'unknown transport error'));
        }
        if (strlen($body) > TIA_MAX_HTTP_BYTES) {
            throw new RuntimeException('TIA API response exceeded 8 MiB.');
        }
        if ($status === 503 && $attempt < 3) {
            usleep(150000 * $attempt);
            continue;
        }
        if ($status !== 200) {
            $message = match ($status) {
                401 => 'TIA API authentication failed (missing or expired token).',
                403 => 'TIA API refused access to this assigned record.',
                404 => 'TIA API resource was not found.',
                503 => 'TIA API remained unavailable after retries.',
                default => "TIA API returned HTTP {$status}.",
            };
            throw new RuntimeException($message);
        }
        try {
            $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new RuntimeException('TIA API returned invalid JSON: ' . $error->getMessage());
        }
        if (!is_array($data)) {
            throw new RuntimeException('TIA API returned an unexpected payload.');
        }
        return $data;
    } while (true);
}

function tiaPick(array $data, array $keys): array
{
    return array_intersect_key($data, array_fill_keys($keys, true));
}

function normalizeTiaValue(mixed $value, ?string $key = null, int $depth = 0): mixed
{
    if ($depth > 16) {
        return '[profondeur tronquée]';
    }
    if (is_string($value)) {
        $limit = match ($key) {
            'transcript' => 20000,
            'contenu_html' => 16000,
            'contenu' => 600000,
            'corps' => 4000,
            default => 6000,
        };
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        if (mb_strlen($value) > $limit) {
            return mb_substr($value, 0, $limit - 13) . '…[tronqué]';
        }
        return $value;
    }
    if (!is_array($value)) {
        return $value;
    }
    $result = [];
    $maximumItems = array_is_list($value) ? 500 : 250;
    foreach ($value as $childKey => $childValue) {
        if (count($result) >= $maximumItems) {
            if (!array_is_list($value)) {
                $result['_tronque'] = true;
            }
            break;
        }
        $result[$childKey] = normalizeTiaValue($childValue, is_string($childKey) ? $childKey : $key, $depth + 1);
    }
    return $result;
}

function emitTiaResult(array $result): never
{
    $normalized = normalizeTiaValue($result);
    $json = json_encode($normalized, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if (strlen($json) > TIA_MAX_OUTPUT_BYTES) {
        throw new RuntimeException('Reduced TIA response still exceeds 768 KiB; request a smaller page or a single kit piece.');
    }
    fwrite(STDOUT, $json);
    exit(0);
}

function failTiaTool(Throwable $error): never
{
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
