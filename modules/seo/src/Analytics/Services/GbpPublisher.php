<?php

namespace Modules\Seo\Analytics\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Seo\Analytics\Support\GbpSettings;
use RuntimeException;
use Throwable;

final class GbpPublisher
{
    public function __construct(
        private readonly GbpSettings $settings,
        private readonly GoogleBusinessService $google,
        private readonly GbpContentBuilder $builder,
    ) {
    }

    /**
     * Publish one blog post or product to every active linked Google Business location.
     *
     * @return array{title:string,published:int,failed:int,total:int,locations:array<int,array<string,mixed>>,errors:array<int,string>}
     */
    public function publish(string $contentType, int $contentId, string $trigger = 'manual', ?int $userId = null): array
    {
        $contentType = in_array($contentType, ['post', 'product'], true) ? $contentType : 'post';
        $content = $this->builder->build($contentType, $contentId);
        if ($content === null) {
            throw new RuntimeException(__('analytics::admin.gbp_content_not_found'));
        }

        $locations = $this->settings->activeLocations();
        if ($locations === []) {
            throw new RuntimeException(__('analytics::admin.gbp_no_locations'));
        }

        $results = [];
        $errors = [];
        $published = 0;
        $failed = 0;

        foreach ($locations as $location) {
            $locationName = $location['location_name'];
            $locationTitle = $location['title'] ?: $locationName;
            $base = [
                'content_type' => $contentType,
                'content_id' => $contentId,
                'location_name' => mb_substr($locationName, 0, 191, 'UTF-8'),
                'location_title' => mb_substr($locationTitle, 0, 255, 'UTF-8'),
                'title' => mb_substr($content['title'], 0, 255, 'UTF-8'),
                'url' => mb_substr($content['url'], 0, 2048, 'UTF-8'),
                'image_url' => $content['image_url'],
                'summary' => $content['summary'],
                'trigger_type' => $trigger,
                'created_by' => $userId,
            ];

            try {
                $response = $this->google->publishLocalPost(
                    $locationName,
                    $content['summary'],
                    $content['image_url'],
                    $content['url'],
                    $content['language_code'],
                );
                $googlePostName = isset($response['name']) && is_string($response['name']) ? $response['name'] : null;
                $publicationId = $this->log(array_merge($base, [
                    'google_post_name' => $googlePostName !== null ? mb_substr($googlePostName, 0, 255, 'UTF-8') : null,
                    'status' => 'published',
                    'error' => null,
                    'published_at' => now(),
                ]));
                $published++;
                $results[] = [
                    'location_name' => $locationName,
                    'location_title' => $locationTitle,
                    'status' => 'published',
                    'google_post_name' => $googlePostName,
                    'publication_id' => $publicationId,
                ];
            } catch (Throwable $e) {
                $this->log(array_merge($base, [
                    'google_post_name' => null,
                    'status' => 'failed',
                    'error' => mb_substr($e->getMessage(), 0, 2000, 'UTF-8'),
                    'published_at' => null,
                ]));
                $failed++;
                $message = $locationTitle.': '.$e->getMessage();
                $errors[] = $message;
                $results[] = [
                    'location_name' => $locationName,
                    'location_title' => $locationTitle,
                    'status' => 'failed',
                    'google_post_name' => null,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return [
            'title' => $content['title'],
            'published' => $published,
            'failed' => $failed,
            'total' => count($locations),
            'locations' => $results,
            'errors' => $errors,
        ];
    }

    public function autoPublishPostById(int $postId): void
    {
        try {
            $settings = $this->settings->current(true);
            if (empty($settings['enabled']) || empty($settings['auto_publish_articles']) || ! $this->settings->isConfigured()) {
                return;
            }
            if ($this->alreadyPublished('post', $postId)) {
                return;
            }
            $post = DB::table('blog_posts')->where('id', $postId)->first(['status', 'visibility']);
            if ($post === null || (string) $post->status !== 'published') {
                return;
            }
            if (isset($post->visibility) && $post->visibility !== null && ! in_array((string) $post->visibility, ['public', ''], true)) {
                return;
            }
            $this->publish('post', $postId, 'auto');
        } catch (Throwable) {
            // Never break blog publishing when the external API is unavailable.
        }
    }

    /**
     * Schedule automatic publishing after the current request finishes so saving
     * a blog post is never blocked by Google's API latency.
     */
    public function queueAutoPublishPost(int $postId): void
    {
        $settings = $this->settings->current(true);
        if (empty($settings['enabled']) || empty($settings['auto_publish_articles']) || ! $this->settings->isConfigured()) {
            return;
        }
        if ($this->alreadyPublished('post', $postId)) {
            return;
        }
        app()->terminating(function () use ($postId): void {
            $this->autoPublishPostById($postId);
        });
    }

    public function alreadyPublished(string $contentType, int $contentId): bool
    {
        if (! Schema::hasTable('analytics_gbp_publications')) {
            return false;
        }

        return DB::table('analytics_gbp_publications')
            ->where('content_type', $contentType)
            ->where('content_id', $contentId)
            ->where('status', 'published')
            ->exists();
    }

    /** @param array<string, mixed> $row */
    private function log(array $row): int
    {
        if (! Schema::hasTable('analytics_gbp_publications')) {
            return 0;
        }
        $row['created_at'] = now();
        $row['updated_at'] = now();

        return (int) DB::table('analytics_gbp_publications')->insertGetId($row);
    }
}
