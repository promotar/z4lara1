<?php

namespace Modules\Chat\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ChatSettings
{
    /** @var array<string,mixed>|null */
    private ?array $cache = null;

    /** @return array<string,mixed> */
    public function current(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $defaults = [
            'enabled' => (bool) config('chat.defaults.enabled', true),
            'chat_name' => null,
            'welcome_message' => null,
            'placeholder' => null,
            'accent_color' => (string) config('chat.defaults.accent_color', '#7c1d1d'),
            'position' => (string) config('chat.defaults.position', 'right'),
            'base_url' => (string) config('chat.api.base_url', ''),
            'api_key' => null,
            'model' => (string) config('chat.defaults.model', 'z4flash'),
            'reasoning_effort' => (string) config('chat.defaults.reasoning_effort', 'none'),
            'max_tokens_per_reply' => (int) config('chat.defaults.max_tokens_per_reply', 512),
            'session_token_limit' => (int) config('chat.defaults.session_token_limit', 20000),
            'temperature' => (float) config('chat.defaults.temperature', 0.7),
            'system_prompt' => null,
            'max_history' => (int) config('chat.defaults.max_history', 12),
            'max_input_chars' => (int) config('chat.defaults.max_input_chars', 2000),
            'rate_limit' => (int) config('chat.defaults.rate_limit', 20),
            'sources_enabled' => false,
            'embedding_model' => (string) config('chat.sources.embedding_model', 'ollama/bge-m3'),
            'retrieval_top_k' => (int) config('chat.sources.top_k', 6),
            'min_similarity' => (float) config('chat.sources.min_similarity', 0.2),
            'tool_mode' => (bool) config('chat.defaults.tool_mode', true),
            'agent_prompt' => null,
            'planner_prompt' => null,
            'max_tool_iterations' => (int) config('chat.defaults.max_tool_iterations', 3),
            'sync_blog' => true,
            'sync_courses' => true,
            'sync_pages' => true,
            'sync_products' => true,
            'sync_artworks' => true,
            'embedding_base_url' => '',
            'embedding_api_key' => null,
            'vector_bridge_url' => '',
            'vector_bridge_token' => null,
            'last_content_sync_at' => null,
            'content_sync_error' => null,
        ];

        if (Schema::hasTable('chat_settings')) {
            $row = DB::table('chat_settings')->where('id', 1)->first();
            if ($row !== null) {
                foreach ((array) $row as $key => $value) {
                    if (array_key_exists($key, $defaults) && $value !== null) {
                        $defaults[$key] = $value;
                    }
                }
            }
        }

        $defaults['enabled'] = (bool) $defaults['enabled'];
        $defaults['sources_enabled'] = (bool) $defaults['sources_enabled'];
        $defaults['tool_mode'] = (bool) $defaults['tool_mode'];
        foreach (['sync_blog', 'sync_courses', 'sync_pages', 'sync_products', 'sync_artworks'] as $flag) {
            $defaults[$flag] = (bool) $defaults[$flag];
        }
        $defaults['api_key'] = SecretBox::open($defaults['api_key']);
        $defaults['embedding_api_key'] = SecretBox::open($defaults['embedding_api_key']);
        $defaults['vector_bridge_token'] = SecretBox::open($defaults['vector_bridge_token']);
        foreach (['max_tokens_per_reply', 'session_token_limit', 'max_history', 'max_input_chars', 'rate_limit', 'retrieval_top_k', 'max_tool_iterations'] as $number) {
            $defaults[$number] = max(0, (int) $defaults[$number]);
        }
        $defaults['temperature'] = max(0.0, min(2.0, (float) $defaults['temperature']));
        $defaults['min_similarity'] = max(0.0, min(1.0, (float) $defaults['min_similarity']));
        $defaults['position'] = in_array($defaults['position'], ['right', 'left'], true) ? $defaults['position'] : 'right';
        $defaults['accent_color'] = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $defaults['accent_color']) === 1
            ? (string) $defaults['accent_color']
            : '#7c1d1d';

        return $this->cache = $defaults;
    }

    /** @param array<string,mixed> $input */
    public function update(array $input): void
    {
        $values = [
            'enabled' => (bool) ($input['enabled'] ?? false),
            'updated_at' => now(),
        ];

        if (array_key_exists('sources_enabled', $input)) {
            $values['sources_enabled'] = (bool) $input['sources_enabled'];
        }

        if (array_key_exists('tool_mode', $input)) {
            $values['tool_mode'] = (bool) $input['tool_mode'];
        }

        foreach (['sync_blog', 'sync_courses', 'sync_pages', 'sync_products', 'sync_artworks'] as $flag) {
            if (array_key_exists($flag, $input)) {
                $values[$flag] = (bool) $input[$flag];
            }
        }

        foreach (['chat_name', 'welcome_message', 'placeholder', 'base_url', 'model', 'system_prompt', 'embedding_model', 'agent_prompt', 'planner_prompt', 'embedding_base_url', 'vector_bridge_url'] as $key) {
            if (array_key_exists($key, $input)) {
                $value = trim((string) $input[$key]);
                $values[$key] = $value === '' ? null : $value;
            }
        }

        if (array_key_exists('accent_color', $input)) {
            $color = trim((string) $input['accent_color']);
            $values['accent_color'] = preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1 ? $color : '#7c1d1d';
        }

        if (array_key_exists('position', $input)) {
            $values['position'] = in_array($input['position'], ['right', 'left'], true) ? (string) $input['position'] : 'right';
        }

        if (array_key_exists('reasoning_effort', $input)) {
            $effort = (string) $input['reasoning_effort'];
            $values['reasoning_effort'] = in_array($effort, ['', 'none', 'low', 'medium', 'high'], true) ? $effort : 'none';
        }

        foreach (['max_tokens_per_reply', 'session_token_limit', 'max_history', 'max_input_chars', 'rate_limit', 'retrieval_top_k', 'max_tool_iterations'] as $key) {
            if (array_key_exists($key, $input)) {
                $values[$key] = max(0, (int) $input[$key]);
            }
        }

        if (array_key_exists('temperature', $input)) {
            $values['temperature'] = max(0.0, min(2.0, (float) $input['temperature']));
        }

        if (array_key_exists('min_similarity', $input)) {
            $values['min_similarity'] = max(0.0, min(1.0, (float) $input['min_similarity']));
        }

        if (array_key_exists('api_key', $input)) {
            $key = trim((string) $input['api_key']);
            if ($key !== '') {
                $values['api_key'] = SecretBox::seal($key);
            } elseif (! empty($input['clear_key'])) {
                $values['api_key'] = null;
            }
        }

        if (array_key_exists('embedding_api_key', $input)) {
            $key = trim((string) $input['embedding_api_key']);
            if ($key !== '') {
                $values['embedding_api_key'] = SecretBox::seal($key);
            } elseif (! empty($input['clear_embedding_key'])) {
                $values['embedding_api_key'] = null;
            }
        }

        if (array_key_exists('vector_bridge_token', $input)) {
            $token = trim((string) $input['vector_bridge_token']);
            if ($token !== '') {
                $values['vector_bridge_token'] = SecretBox::seal($token);
            } elseif (! empty($input['clear_vector_token'])) {
                $values['vector_bridge_token'] = null;
            }
        }

        DB::table('chat_settings')->where('id', 1)->update($values);
        $this->cache = null;
    }

    public function maskedKey(): ?string
    {
        return SecretBox::mask($this->current()['api_key'] ?? null);
    }

    public function maskedEmbeddingKey(): ?string
    {
        return SecretBox::mask($this->current()['embedding_api_key'] ?? null);
    }

    public function maskedVectorToken(): ?string
    {
        return SecretBox::mask($this->current()['vector_bridge_token'] ?? null);
    }

    public function embeddingModel(): string
    {
        return trim((string) ($this->current()['embedding_model'] ?? ''));
    }

    public function embeddingBase(): string
    {
        $base = trim((string) ($this->current()['embedding_base_url'] ?? ''));

        return $base !== '' ? $base : (string) $this->current()['base_url'];
    }

    public function embeddingKey(): ?string
    {
        $key = trim((string) ($this->current()['embedding_api_key'] ?? ''));

        return $key !== '' ? $key : ($this->current()['api_key'] ?? null);
    }

    public function vectorUrl(): string
    {
        return trim((string) ($this->current()['vector_bridge_url'] ?? ''));
    }

    public function vectorToken(): ?string
    {
        $token = trim((string) ($this->current()['vector_bridge_token'] ?? ''));

        return $token !== '' ? $token : null;
    }

    public function systemPrompt(): string
    {
        $prompt = trim((string) ($this->current()['system_prompt'] ?? ''));

        return $prompt !== '' ? $prompt : (string) config('chat.system_prompt');
    }

    /** @return array<string,mixed> */
    public function publicConfig(string $locale, ?string $guestName = null): array
    {
        $settings = $this->current();

        $strings = [
            'name_prompt' => __('chat::front.name_prompt'),
            'name_placeholder' => __('chat::front.name_placeholder'),
            'start' => __('chat::front.start'),
            'send' => __('chat::front.send'),
            'typing' => __('chat::front.typing'),
            'online' => __('chat::front.online'),
            'close' => __('chat::front.close'),
            'error' => __('chat::front.error'),
            'limit' => __('chat::front.limit'),
            'footnote' => __('chat::front.footnote'),
            'sources_label' => __('chat::front.sources_label'),
            'history' => __('chat::front.history'),
            'new_chat' => __('chat::front.new_chat'),
            'no_history' => __('chat::front.no_history'),
        ];

        return [
            'enabled' => (bool) $settings['enabled'],
            'name' => (string) ($settings['chat_name'] ?: __('chat::front.title')),
            'welcome' => (string) ($settings['welcome_message'] ?: __('chat::front.welcome_default')),
            'placeholder' => (string) ($settings['placeholder'] ?: __('chat::front.placeholder')),
            'accent' => (string) $settings['accent_color'],
            'position' => (string) $settings['position'],
            'locale' => $locale,
            'dir' => str_starts_with($locale, 'ar') ? 'rtl' : 'ltr',
            'csrf' => csrf_token(),
            'guest_name' => $guestName,
            'max_input_chars' => max(200, (int) $settings['max_input_chars']),
            'strings' => $strings,
        ];
    }
}
