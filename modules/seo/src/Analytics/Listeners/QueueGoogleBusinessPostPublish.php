<?php

namespace Modules\Seo\Analytics\Listeners;

use Modules\Seo\Analytics\Services\GbpPublisher;

final class QueueGoogleBusinessPostPublish
{
    public function __construct(private readonly GbpPublisher $publisher)
    {
    }

    public function handle(mixed $eventName = null, mixed $payload = null): void
    {
        $model = is_array($payload) ? ($payload[0] ?? null) : $payload;
        if (! is_object($model)) {
            return;
        }
        if (! is_a($model, 'Modules\\Blog\\Models\\Post')) {
            return;
        }
        if (! isset($model->status) || (string) $model->status !== 'published') {
            return;
        }
        if (method_exists($model, 'trashed') && $model->trashed()) {
            return;
        }

        $postId = (int) ($model->getKey() ?? 0);
        if ($postId <= 0) {
            return;
        }

        $isCreated = str_contains((string) $eventName, 'created');
        $becamePublished = ! $isCreated && method_exists($model, 'wasChanged') && $model->wasChanged('status');
        if (! $isCreated && ! $becamePublished) {
            return;
        }

        $this->publisher->queueAutoPublishPost($postId);
    }
}
