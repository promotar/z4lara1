<?php

namespace Modules\Library\Services;

use Illuminate\Support\Facades\DB;
use Modules\Library\Services\Vector\NullVectorStore;
use Modules\Library\Services\Vector\VectorStoreFactory;

/**
 * Builds the retrieval index for one lesson: chunks in MySQL + vectors in the
 * pgvector bridge. Safe to re-run; it replaces the lesson's chunks first.
 */
final class LessonIndexer
{
    public function __construct(
        private readonly AiConfig $ai,
        private readonly Chunker $chunker,
        private readonly VectorStoreFactory $vectors,
    ) {}

    public function index(object $lesson): void
    {
        $chapter = DB::table('library_chapters')->where('id', $lesson->chapter_id)->first();
        $book = $chapter !== null ? DB::table('library_books')->where('id', $chapter->book_id)->first() : null;

        if ($chapter === null || $book === null) {
            return;
        }

        $metaRow = DB::table('library_lesson_meta')->where('lesson_id', $lesson->id)->first();
        $meta = $metaRow !== null ? json_decode((string) $metaRow->metadata, true) : [];
        $meta = is_array($meta) ? $meta : [];

        $vectorConfig = (array) config('library.vector', []);
        $chunks = $this->chunker->splitHtml(
            (string) $lesson->content,
            (int) ($vectorConfig['chunk_chars'] ?? 1200),
            (int) ($vectorConfig['chunk_overlap'] ?? 150),
        );

        DB::table('library_chunks')->where('lesson_id', $lesson->id)->delete();

        if ($chunks === []) {
            return;
        }

        $rows = [];
        $now = now();
        foreach ($chunks as $index => $content) {
            $rows[] = [
                'lesson_id' => (int) $lesson->id,
                'locale' => (string) $lesson->locale,
                'chunk_index' => $index,
                'content' => $content,
                'chars' => mb_strlen($content),
                'hash' => hash('sha256', $content),
                'embedded' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('library_chunks')->insert($rows);

        $store = $this->vectors->make();
        if ($store instanceof NullVectorStore) {
            return;
        }

        $collection = $this->vectors->collection();
        $store->deleteLesson($collection, (int) $lesson->id);

        $embedConfig = $this->ai->get('embed');
        $embedder = LlmClient::fromConfig($embedConfig);
        $model = (string) ($embedConfig['model'] ?? '');
        $batchSize = max(1, (int) ($vectorConfig['batch'] ?? 16));

        $audience = $meta['audience'] ?? [];
        $audience = is_array($audience) ? array_values(array_map('strval', $audience)) : [];
        $url = url('/library/'.$book->slug.'/'.$chapter->slug.'/'.$lesson->slug);

        foreach (array_chunk($rows, $batchSize, true) as $batch) {
            $texts = array_map(static fn (array $row): string => (string) $row['content'], $batch);
            $vectors = $embedder->embed($texts);

            $items = [];
            foreach (array_values($batch) as $position => $row) {
                $vector = $vectors[$position] ?? null;
                if ($vector === null) {
                    continue;
                }

                $items[] = [
                    'id' => $lesson->id.'-'.$row['chunk_index'],
                    'content' => $row['content'],
                    'embedding' => $vector,
                    'metadata' => [
                        'lesson_id' => (int) $lesson->id,
                        'lesson_slug' => (string) $lesson->slug,
                        'lesson_title' => (string) $lesson->title,
                        'book_id' => (int) $book->id,
                        'book_slug' => (string) $book->slug,
                        'chapter_id' => (int) $chapter->id,
                        'chapter_slug' => (string) $chapter->slug,
                        'locale' => (string) $lesson->locale,
                        'audience' => $audience,
                        'level' => (string) ($meta['level'] ?? ''),
                        'topics' => $meta['topics'] ?? [],
                        'chunk_index' => (int) $row['chunk_index'],
                        'url' => $url,
                    ],
                ];
            }

            if ($items !== []) {
                $store->upsert($collection, $items);
            }
        }

        DB::table('library_chunks')
            ->where('lesson_id', $lesson->id)
            ->update([
                'embedded' => true,
                'embedding_model' => mb_substr($model, 0, 160),
                'embedded_at' => now(),
                'updated_at' => now(),
            ]);
    }
}
