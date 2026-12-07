<?php

declare(strict_types=1);

const RANDOM_TOOLS_ROOT = __DIR__ . '/..';
const RANDOM_TOOLS_MODERN_PROTOCOL = '2026-07-28';
const RANDOM_TOOLS_LEGACY_PROTOCOL = '2025-11-25';

function loadLocalEnvironment(string $path): void
{
    if (!is_file($path)) {
        return;
    }

    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }

        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        if ($name === '' || getenv($name) !== false) {
            continue;
        }

        $value = trim($value);
        if (strlen($value) >= 2 && (($value[0] === '"' && $value[-1] === '"') || ($value[0] === "'" && $value[-1] === "'"))) {
            $value = substr($value, 1, -1);
        }
        putenv($name . '=' . $value);
    }
}

function envString(string $name, string $default = ''): string
{
    $value = getenv($name);
    return $value === false ? $default : $value;
}

function envInt(string $name, int $default, int $minimum, int $maximum): int
{
    $value = filter_var(envString($name), FILTER_VALIDATE_INT);
    if ($value === false) {
        return $default;
    }
    return max($minimum, min($maximum, $value));
}

function requestHasValidToken(
    array $headers,
    array $query,
    string $configuredToken,
    string $pathToken = '',
    bool $allowUrlToken = false
): bool
{
    if ($configuredToken === '') {
        return true;
    }

    $authorization = (string) ($headers['authorization'] ?? '');
    if (str_starts_with($authorization, 'Bearer ') && hash_equals($configuredToken, substr($authorization, 7))) {
        return true;
    }

    if (!$allowUrlToken) {
        return false;
    }

    if ($pathToken !== '' && hash_equals($configuredToken, $pathToken)) {
        return true;
    }

    $queryToken = $query['token'] ?? '';
    return is_string($queryToken) && hash_equals($configuredToken, $queryToken);
}

function tokenFromMcpRequestPath(string $requestPath): string
{
    if (preg_match('~^/([a-f0-9]{64})/mcp/?$~D', $requestPath, $matches) !== 1) {
        return '';
    }
    return $matches[1];
}

function loadToolRegistry(): array
{
    $path = RANDOM_TOOLS_ROOT . '/tools.json';
    $json = file_get_contents($path);
    if ($json === false) {
        throw new RuntimeException('Unable to read tools.json.');
    }

    $registry = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($registry)) {
        throw new RuntimeException('tools.json must contain an object.');
    }

    ksort($registry, SORT_STRING);
    return $registry;
}

function publicToolDefinitions(array $registry): array
{
    $tools = [];
    $anonymous = envString('RANDOM_TOOLS_TOKEN') === '' || envString('RANDOM_TOOLS_ALLOW_URL_TOKEN') === '1';
    foreach ($registry as $name => $definition) {
        $title = trim((string) ($definition['title'] ?? $name));
        $tool = [
            'name' => $name,
            'title' => $title,
            'description' => (string) ($definition['description'] ?? ''),
            'inputSchema' => $definition['inputSchema'] ?? ['type' => 'object'],
            'annotations' => [
                'title' => $title,
                'readOnlyHint' => ($definition['readOnly'] ?? true) === true,
                'destructiveHint' => ($definition['destructive'] ?? false) === true,
                'openWorldHint' => ($definition['openWorld'] ?? false) === true,
            ],
        ];
        if ($anonymous) {
            $tool['securitySchemes'] = [['type' => 'noauth']];
            $tool['_meta'] = ['securitySchemes' => $tool['securitySchemes']];
        }
        $tools[] = $tool;
    }
    return $tools;
}

function validateArguments(array $schema, mixed $arguments): array
{
    if (!is_array($arguments) || ($arguments !== [] && array_is_list($arguments))) {
        return ['Arguments must be a JSON object.'];
    }

    $errors = [];
    $properties = $schema['properties'] ?? [];
    foreach ($schema['required'] ?? [] as $required) {
        if (!array_key_exists($required, $arguments)) {
            $errors[] = "Missing required argument: {$required}.";
        }
    }

    if (($schema['additionalProperties'] ?? true) === false) {
        foreach (array_keys($arguments) as $name) {
            if (!array_key_exists($name, $properties)) {
                $errors[] = "Unknown argument: {$name}.";
            }
        }
    }

    foreach ($properties as $name => $rules) {
        if (!array_key_exists($name, $arguments)) {
            continue;
        }
        $value = $arguments[$name];
        $type = $rules['type'] ?? null;
        if ($type === 'string' && !is_string($value)) {
            $errors[] = "Argument {$name} must be a string.";
            continue;
        }
        if ($type === 'integer' && !is_int($value)) {
            $errors[] = "Argument {$name} must be an integer.";
            continue;
        }
        if (isset($rules['enum']) && !in_array($value, $rules['enum'], true)) {
            $errors[] = "Argument {$name} is not an allowed value.";
        }
        if (is_string($value)) {
            $length = mb_strlen($value);
            if (isset($rules['minLength']) && $length < $rules['minLength']) {
                $errors[] = "Argument {$name} is too short.";
            }
            if (isset($rules['maxLength']) && $length > $rules['maxLength']) {
                $errors[] = "Argument {$name} is too long.";
            }
            if (isset($rules['pattern']) && preg_match('~' . $rules['pattern'] . '~D', $value) !== 1) {
                $errors[] = "Argument {$name} has an invalid format.";
            }
        }
        if (is_int($value)) {
            if (isset($rules['minimum']) && $value < $rules['minimum']) {
                $errors[] = "Argument {$name} is below the minimum.";
            }
            if (isset($rules['maximum']) && $value > $rules['maximum']) {
                $errors[] = "Argument {$name} exceeds the maximum.";
            }
        }
    }

    return $errors;
}

function resolveRepositoryFile(string $relativePath): string
{
    if ($relativePath === '' || str_contains($relativePath, "\0") || preg_match('~(^|[\\/])\.\.([\\/]|$)~', $relativePath)) {
        throw new RuntimeException('Unsafe repository path.');
    }

    $root = realpath(RANDOM_TOOLS_ROOT);
    $path = realpath(RANDOM_TOOLS_ROOT . '/' . str_replace('\\', '/', $relativePath));
    if ($root === false || $path === false || !str_starts_with(strtolower($path), strtolower($root . DIRECTORY_SEPARATOR))) {
        throw new RuntimeException('Configured file is outside the repository or missing.');
    }
    return $path;
}

function interpreterFor(string $language): string
{
    return match ($language) {
        'php' => envString('RANDOM_TOOLS_PHP_BINARY', PHP_BINARY),
        'python' => envString('RANDOM_TOOLS_PYTHON_BINARY', 'python3'),
        'node' => envString('RANDOM_TOOLS_NODE_BINARY', 'node'),
        default => throw new RuntimeException("Unsupported configured language: {$language}."),
    };
}

function runToolProcess(array $definition, array $arguments): array
{
    $file = resolveRepositoryFile((string) ($definition['file'] ?? ''));
    $interpreter = interpreterFor((string) ($definition['language'] ?? ''));
    $timeout = envInt('RANDOM_TOOLS_TIMEOUT_SECONDS', 12, 1, 60);
    $maxOutput = envInt('RANDOM_TOOLS_MAX_OUTPUT_BYTES', 1048576, 4096, 8388608);

    $pipes = [];
    $process = proc_open(
        [$interpreter, $file],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
        dirname($file),
        null,
        ['bypass_shell' => true]
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start the configured tool process.');
    }

    $encodedArguments = json_encode($arguments, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $offset = 0;
    while ($offset < strlen($encodedArguments)) {
        $written = fwrite($pipes[0], substr($encodedArguments, $offset));
        if ($written === false || $written === 0) {
            fclose($pipes[0]);
            proc_terminate($process);
            throw new RuntimeException('Unable to send the complete input to the tool process.');
        }
        $offset += $written;
    }
    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $stdout = '';
    $stderr = '';
    $startedAt = microtime(true);
    $exitCode = null;
    while (true) {
        $stdout .= stream_get_contents($pipes[1]) ?: '';
        $stderr .= stream_get_contents($pipes[2]) ?: '';
        if (strlen($stdout) + strlen($stderr) > $maxOutput) {
            proc_terminate($process);
            throw new RuntimeException('Tool output exceeded the configured limit.');
        }

        $status = proc_get_status($process);
        if (!$status['running']) {
            $exitCode = $status['exitcode'];
            break;
        }
        if (microtime(true) - $startedAt > $timeout) {
            proc_terminate($process);
            throw new RuntimeException("Tool exceeded the {$timeout}-second timeout.");
        }
        usleep(10000);
    }

    $stdout .= stream_get_contents($pipes[1]) ?: '';
    $stderr .= stream_get_contents($pipes[2]) ?: '';
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);

    if ($exitCode !== 0) {
        $diagnostic = trim($stderr);
        throw new RuntimeException($diagnostic === '' ? 'Tool process failed.' : $diagnostic);
    }

    $result = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($result)) {
        throw new RuntimeException('Tool output must be a JSON object or array.');
    }
    return $result;
}

function callRegisteredTool(string $name, mixed $arguments, array $registry): array
{
    if (!isset($registry[$name])) {
        throw new InvalidArgumentException("Unknown tool: {$name}.");
    }
    $definition = $registry[$name];
    $errors = validateArguments($definition['inputSchema'] ?? [], $arguments);
    if ($errors !== []) {
        return toolError(implode(' ', $errors));
    }

    try {
        if (($definition['handler'] ?? '') === 'internal:get_rules') {
            $targetName = $arguments['toolName'];
            $target = $registry[$targetName] ?? null;
            if (!is_array($target) || !isset($target['rules'])) {
                return toolError("No rules are configured for {$targetName}.");
            }
            $rules = file_get_contents(resolveRepositoryFile((string) $target['rules']));
            if ($rules === false) {
                throw new RuntimeException('Unable to read configured rules.');
            }
            return toolSuccess(['toolName' => $targetName, 'rules' => trim($rules)]);
        }

        return toolSuccess(runToolProcess($definition, $arguments));
    } catch (Throwable $error) {
        return toolError($error->getMessage());
    }
}

function toolSuccess(mixed $data): array
{
    return [
        'content' => [['type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)]],
        'structuredContent' => $data,
        'isError' => false,
    ];
}

function toolError(string $message): array
{
    return ['content' => [['type' => 'text', 'text' => $message]], 'isError' => true];
}

function jsonRpcError(mixed $id, int $code, string $message, mixed $data = null): array
{
    $error = ['code' => $code, 'message' => $message];
    if ($data !== null) {
        $error['data'] = $data;
    }
    return ['jsonrpc' => '2.0', 'id' => $id, 'error' => $error];
}

function isModernRequest(array $request, array $headers): bool
{
    $headerVersion = $headers['mcp-protocol-version'] ?? '';
    $metaVersion = $request['params']['_meta']['io.modelcontextprotocol/protocolVersion'] ?? '';
    return $headerVersion === RANDOM_TOOLS_MODERN_PROTOCOL || $metaVersion === RANDOM_TOOLS_MODERN_PROTOCOL;
}

function modernEnvelope(array $result): array
{
    $result['resultType'] ??= 'complete';
    $result['_meta']['io.modelcontextprotocol/serverInfo'] = [
        'name' => 'random-tools-mcp',
        'version' => '0.1.0',
        'description' => 'Minimal multi-language random tools server',
    ];
    return $result;
}

function validateModernHeaders(array $request, array $headers): ?array
{
    $method = (string) ($request['method'] ?? '');
    if (($headers['mcp-protocol-version'] ?? '') !== RANDOM_TOOLS_MODERN_PROTOCOL) {
        return jsonRpcError($request['id'] ?? null, -32020, 'Missing or mismatched MCP-Protocol-Version header.');
    }
    if (($headers['mcp-method'] ?? '') !== $method) {
        return jsonRpcError($request['id'] ?? null, -32020, 'Missing or mismatched Mcp-Method header.');
    }
    if (($request['params']['_meta']['io.modelcontextprotocol/protocolVersion'] ?? '') !== RANDOM_TOOLS_MODERN_PROTOCOL) {
        return jsonRpcError($request['id'] ?? null, -32020, 'Missing or mismatched protocol version in request metadata.');
    }
    $expectedName = $request['params']['name'] ?? null;
    if ($expectedName !== null && ($headers['mcp-name'] ?? '') !== $expectedName) {
        return jsonRpcError($request['id'] ?? null, -32020, 'Missing or mismatched Mcp-Name header.');
    }
    return null;
}

function dispatchJsonRpc(array $request, array $headers = []): ?array
{
    $id = $request['id'] ?? null;
    if (($request['jsonrpc'] ?? null) !== '2.0' || !isset($request['method']) || !is_string($request['method'])) {
        return jsonRpcError($id, -32600, 'Invalid Request');
    }

    $headerVersion = $headers['mcp-protocol-version'] ?? '';
    $metaVersion = $request['params']['_meta']['io.modelcontextprotocol/protocolVersion'] ?? '';
    $knownVersions = [RANDOM_TOOLS_MODERN_PROTOCOL, RANDOM_TOOLS_LEGACY_PROTOCOL, '2025-06-18', '2025-03-26'];
    if (($headerVersion !== '' && !in_array($headerVersion, $knownVersions, true)) || ($metaVersion !== '' && !in_array($metaVersion, $knownVersions, true))) {
        return jsonRpcError($id, -32022, 'Unsupported protocol version.');
    }

    $modern = isModernRequest($request, $headers);
    if ($modern && ($headerError = validateModernHeaders($request, $headers)) !== null) {
        return $headerError;
    }

    $registry = loadToolRegistry();
    $method = $request['method'];
    if (str_starts_with($method, 'notifications/')) {
        return null;
    }

    try {
        $result = match ($method) {
            'server/discover' => [
                'supportedVersions' => [RANDOM_TOOLS_MODERN_PROTOCOL, RANDOM_TOOLS_LEGACY_PROTOCOL],
                'capabilities' => ['tools' => ['listChanged' => false]],
                'instructions' => 'Call get_rules for each business tool before its first use in a conversation.',
                'ttlMs' => 60000,
                'cacheScope' => 'public',
            ],
            'initialize' => [
                'protocolVersion' => in_array($request['params']['protocolVersion'] ?? '', [RANDOM_TOOLS_LEGACY_PROTOCOL, '2025-06-18', '2025-03-26'], true)
                    ? $request['params']['protocolVersion']
                    : RANDOM_TOOLS_LEGACY_PROTOCOL,
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'random-tools-mcp', 'version' => '0.1.0'],
                'instructions' => 'Call get_rules for each business tool before its first use in a conversation.',
            ],
            'ping' => $modern ? throw new BadMethodCallException('Method not found') : [],
            'tools/list' => array_filter([
                'tools' => publicToolDefinitions($registry),
                'ttlMs' => $modern ? 60000 : null,
                'cacheScope' => $modern ? 'public' : null,
            ], static fn (mixed $value): bool => $value !== null),
            'tools/call' => callRegisteredTool(
                (string) ($request['params']['name'] ?? ''),
                $request['params']['arguments'] ?? [],
                $registry
            ),
            default => throw new BadMethodCallException('Method not found'),
        };
    } catch (BadMethodCallException) {
        return jsonRpcError($id, -32601, 'Method not found');
    } catch (InvalidArgumentException $error) {
        return jsonRpcError($id, -32602, 'Invalid params', $error->getMessage());
    } catch (Throwable $error) {
        return jsonRpcError($id, -32603, 'Internal error', $error->getMessage());
    }

    if ($modern) {
        $result = modernEnvelope($result);
    }
    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
}
