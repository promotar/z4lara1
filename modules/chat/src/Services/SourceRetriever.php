<?php

namespace Modules\Chat\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Chat\Support\TextNormalizer;
use Throwable;

final class SourceRetriever
{
    public function __construct(private readonly TextNormalizer $normalizer) {}

    /**
     * @param  array<string,mixed>  $settings
     * @return list<array<string,mixed>>
     */
    public function retrieve(string $question, array $settings): array
    {
        $topK = max(1, min(20, (int) ($settings['retrieval_top_k'] ?? 6)));
        $minSimilarity = max(0.0, min(1.0, (float) ($settings['min_similarity'] ?? 0.2)));

        $rows = DB::table('chat_sources as s')
            ->join('chat_source_chunks as c', 'c.source_id', '=', 's.id')
            ->where('s.enabled', true)
            ->orderBy('c.id')
            ->limit((int) config('chat.sources.max_chunks', 8000))
            ->get([
                's.id as source_id',
                's.title as source_title',
                's.url as source_url',
                's.type as source_type',
                'c.id as chunk_id',
                'c.content',
                'c.embedding',
            ]);

        if ($rows->isEmpty()) {
            return [];
        }

        $model = trim((string) ($settings['embedding_model'] ?? ''));
        $embedding = EmbeddingClient::make($settings);
        $questionVector = [];

        if ($embedding !== null && $model !== '') {
            try {
                $questionVector = $embedding->embed([$question], $model)[0] ?? [];
            } catch (Throwable $exception) {
                Log::warning('Chat query embedding failed; using keywords.', ['error' => $exception->getMessage()]);
            }
        }

        if ($questionVector !== []) {
            $vectorStore = ChatVectorStore::fromSettings(app(\Modules\Chat\Support\ChatSettings::class));

            if ($vectorStore !== null) {
                try {
                    $mapped = [];

                    foreach ($vectorStore->search($questionVector, $topK) as $result) {
                        $meta = is_array($result['metadata'] ?? null) ? $result['metadata'] : [];
                        $score = (float) ($result['similarity'] ?? 0);

                        if ($score < $minSimilarity) {
                            continue;
                        }

                        $mapped[] = [
                            'source_id' => (int) ($meta['source_id'] ?? 0),
                            'title' => (string) ($meta['title'] ?? ''),
                            'url' => $meta['url'] ?? null,
                            'type' => (string) ($meta['origin'] ?? 'vector'),
                            'content' => (string) ($result['content'] ?? ''),
                            'score' => $score,
                        ];
                    }

                    if ($mapped !== []) {
                        usort($mapped, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

                        return array_slice($mapped, 0, $topK);
                    }
                } catch (Throwable $exception) {
                    Log::warning('Chat vector search failed; using local search.', ['error' => $exception->getMessage()]);
                }
            }

            $semantic = [];

            foreach ($rows as $row) {
                $stored = trim((string) ($row->embedding ?? ''));
                if ($stored === '') {
                    continue;
                }

                $vector = json_decode($stored, true);
                if (! is_array($vector) || $vector === [] || count($vector) !== count($questionVector)) {
                    continue;
                }

                $score = $this->cosine($questionVector, $vector);
                if ($score >= $minSimilarity) {
                    $semantic[] = $this->item($row, $score);
                }
            }

            if ($semantic !== []) {
                usort($semantic, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

                return array_slice($semantic, 0, $topK);
            }
        }

        return $this->keyword($question, $rows, $topK);
    }

    /**
     * Newest visible sources, ordered by publish date. Used for "latest ..."
     * and "list all ..." requests where semantic search is the wrong tool.
     *
     * @return list<array<string,mixed>>
     */
    public function latest(string $origin, ?string $locale, int $limit = 40): array
    {
        $limit = max(1, min(80, $limit));

        $build = function (bool $withLocale) use ($origin, $locale, $limit) {
            $query = DB::table('chat_sources')
                ->where('enabled', true)
                ->whereNotNull('source_date')
                ->whereIn('origin', ['blog', 'lms', 'page', 'product', 'artwork'])
                ->orderByDesc('source_date')
                ->orderByDesc('id');

            if ($origin !== '' && $origin !== 'all') {
                $query->where('origin', $origin);
            }

            if ($withLocale && $locale !== null && $locale !== '') {
                $query->where('locale', $locale);
            }

            return $query->limit($limit * 3)->get([
                'id',
                'title',
                'url',
                'type',
                'origin',
                'origin_id',
                'locale',
                'content',
                'source_date',
            ]);
        };

        $rows = $build(true);

        if ($rows->isEmpty() && $locale !== null && $locale !== '') {
            $rows = $build(false);
        }

        $items = [];
        $usedOrigin = [];

        foreach ($rows as $row) {
            $title = trim((string) $row->title);

            if (class_exists(\Normalizer::class)) {
                $normalizedTitle = \Normalizer::normalize($title, \Normalizer::FORM_KC);
                if (is_string($normalizedTitle) && $normalizedTitle !== '') {
                    $title = $normalizedTitle;
                }
            }

            if ($title === '' || preg_match('/\b(test|demo)\b|ديمو|تجريب/iu', $title) === 1) {
                continue;
            }

            // Listing content shows courses/pages themselves, not lessons.
            if (str_starts_with((string) $row->origin_id, 'lms-lesson:')) {
                continue;
            }

            // One entry per content record; translations must not repeat.
            $key = (string) $row->origin.'|'.((string) $row->origin_id !== '' ? (string) $row->origin_id : preg_replace('/\?lang=[a-z-]+$/i', '', (string) $row->url));
            if (isset($usedOrigin[$key])) {
                continue;
            }
            $usedOrigin[$key] = true;

            $items[] = [
                'source_id' => (int) $row->id,
                'title' => $title,
                'url' => $row->url !== null ? (string) $row->url : null,
                'type' => (string) $row->origin,
                'content' => mb_substr(trim((string) $row->content), 0, 400),
                'date' => $row->source_date !== null ? (string) $row->source_date : null,
            ];

            if (count($items) >= $limit) {
                break;
            }
        }

        return $items;
    }

    /**
     * @param  \Illuminate\Support\Collection<int,object>  $rows
     * @return list<array<string,mixed>>
     */
    private function keyword(string $question, $rows, int $topK): array
    {
        $tokens = $this->normalizer->tokens($question);
        if ($tokens === []) {
            return [];
        }

        $scored = [];

        foreach ($rows as $row) {
            $haystack = $this->normalizer->normalize((string) $row->content);
            $title = $this->normalizer->normalize((string) $row->source_title);
            $score = 0.0;

            foreach ($tokens as $token) {
                $count = substr_count($haystack, $token);
                if ($count > 0) {
                    $score += 1 + log($count + 1);
                }
                if (str_contains($title, $token)) {
                    $score += 2;
                }
            }

            if ($score > 0) {
                $scored[] = $this->item($row, $score);
            }
        }

        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_slice($scored, 0, $topK);
    }

    /** @return array<string,mixed> */
    private function item(object $row, float $score): array
    {
        return [
            'source_id' => (int) $row->source_id,
            'title' => (string) $row->source_title,
            'url' => $row->source_url !== null ? (string) $row->source_url : null,
            'type' => (string) $row->source_type,
            'content' => (string) $row->content,
            'score' => $score,
        ];
    }

    /** @param list<float> $a @param list<float> $b */
    private function cosine(array $a, array $b): float
    {
        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;
        $length = min(count($a), count($b));

        for ($i = 0; $i < $length; $i++) {
            $dot += $a[$i] * $b[$i];
            $normA += $a[$i] * $a[$i];
            $normB += $b[$i] * $b[$i];
        }

        if ($normA <= 0.0 || $normB <= 0.0) {
            return 0.0;
        }

        return $dot / (sqrt($normA) * sqrt($normB));
    }
}
