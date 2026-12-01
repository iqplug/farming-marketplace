<?php

namespace IqpBox\Repositories;

final class BlogRepository
{
    /** @return list<array> published posts, newest first */
    public function listPublished(int $limit = 50): array
    {
        try {
            return \DB::fetchAll(
                'SELECT id, slug, title, excerpt, category, published_at FROM blog_posts
                 WHERE status = "published" AND published_at <= NOW()
                 ORDER BY published_at DESC, id DESC LIMIT ' . max(1, min(200, $limit))
            );
        } catch (\Throwable) {
            return [];
        }
    }

    public function findPublished(string $slug): ?array
    {
        try {
            $row = \DB::fetch(
                'SELECT id, slug, title, excerpt, body, category, published_at, updated_at FROM blog_posts
                 WHERE slug = ? AND status = "published" AND published_at <= NOW()',
                [$slug]
            );
            return $row ?: null;
        } catch (\Throwable) {
            return null;
        }
    }
}
