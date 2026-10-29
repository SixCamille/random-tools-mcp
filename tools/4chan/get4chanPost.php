<?php

declare(strict_types=1);

require __DIR__ . '/common.php';

try {
    $input = readToolInput();
    $board = $input['board'] ?? '';
    $threadId = $input['threadId'] ?? 0;
    $limit = $input['limit'] ?? 50;
    if (!is_string($board) || preg_match('/^[a-z0-9]{1,12}$/D', $board) !== 1) {
        throw new InvalidArgumentException('board has an invalid format.');
    }
    if (!is_int($threadId) || $threadId < 1) {
        throw new InvalidArgumentException('threadId must be a positive integer.');
    }
    if (!is_int($limit) || $limit < 1 || $limit > 100) {
        throw new InvalidArgumentException('limit must be an integer between 1 and 100.');
    }

    $thread = fetch4chanJson("https://a.4cdn.org/{$board}/thread/{$threadId}.json");
    $posts = [];
    foreach (array_slice($thread['posts'] ?? [], 0, $limit) as $post) {
        $posts[] = array_filter([
            'postId' => $post['no'] ?? null,
            'replyTo' => $post['resto'] ?? 0,
            'subject' => clean4chanText($post['sub'] ?? '', 180),
            'comment' => clean4chanText($post['com'] ?? '', 1000),
            'author' => clean4chanText($post['name'] ?? '', 80),
            'createdAt' => isset($post['time']) ? gmdate(DATE_ATOM, (int) $post['time']) : null,
            'filename' => clean4chanText($post['filename'] ?? '', 160),
            'fileExtension' => $post['ext'] ?? null,
            'fileSize' => $post['fsize'] ?? null,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');
    }

    emitToolResult([
        'board' => $board,
        'threadId' => $threadId,
        'totalPosts' => count($thread['posts'] ?? []),
        'returned' => count($posts),
        'truncated' => count($thread['posts'] ?? []) > count($posts),
        'posts' => $posts,
    ]);
} catch (Throwable $error) {
    failTool($error);
}
