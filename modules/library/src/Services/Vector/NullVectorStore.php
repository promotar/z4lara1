<?php

namespace Modules\Library\Services\Vector;

final class NullVectorStore implements VectorStore
{
    public function upsert(string $collection, array $items): void
    {
        // Vectors are kept in MySQL only until a bridge is configured.
    }

    public function deleteLesson(string $collection, int $lessonId): void
    {
        //
    }

    public function search(string $collection, array $embedding, int $limit = 8, array $filter = []): array
    {
        return [];
    }

    public function health(): array
    {
        return ['ok' => false, 'message' => 'No vector store is configured.'];
    }
}
