<?php

declare(strict_types=1);

require __DIR__ . '/common.php';

try {
    $input = readToolInput();
    $section = $input['section'] ?? '';
    $limit = $input['limit'] ?? 20;
    $query = trim($input['query'] ?? '');
    if (!is_string($section) || preg_match('/^[a-z0-9]{1,12}$/D', $section) !== 1) {
        throw new InvalidArgumentException('section has an invalid format.');
    }
    if (!is_int($limit) || $limit < 1 || $limit > 50) {
        throw new InvalidArgumentException('limit must be an integer between 1 and 50.');
    }
    if (!is_string($query) || mb_strlen($query) > 120) {
        throw new InvalidArgumentException('query must be a string of at most 120 characters.');
    }

    $catalog = fetchCommunityJson("https://a.4cdn.org/{$section}/catalog.json");
    $discussions = [];
    foreach ($catalog as $page) {
        foreach (($page['threads'] ?? []) as $thread) {
            $subject = cleanCommunityText($thread['sub'] ?? '', 180);
            $comment = cleanCommunityText($thread['com'] ?? '', 500);
            if ($query !== '' && stripos($subject . "\n" . $comment, $query) === false) {
                continue;
            }
            $discussions[] = array_filter([
                'discussionId' => $thread['no'] ?? null,
                'subject' => $subject,
                'comment' => $comment,
                'author' => cleanCommunityText($thread['name'] ?? '', 80),
                'createdAt' => isset($thread['time']) ? gmdate(DATE_ATOM, (int) $thread['time']) : null,
                'replies' => $thread['replies'] ?? 0,
                'images' => $thread['images'] ?? 0,
                'lastModified' => isset($thread['last_modified']) ? gmdate(DATE_ATOM, (int) $thread['last_modified']) : null,
            ], static fn (mixed $value): bool => $value !== null && $value !== '');
            if (count($discussions) >= $limit) {
                break 2;
            }
        }
    }

    emitToolResult([
        'section' => $section,
        'query' => $query === '' ? null : $query,
        'returned' => count($discussions),
        'discussions' => $discussions,
    ]);
} catch (Throwable $error) {
    failTool($error);
}
