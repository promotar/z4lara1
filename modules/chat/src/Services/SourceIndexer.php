<?php

namespace Modules\Chat\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Chat\Support\ChatSettings;
use Modules\Chat\Support\TextChunker;
use Throwable;

final class SourceIndexer
{
    public function __construct(private readonly TextChunker $chunker) {}

    /** @return array{chunks:int,embedded:int} */
    public function index(object $source): array
    {
        DB::table('chat_source_chunks')->where('source_id', $source->id)->delete();

        $text = trim((string) ($source->content ?? ''));
        $text = mb_substr($text, 0, 500000);

        if ($text === '') {
            return ['chunks' => 0, 'embedded' => 0];
        }

        $chunks = $this->chunker->split(
            $text,
            (int) config('chat.sources.chunk_chars', 1200),
            (int) config('chat.sources.chunk_overlap', 150),
        );

        if ($chunks === []) {
            return ['chunks' => 0, 'embedded' => 0];
        }

        $now = now();
        $rows = [];
        foreach ($chunks as $index => $content) {
            $rows[] = [
                'source_id' => (int) $source->id,
                'chunk_index' => $index,
                'content' => $content,
                'chars' => mb_strlen($content),
                'hash' => hash('sha256', $content),
                'embedded' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('chat_source_chunks')->insert($rows);

        $settings = app(ChatSettings::class)->current();
        $model = trim((string) ($settings['embedding_model'] ?? ''));
        $client = EmbeddingClient::make($settings);

        if ($model === '' || $client === null) {
            return ['chunks' => count($rows), 'embedded' => 0];
        }

        $vectorStore = ChatVectorStore::fromSettings(app(ChatSettings::class));

        if ($vectorStore !== null) {
            try {
                $vectorStore->deleteSource((int) $source->id);
            } catch (Throwable $exception) {
                Log::warning('Chat vector delete failed.', ['source' => $source->id, 'error' => $exception->getMessage()]);
            }
        }

        $stored = DB::table('chat_source_chunks')->where('source_id', $source->id)->orderBy('chunk_index')->get();
        $embedded = 0;

        foreach ($stored->chunk(16) as $batch) {
            try {
                $texts = $batch->pluck('content')->map(static fn ($value): string => (string) $value)->values()->all();
                $vectors = $client->embed($texts, $model);
                $items = [];

                foreach ($batch->values() as $position => $row) {
                    $vector = $vectors[$position] ?? null;
                    if ($vector === null) {
                        continue;
                    }

                    DB::table('chat_source_chunks')->where('id', $row->id)->update([
                        'embedding' => json_encode($vector),
                        'embedded' => true,
                        'embedding_model' => mb_substr($model, 0, 160),
                        'updated_at' => now(),
                    ]);
                    $embedded++;

                    $items[] = [
                        'id' => 'chat-'.$source->id.'-'.$row->chunk_index,
                        'content' => (string) $row->content,
                        'embedding' => $vector,
                        'metadata' => [
                            'source_id' => (int) $source->id,
                            'title' => (string) $source->title,
                            'url' => $source->url,
                            'origin' => (string) ($source->origin ?? 'manual'),
                            'locale' => (string) ($source->locale ?? ''),
                            'chunk_index' => (int) $row->chunk_index,
                        ],
                    ];
                }

                if ($vectorStore !== null && $items !== []) {
                    try {
                        $vectorStore->upsert($items);
                    } catch (Throwable $exception) {
                        Log::warning('Chat vector upsert failed.', ['source' => $source->id, 'error' => $exception->getMessage()]);
                    }
                }
            } catch (Throwable $exception) {
                Log::warning('Chat source embedding failed.', ['source' => $source->id, 'error' => $exception->getMessage()]);
                break;
            }
        }

        return ['chunks' => count($rows), 'embedded' => $embedded];
    }
}
