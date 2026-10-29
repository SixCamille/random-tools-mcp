<?php

declare(strict_types=1);

require __DIR__ . '/common.php';

try {
    $input = readToolInput();
    $board = $input['board'] ?? '';
    $limit = $input['limit'] ?? 20;
    $query = trim($input['query'] ?? '');
    if (!is_string($board) || preg_match('/^[a-z0-9]{1,12}$/D', $board) !== 1) {
        throw new InvalidArgumentException('board has an invalid format.');
    }
    if (!is_int($limit) || $limit < 1 || $limit > 50) {
        throw new InvalidArgumentException('limit must be an integer between 1 and 50.');
    }
    if (!is_string($query) || mb_strlen($query) > 120) {
        throw new InvalidArgumentException('query must be a string of at most 120 characters.');
    }

    $catalog = fetch4chanJson("https://a.4cdn.org/{$board}/catalog.json");
    $threads = [];
    foreach ($catalog as $page) {
        foreach (($page['threads'] ?? []) as $thread) {
            $subject = clean4chanText($thread['sub'] ?? '', 180);
            $comment = clean4chanText($thread['com'] ?? '', 500);
            if ($query !== '' && stripos($subject . "\n" . $comment, $query) === false) {
                continue;
            }
            $threads[] = array_filter([
                'threadId' => $thread['no'] ?? null,
                'subject' => $subject,
                'comment' => $comment,
                'author' => clean4chanText($thread['name'] ?? '', 80),
                'createdAt' => isset($thread['time']) ? gmdate(DATE_ATOM, (int) $thread['time']) : null,
                'replies' => $thread['replies'] ?? 0,
                'images' => $thread['images'] ?? 0,
                'lastModified' => isset($thread['last_modified']) ? gmdate(DATE_ATOM, (int) $thread['last_modified']) : null,
            ], static fn (mixed $value): bool => $value !== null && $value !== '');
            if (count($threads) >= $limit) {
                break 2;
            }
        }
    }

    emitToolResult([
        'board' => $board,
        'query' => $query === '' ? null : $query,
        'returned' => count($threads),
        'threads' => $threads,
    ]);
} catch (Throwable $error) {
    failTool($error);
}
