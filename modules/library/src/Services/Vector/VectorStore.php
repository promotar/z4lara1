<?php

namespace Modules\Library\Services\Vector;

interface VectorStore
{
    /**
     * @param  list<array{id:string,content:string,metadata:array<string,mixed>,embedding:list<float>}>  $items
     */
    public function upsert(string $collection, array $items): void;

    public function deleteLesson(string $collection, int $lessonId): void;

    /**
     * @param  list<float>  $embedding
     * @param  array<string,mixed>  $filter
     * @return list<array<string,mixed>>
     */
    public function search(string $collection, array $embedding, int $limit = 8, array $filter = []): array;

    /** @return array{ok:bool,message:string} */
    public function health(): array;
}
