<?php

namespace Modules\Library\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Library\Support\SecretBox;
use Throwable;

final class AiConfig
{
    public const STAGES = ['correct', 'rewrite', 'organize', 'embed'];

    /** @var array<string, array<string,mixed>>|null */
    private ?array $rows = null;

    /** @return array<string, array<string,mixed>> */
    public function all(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        $rows = [];
        $defaults = (array) config('library.ai.stages', []);

        foreach (self::STAGES as $stage) {
            $rows[$stage] = [
                'stage' => $stage,
                'base_url' => (string) config('library.ai.base_url', ''),
                'model' => $stage === 'embed' ? 'ollama/bge-m3' : '',
                'api_key' => null,
                'options' => (array) ($defaults[$stage] ?? []),
                'is_active' => true,
            ];
        }

        if (Schema::hasTable('library_ai_configs')) {
            foreach (DB::table('library_ai_configs')->get() as $row) {
                $stage = (string) $row->stage;
                if (! isset($rows[$stage])) {
                    continue;
                }
                $rows[$stage]['base_url'] = (string) ($row->base_url ?: $rows[$stage]['base_url']);
                $rows[$stage]['model'] = (string) ($row->model ?: $rows[$stage]['model']);
                $rows[$stage]['api_key'] = SecretBox::open($row->api_key);
                $rows[$stage]['is_active'] = (bool) $row->is_active;
                $options = is_string($row->options) ? json_decode($row->options, true) : $row->options;
                if (is_array($options) && $options !== []) {
                    $rows[$stage]['options'] = array_replace($rows[$stage]['options'], $options);
                }
            }
        }

        return $this->rows = $rows;
    }

    /** @return array<string,mixed> */
    public function get(string $stage): array
    {
        return $this->all()[$stage] ?? $this->all()['rewrite'];
    }

    /** @param array<string,mixed> $data */
    public function save(string $stage, array $data): void
    {
        if (! in_array($stage, self::STAGES, true)) {
            return;
        }

        $values = [
            'base_url' => trim((string) ($data['base_url'] ?? '')) ?: null,
            'model' => trim((string) ($data['model'] ?? '')) ?: null,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'updated_at' => now(),
        ];

        $existing = DB::table('library_ai_configs')->where('stage', $stage)->first();
        $currentOptions = $existing !== null && is_string($existing->options)
            ? (json_decode($existing->options, true) ?: [])
            : [];

        $options = [];
        foreach (['temperature', 'max_tokens', 'timeout'] as $key) {
            if (isset($data['options'][$key]) && $data['options'][$key] !== '') {
                $options[$key] = $key === 'temperature'
                    ? (float) $data['options'][$key]
                    : (int) $data['options'][$key];
            }
        }
        $effort = (string) ($data['options']['reasoning_effort'] ?? '');
        if (in_array($effort, ['none', 'low', 'medium', 'high'], true)) {
            $options['reasoning_effort'] = $effort;
        }

        // Keep options that the current form does not send (e.g. reasoning_effort
        // after upgrading) instead of wiping them.
        $options = array_replace($currentOptions, $options);
        if ($options !== []) {
            $values['options'] = json_encode($options, JSON_UNESCAPED_UNICODE);
        }

        $key = trim((string) ($data['api_key'] ?? ''));
        if ($key !== '') {
            $values['api_key'] = SecretBox::seal($key);
        } elseif (! empty($data['clear_key'])) {
            $values['api_key'] = null;
        }

        if ($existing === null) {
            DB::table('library_ai_configs')->insert($values + [
                'stage' => $stage,
                'created_at' => now(),
            ]);
        } else {
            DB::table('library_ai_configs')->where('id', $existing->id)->update($values);
        }

        $this->rows = null;
    }

    /** @return array{ok:bool, message:string} */
    public function test(string $stage): array
    {
        try {
            $client = LlmClient::fromConfig($this->get($stage));

            if ($stage === 'embed') {
                $vector = $client->embedOne('اختبار التضمين');
                $dims = count($vector);

                return ['ok' => true, 'message' => sprintf('Embeddings OK (%d dims, %s).', $dims, $client->model())];
            }

            $text = $client->chat([
                ['role' => 'system', 'content' => 'Reply with the single word: OK'],
                ['role' => 'user', 'content' => 'ping'],
            ], [
                'max_tokens' => 512,
                'reasoning_effort' => $this->get($stage)['options']['reasoning_effort'] ?? null,
            ]);

            return ['ok' => true, 'message' => sprintf('Chat OK (%s): %s', $client->model(), mb_substr(trim($text), 0, 60))];
        } catch (Throwable $exception) {
            return ['ok' => false, 'message' => $exception->getMessage()];
        }
    }
}
