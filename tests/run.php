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
check(array_keys($registry) === [
    'getCommunityCatalog',
    'getCommunityDiscussion',
    'getTiaCrm',
    'getTiaDossier',
    'getTiaIndex',
    'getTiaKitPiece',
    'getTiaModule',
    'getTiaModules',
    'getTiaPlanning',
    'getTiaSessions',
    'get_rules',
    'listImages',
    'uploadImage',
], 'registry order is deterministic');
$originalToken = getenv('RANDOM_TOOLS_TOKEN');
$originalAllowUrlToken = getenv('RANDOM_TOOLS_ALLOW_URL_TOKEN');
putenv('RANDOM_TOOLS_TOKEN=');
putenv('RANDOM_TOOLS_ALLOW_URL_TOKEN=0');
$publicTools = publicToolDefinitions($registry);
check(count($publicTools) === 13, 'thirteen tools are public');
$encodedPublicTools = json_encode($publicTools, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
check(!str_contains($encodedPublicTools, '"properties":[]'), 'public tool schemas do not serialize empty properties as arrays');
check($publicTools[10]['annotations']['readOnlyHint'] === true, 'get_rules is read-only');
check($publicTools[12]['annotations']['readOnlyHint'] === false, 'uploadImage is declared mutating');
check($publicTools[0]['title'] === 'Parcourir la communauté', 'tools expose a human-readable title');
check($publicTools[0]['annotations']['openWorldHint'] === true, 'community tools declare open-world access');
check($publicTools[0]['securitySchemes'] === [['type' => 'noauth']], 'anonymous tools declare noauth');
check($publicTools[0]['_meta']['securitySchemes'] === $publicTools[0]['securitySchemes'], 'security schemes include the compatibility mirror');
putenv('RANDOM_TOOLS_TOKEN=test-token');
check(!isset(publicToolDefinitions($registry)[0]['securitySchemes']), 'token-protected tools do not claim anonymous access');
putenv('RANDOM_TOOLS_ALLOW_URL_TOKEN=1');
check(publicToolDefinitions($registry)[0]['securitySchemes'] === [['type' => 'noauth']], 'URL-token tools declare client-side noauth');
putenv('RANDOM_TOOLS_ALLOW_URL_TOKEN=0');
if ($originalToken === false) {
    putenv('RANDOM_TOOLS_TOKEN');
} else {
    putenv('RANDOM_TOOLS_TOKEN=' . $originalToken);
}
if ($originalAllowUrlToken === false) {
    putenv('RANDOM_TOOLS_ALLOW_URL_TOKEN');
} else {
    putenv('RANDOM_TOOLS_ALLOW_URL_TOKEN=' . $originalAllowUrlToken);
}
check(requestHasValidToken([], [], '') === true, 'empty configured token disables authentication');
check(requestHasValidToken(['authorization' => 'Bearer test-token'], [], 'test-token') === true, 'valid bearer token is accepted');
check(requestHasValidToken([], ['token' => 'test-token'], 'test-token', '', true) === true, 'valid query token is accepted when URL auth is enabled');
check(requestHasValidToken([], [], str_repeat('a', 64), str_repeat('a', 64), true) === true, 'valid path token is accepted when URL auth is enabled');
check(requestHasValidToken([], ['token' => 'test-token'], 'test-token') === false, 'URL token is rejected when URL auth is disabled');
check(requestHasValidToken([], ['token' => ['test-token']], 'test-token', '', true) === false, 'non-string URL token is rejected');
check(requestHasValidToken([], ['token' => 'wrong-token'], 'test-token', '', true) === false, 'invalid URL token is rejected');
check(requestHasValidToken([], [], 'test-token') === false, 'missing token is rejected');
check(tokenFromMcpRequestPath('/' . str_repeat('a', 64) . '/mcp') === str_repeat('a', 64), 'path token is extracted from MCP URL');
check(tokenFromMcpRequestPath('/not-a-token/mcp') === '', 'invalid path token is rejected');

$errors = validateArguments($registry['getCommunityCatalog']['inputSchema'], ['section' => '../g']);
check($errors !== [], 'unsafe community section is rejected');
$errors = validateArguments($registry['getCommunityCatalog']['inputSchema'], ['section' => 'g', 'limit' => 2]);
check($errors === [], 'valid community catalog arguments are accepted');
$errors = validateArguments($registry['getCommunityDiscussion']['inputSchema'], ['section' => 'g', 'discussionId' => 123]);
check($errors === [], 'valid community discussion arguments are accepted');

$validUuid = '123e4567-e89b-42d3-a456-426614174000';
$errors = validateArguments($registry['getTiaDossier']['inputSchema'], ['dossierId' => '../secret']);
check($errors !== [], 'unsafe TIA dossier id is rejected');
$errors = validateArguments($registry['getTiaDossier']['inputSchema'], ['dossierId' => $validUuid]);
check($errors === [], 'valid TIA dossier id is accepted');
$errors = validateArguments($registry['getTiaKitPiece']['inputSchema'], ['piece' => '../../token']);
check($errors !== [], 'unknown TIA kit piece is rejected');
$errors = validateArguments($registry['getTiaModules']['inputSchema'], []);
check($errors === [], 'empty arguments are accepted for a parameterless tool');
$errors = validateArguments($registry['uploadImage']['inputSchema'], ['data' => 'abc']);
check($errors !== [], 'too-short image data is rejected');
$errors = validateArguments($registry['listImages']['inputSchema'], ['limit' => 25]);
check($errors === [], 'valid image list arguments are accepted');
$errors = validateArguments($registry['listImages']['inputSchema'], ['cursor' => '../image.png']);
check($errors !== [], 'unsafe image list cursor is rejected');

foreach ($registry as $name => $definition) {
    if ($name === 'get_rules') {
        continue;
    }
    check(str_contains($definition['description'], "get_rules('{$name}')"), "{$name} requires get_rules");
}

$rules = callRegisteredTool('get_rules', ['toolName' => 'getTiaPlanning'], $registry);
check($rules['isError'] === false, 'get_rules succeeds');
check(str_contains($rules['structuredContent']['rules'], 'Règles des outils TIA'), 'get_rules returns configured Markdown');
$communityRules = callRegisteredTool('get_rules', ['toolName' => 'getCommunityCatalog'], $registry);
$publicCommunityContract = json_encode([
    publicToolDefinitions($registry)[0],
    publicToolDefinitions($registry)[1],
    $communityRules['structuredContent']['rules'] ?? '',
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
check(preg_match('/4chan|4cdn/i', $publicCommunityContract) !== 1, 'public community contract does not reveal the upstream source');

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
    'params' => ['name' => 'getTiaDossier', 'arguments' => ['dossierId' => '../secret']],
]);
check($invalidTool['result']['isError'] === true, 'tool validation is returned as a tool error');

require_once __DIR__ . '/../tools/community/common.php';
check(cleanCommunityText('<b>Hello</b><br>world') === "Hello\nworld", 'community HTML is normalized');

require_once __DIR__ . '/../tools/tia/common.php';
$url = tiaBuildUrl('/planning', ['depuis' => '2026-11-01', 'cursor' => 'a b']);
check($url === TIA_API_BASE . '/planning?depuis=2026-11-01&cursor=a%20b', 'TIA URL is fixed and query values are encoded');
try {
    tiaBuildUrl('/../../admin');
    check(false, 'unsafe TIA path should throw');
} catch (InvalidArgumentException) {
    check(true, 'unsafe TIA path is rejected');
}
$normalized = normalizeTiaValue(['transcript' => str_repeat('x', 21000)]);
check(str_ends_with($normalized['transcript'], '…[tronqué]'), 'long TIA transcript is bounded');
try {
    optionalTiaDate(['depuis' => '2026-02-29'], 'depuis');
    check(false, 'invalid calendar date should throw');
} catch (InvalidArgumentException) {
    check(true, 'invalid TIA calendar date is rejected');
}

require_once __DIR__ . '/../tools/image/common.php';
$onePixelPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);
check(is_string($onePixelPng), 'PNG fixture decodes');
$decodedPng = decodeImageData('data:image/png;base64,' . base64_encode($onePixelPng), 1024);
check(hash_equals(hash('sha256', $onePixelPng), hash('sha256', $decodedPng)), 'image bytes are preserved exactly');
$imageType = detectImageType($decodedPng);
check($imageType['mediaType'] === 'image/png' && $imageType['width'] === 1 && $imageType['height'] === 1, 'PNG signature and dimensions are detected');
try {
    decodeImageData('not-base64!', 1024);
    check(false, 'invalid base64 should throw');
} catch (InvalidArgumentException) {
    check(true, 'invalid base64 is rejected');
}

fwrite(STDOUT, "OK: {$tests} checks passed." . PHP_EOL);
