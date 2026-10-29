<?php

declare(strict_types=1);

require __DIR__ . '/../src/runtime.php';

loadLocalEnvironment(__DIR__ . '/../.env');

$tests = 0;

function check(bool $condition, string $message): void
{
    global $tests;
    $tests++;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}" . PHP_EOL);
        exit(1);
    }
}

$registry = loadToolRegistry();
check(array_keys($registry) === ['get4chanCatalog', 'get4chanPost', 'get_rules'], 'registry order is deterministic');
check(count(publicToolDefinitions($registry)) === 3, 'three tools are public');

$errors = validateArguments($registry['get4chanCatalog']['inputSchema'], ['board' => '../g']);
check($errors !== [], 'unsafe board is rejected');
$errors = validateArguments($registry['get4chanCatalog']['inputSchema'], ['board' => 'g', 'extra' => true]);
check($errors !== [], 'unknown argument is rejected');
$errors = validateArguments($registry['get4chanCatalog']['inputSchema'], ['board' => 'g', 'limit' => 2]);
check($errors === [], 'valid catalog arguments are accepted');

$rules = callRegisteredTool('get_rules', ['toolName' => 'get4chanCatalog'], $registry);
check($rules['isError'] === false, 'get_rules succeeds');
check(str_contains($rules['structuredContent']['rules'], 'Règles des outils 4chan'), 'get_rules returns configured Markdown');

$modernHeaders = [
    'mcp-protocol-version' => RANDOM_TOOLS_MODERN_PROTOCOL,
    'mcp-method' => 'server/discover',
];
$discover = dispatchJsonRpc([
    'jsonrpc' => '2.0',
    'id' => 1,
    'method' => 'server/discover',
    'params' => ['_meta' => ['io.modelcontextprotocol/protocolVersion' => RANDOM_TOOLS_MODERN_PROTOCOL]],
], $modernHeaders);
check($discover['result']['supportedVersions'][0] === RANDOM_TOOLS_MODERN_PROTOCOL, 'modern discovery advertises current protocol');
check(isset($discover['result']['_meta']['io.modelcontextprotocol/serverInfo']), 'modern response includes server identity');
check($discover['result']['resultType'] === 'complete', 'modern response carries the required result type');

$badHeaders = dispatchJsonRpc([
    'jsonrpc' => '2.0',
    'id' => 2,
    'method' => 'tools/list',
    'params' => ['_meta' => ['io.modelcontextprotocol/protocolVersion' => RANDOM_TOOLS_MODERN_PROTOCOL]],
], ['mcp-protocol-version' => RANDOM_TOOLS_MODERN_PROTOCOL, 'mcp-method' => 'tools/call']);
check($badHeaders['error']['code'] === -32020, 'mismatched modern header is rejected');

$unknownVersion = dispatchJsonRpc([
    'jsonrpc' => '2.0',
    'id' => 20,
    'method' => 'tools/list',
    'params' => ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2099-01-01']],
], ['mcp-protocol-version' => '2099-01-01', 'mcp-method' => 'tools/list']);
check($unknownVersion['error']['code'] === -32022, 'unknown protocol version is rejected');

$legacy = dispatchJsonRpc([
    'jsonrpc' => '2.0',
    'id' => 3,
    'method' => 'initialize',
    'params' => ['protocolVersion' => RANDOM_TOOLS_LEGACY_PROTOCOL, 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1']],
]);
check($legacy['result']['protocolVersion'] === RANDOM_TOOLS_LEGACY_PROTOCOL, 'legacy handshake succeeds');

$invalidTool = dispatchJsonRpc([
    'jsonrpc' => '2.0',
    'id' => 4,
    'method' => 'tools/call',
    'params' => ['name' => 'get4chanCatalog', 'arguments' => ['board' => '../g']],
]);
check($invalidTool['result']['isError'] === true, 'tool validation is returned as a tool error');

require_once __DIR__ . '/../tools/4chan/common.php';
check(clean4chanText('<b>Hello</b><br>world') === "Hello\nworld", '4chan HTML is normalized');

fwrite(STDOUT, "OK: {$tests} checks passed." . PHP_EOL);
