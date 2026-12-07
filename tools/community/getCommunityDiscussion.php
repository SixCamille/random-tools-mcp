<?php

declare(strict_types=1);

require __DIR__ . '/common.php';

try {
    $input = readToolInput();
    $section = $input['section'] ?? '';
    $discussionId = $input['discussionId'] ?? 0;
    $limit = $input['limit'] ?? 50;
    if (!is_string($section) || preg_match('/^[a-z0-9]{1,12}$/D', $section) !== 1) {
        throw new InvalidArgumentException('section has an invalid format.');
    }
    if (!is_int($discussionId) || $discussionId < 1) {
        throw new InvalidArgumentException('discussionId must be a positive integer.');
    }
    if (!is_int($limit) || $limit < 1 || $limit > 100) {
        throw new InvalidArgumentException('limit must be an integer between 1 and 100.');
    }

    $thread = fetchCommunityJson("https://a.4cdn.org/{$section}/thread/{$discussionId}.json");
    $messages = [];
    foreach (array_slice($thread['posts'] ?? [], 0, $limit) as $post) {
        $messages[] = array_filter([
            'messageId' => $post['no'] ?? null,
            'replyTo' => $post['resto'] ?? 0,
            'subject' => cleanCommunityText($post['sub'] ?? '', 180),
            'comment' => cleanCommunityText($post['com'] ?? '', 1000),
            'author' => cleanCommunityText($post['name'] ?? '', 80),
            'createdAt' => isset($post['time']) ? gmdate(DATE_ATOM, (int) $post['time']) : null,
            'filename' => cleanCommunityText($post['filename'] ?? '', 160),
            'fileExtension' => $post['ext'] ?? null,
            'fileSize' => $post['fsize'] ?? null,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');
    }

    emitToolResult([
        'section' => $section,
        'discussionId' => $discussionId,
        'totalMessages' => count($thread['posts'] ?? []),
        'returned' => count($messages),
        'truncated' => count($thread['posts'] ?? []) > count($messages),
        'messages' => $messages,
    ]);
} catch (Throwable $error) {
    failTool($error);
}
