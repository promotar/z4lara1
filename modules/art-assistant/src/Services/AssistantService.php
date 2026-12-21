<?php

namespace Modules\ArtAssistant\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\ArtAssistant\Support\Settings;
use RuntimeException;
use Throwable;

final class AssistantService
{
    private ?string $lastDraftError = null;

    public function __construct(
        private readonly Settings $settings,
        private readonly ArtistContext $artists,
        private readonly DraftService $drafts,
        private readonly ImageService $images,
    ) {}

    /** @return object */
    public function start(int $userId): object
    {
        $context = $this->artists->context($userId);
        if ($context === null) {
            throw new RuntimeException(__('art-assistant::chat.artist_only'));
        }

        $draftKey = (string) Str::uuid();
        $artwork = $this->drafts->create($userId, $draftKey, __('art-assistant::chat.untitled'));

        $publicId = (string) Str::uuid();
        $id = DB::table('art_assistant_sessions')->insertGetId([
            'public_id' => $publicId,
            'core_user_id' => $userId,
            'artist_identity_id' => (int) ($context->artist_identity_id ?? 0) ?: null,
            'artwork_id' => (int) $artwork->id,
            'artwork_public_id' => (string) $artwork->public_id,
            'draft_key' => $draftKey,
            'state' => 'active',
            'step_key' => 'upload',
            'step_index' => 0,
            'answers' => json_encode([], JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $session = $this->sessionById($id);
        $this->message($session, 'assistant', __('art-assistant::chat.welcome'), null, ['step' => 'upload']);

        return $session;
    }

    public function session(string $publicId, int $userId): object
    {
        $session = DB::table('art_assistant_sessions')
            ->where('public_id', $publicId)
            ->where('core_user_id', $userId)
            ->first();

        if ($session === null) {
            abort(404);
        }

        return $session;
    }

    /** @return list<object> */
    public function sessions(int $userId): array
    {
        return DB::table('art_assistant_sessions')
            ->where('core_user_id', $userId)
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->all();
    }

    /** @return list<object> */
    public function messages(object $session): array
    {
        return DB::table('art_assistant_messages')
            ->where('session_id', $session->id)
            ->orderBy('id')
            ->get()
            ->all();
    }

    /** @return array<string,mixed> */
    public function upload(object $session, UploadedFile $file): array
    {
        $userId = (int) $session->core_user_id;
        $directory = 'media/art-assistant/'.$userId.'/'.$session->public_id;

        $stored = $this->images->storeOriginal($file, $directory);

        DB::table('art_assistant_sessions')->where('id', $session->id)->update([
            'original_path' => $stored['original_path'],
            'original_name' => $stored['name'],
            'mime_type' => $stored['mime'],
            'image_width' => $stored['width'],
            'image_height' => $stored['height'],
            'updated_at' => now(),
        ]);

        $session = $this->sessionById((int) $session->id);

        $analysis = $this->analyze($session);
        $box = $this->normalizeBox($analysis['crop'] ?? []);
        $crop = $this->images->crop((string) $session->original_path, $box, $directory);

        DB::table('art_assistant_sessions')->where('id', $session->id)->update([
            'analysis' => json_encode($analysis, JSON_UNESCAPED_UNICODE),
            'crop_box' => json_encode($crop['box'], JSON_UNESCAPED_UNICODE),
            'display_path' => $crop['display_path'],
            'thumb_path' => $crop['thumb_path'],
            'image_width' => $crop['width'],
            'image_height' => $crop['height'],
            'price_hint' => json_encode($analysis['price_hint'] ?? null, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);

        $this->message($session, 'user', __('art-assistant::chat.image_uploaded'), null, ['step' => 'upload']);
        $this->message($session, 'assistant', __('art-assistant::chat.analysis_ready', [
            'title' => (string) ($analysis['title'] ?? ''),
            'style' => (string) ($analysis['style'] ?? ''),
        ]), null, ['step' => 'upload', 'analysis' => $analysis]);

        return [
            'session' => $this->sessionById((int) $session->id),
            'analysis' => $analysis,
            'crop' => $crop,
        ];
    }

    /** @return array<string,mixed> */
    public function recrop(object $session, array $box): array
    {
        if ($session->original_path === null) {
            throw new RuntimeException(__('art-assistant::chat.upload_first'));
        }

        $directory = 'media/art-assistant/'.$session->core_user_id.'/'.$session->public_id;
        $normalized = $this->normalizeBox($box);
        $crop = $this->images->crop((string) $session->original_path, $normalized, $directory);

        DB::table('art_assistant_sessions')->where('id', $session->id)->update([
            'crop_box' => json_encode($crop['box'], JSON_UNESCAPED_UNICODE),
            'display_path' => $crop['display_path'],
            'thumb_path' => $crop['thumb_path'],
            'image_width' => $crop['width'],
            'image_height' => $crop['height'],
            'updated_at' => now(),
        ]);

        return $crop;
    }

    /** @return object */
    public function confirmCrop(object $session): object
    {
        if ($session->display_path === null || $session->artwork_public_id === null) {
            throw new RuntimeException(__('art-assistant::chat.upload_first'));
        }

        $media = $this->drafts->uploadFrontImage(
            (int) $session->core_user_id,
            (string) $session->artwork_public_id,
            (string) $session->display_path,
            $session->media_public_id,
        );

        DB::table('art_assistant_sessions')->where('id', $session->id)->update([
            'media_public_id' => (string) $media->public_id,
            'step_key' => 'identity',
            'step_index' => 0,
            'updated_at' => now(),
        ]);

        $session = $this->sessionById((int) $session->id);
        $this->message($session, 'assistant', __('art-assistant::chat.crop_confirmed'), null, ['step' => 'identity']);

        return $session;
    }

    /** @return array<string,mixed> */
    public function stepDefinition(string $key): array
    {
        $steps = (array) config('art-assistant.steps', []);

        return (array) ($steps[$key] ?? []);
    }

    /** @return list<string> */
    public function stepKeys(): array
    {
        return array_keys((array) config('art-assistant.steps', []));
    }

    public function currentStep(object $session): string
    {
        $keys = $this->stepKeys();
        $index = max(0, min(count($keys) - 1, (int) $session->step_index));

        return $keys[$index] ?? 'review';
    }

    /** @return array<string,mixed> */
    public function answers(object $session): array
    {
        $answers = json_decode((string) $session->answers, true);

        return is_array($answers) ? $answers : [];
    }

    /** @param array<string,mixed> $answers @return array<string,mixed> */
    public function prefilledAnswers(object $session, array $answers): array
    {
        $analysis = json_decode((string) $session->analysis, true);
        $analysis = is_array($analysis) ? $analysis : [];

        $map = [
            'title' => $analysis['title'] ?? null,
            'artistic_style' => $analysis['style'] ?? null,
            'subject' => $analysis['subject'] ?? null,
            'technique' => $analysis['medium'] ?? null,
            'material' => $analysis['medium'] ?? null,
            'surface' => $analysis['surface'] ?? null,
            'orientation' => $analysis['orientation'] ?? null,
            'short_description' => $analysis['short_description'] ?? null,
            'detailed_description' => $analysis['detailed_description'] ?? null,
            'artwork_story' => $analysis['story'] ?? null,
            'keywords' => $analysis['keywords'] ?? null,
            'primary_colors' => $analysis['palette'] ?? null,
        ];

        foreach ($map as $key => $value) {
            if (($answers[$key] ?? '') === '' && $value !== null && $value !== []) {
                $answers[$key] = $value;
            }
        }

        if (($answers['inspiration_disclosure'] ?? '') === '' && ($answers['inspiration_source'] ?? '') !== '') {
            $answers['inspiration_disclosure'] = $answers['inspiration_source'];
        }

        if (($answers['dimension_unit'] ?? '') === '') {
            $answers['dimension_unit'] = 'cm';
        }
        if (($answers['currency'] ?? '') === '') {
            $answers['currency'] = (string) config('art-assistant.currency', 'JOD');
        }

        return $answers;
    }

    /** @param array<string,mixed> $values @return array<string,mixed> */
    public function saveStep(object $session, array $values, ?UploadedFile $evidenceFile = null): array
    {
        $stepKey = $this->currentStep($session);
        $step = $this->stepDefinition($stepKey);
        $fields = (array) ($step['fields'] ?? []);

        $answers = $this->answers($session);

        // Unchecked checkboxes are absent from the request.
        foreach (['is_framed', 'ready_to_hang'] as $boolField) {
            if (in_array($boolField, $fields, true) && ! array_key_exists($boolField, $values)) {
                $answers[$boolField] = false;
            }
        }

        foreach ($fields as $field) {
            if (array_key_exists($field, $values)) {
                $answers[$field] = $this->cleanValue($field, $values[$field]);
            }
        }

        if ($evidenceFile !== null) {
            $this->uploadEvidence($session, $answers, $evidenceFile);
        }

        $missing = $this->missingRequired($answers);
        $nextIndex = min(count($this->stepKeys()) - 1, (int) $session->step_index + 1);
        $nextKey = $this->stepKeys()[$nextIndex] ?? 'review';

        DB::table('art_assistant_sessions')->where('id', $session->id)->update([
            'answers' => json_encode($answers, JSON_UNESCAPED_UNICODE),
            'step_key' => $nextKey,
            'step_index' => $nextIndex,
            'updated_at' => now(),
        ]);

        $this->persistDraft($session, $answers);

        $summary = $this->summarizeStep($fields, $answers);
        if ($summary !== '') {
            $this->message($session, 'user', $summary, $stepKey);
        }

        if ($nextKey === 'review') {
            $this->message($session, 'assistant', __('art-assistant::chat.review_intro'), null, ['step' => 'review']);
        } else {
            $this->message($session, 'assistant', __((string) ($this->stepDefinition($nextKey)['question'] ?? 'chat.q_review')), null, ['step' => $nextKey]);
        }

        return [
            'session' => $this->sessionById((int) $session->id),
            'step' => $nextKey,
            'missing' => $missing,
        ];
    }

    /** @return array<string,mixed> */
    public function suggest(object $session, string $field, string $current = ''): array
    {
        $answers = $this->prefilledAnswers($session, $this->answers($session));
        $analysis = json_decode((string) $session->analysis, true);
        $analysis = is_array($analysis) ? $analysis : [];

        $context = [
            'analysis' => $analysis,
            'answers' => $answers,
            'field' => $field,
            'current' => $current,
        ];

        $client = LlmClient::fromSettings($this->settings);

        $prompt = "أنت مساعد فنان محترف. لديك تحليل صورة عمل فني وبيانات العمل:"
            ."\n".json_encode($context, JSON_UNESCAPED_UNICODE)
            ."\n\nاقترح قيمة واحدة مناسبة للحقل \"{$field}\" بالعربية، بجملة أو فقرة قصيرة حسب الحقل."
            ."\nأعد JSON فقط: {\"value\":\"...\"}";

        $data = $client->json([
            ['role' => 'system', 'content' => (string) config('art-assistant.prompts.rewrite')],
            ['role' => 'user', 'content' => $prompt],
        ], ['max_tokens' => 2048]);

        return ['value' => trim((string) ($data['value'] ?? ''))];
    }

    /** @return array<string,mixed> */
    public function priceHint(object $session): array
    {
        $answers = $this->prefilledAnswers($session, $this->answers($session));
        $client = LlmClient::fromSettings($this->settings);

        $data = $client->json([
            ['role' => 'system', 'content' => (string) config('art-assistant.prompts.price')],
            ['role' => 'user', 'content' => json_encode($answers, JSON_UNESCAPED_UNICODE)],
        ], ['max_tokens' => 1024]);

        DB::table('art_assistant_sessions')->where('id', $session->id)->update([
            'price_hint' => json_encode($data, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);

        return $data;
    }

    /** @return array<string,mixed> */
    public function submit(object $session): array
    {
        $userId = (int) $session->core_user_id;
        $answers = $this->prefilledAnswers($session, $this->answers($session));
        $missing = $this->missingRequired($answers);

        if ($missing !== []) {
            return ['ok' => false, 'missing' => $missing];
        }

        if ($session->display_path !== null && $session->media_public_id === null) {
            $session = $this->confirmCrop($session);
        }

        if (! $this->persistDraft($session, $answers)) {
            throw new RuntimeException(trim(__('art-assistant::chat.save_failed').' '.($this->lastDraftError ?? '')));
        }

        $this->declareAuthenticity($session, $answers);
        $this->submitPricing($session, $answers);
        $this->translateAndSave($session, $answers);

        $updated = $this->drafts->submit($userId, (string) $session->artwork_public_id);

        DB::table('art_assistant_sessions')->where('id', $session->id)->update([
            'state' => 'completed',
            'step_key' => 'done',
            'submitted_at' => now(),
            'answers' => json_encode($answers, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);

        $this->message($session, 'assistant', __('art-assistant::chat.submitted'), null, [
            'step' => 'done',
            'artwork' => (string) $updated->public_id,
        ]);

        return ['ok' => true, 'artwork' => $updated];
    }

    /** @return array<string,mixed> */
    public function viewData(object $session): array
    {
        $answers = $this->prefilledAnswers($session, $this->answers($session));
        $analysis = json_decode((string) $session->analysis, true);
        $priceHint = json_decode((string) $session->price_hint, true);

        return [
            'session' => $session,
            'messages' => $this->messages($session),
            'answers' => $answers,
            'analysis' => is_array($analysis) ? $analysis : [],
            'priceHint' => is_array($priceHint) ? $priceHint : [],
            'stepKey' => $this->currentStep($session),
            'step' => $this->stepDefinition($this->currentStep($session)),
            'progress' => $this->progress($session),
            'missing' => $this->missingRequired($answers),
            'imageUrl' => $session->display_path !== null ? route('assistant.media', ['session' => $session->public_id, 'kind' => 'display']) : null,
        ];
    }

    public function previousStep(object $session): object
    {
        $index = max(0, (int) $session->step_index - 1);
        $key = $this->stepKeys()[$index] ?? 'review';

        DB::table('art_assistant_sessions')->where('id', $session->id)->update([
            'step_key' => $key,
            'step_index' => $index,
            'updated_at' => now(),
        ]);

        return $this->sessionById((int) $session->id);
    }

    /** @return array{current:int,total:int,percent:int} */
    public function progress(object $session): array
    {
        $keys = $this->stepKeys();
        $current = max(0, min(count($keys), (int) $session->step_index + 1));
        $total = max(1, count($keys));

        return ['current' => $current, 'total' => $total, 'percent' => (int) round($current / $total * 100)];
    }

    /** @return list<string> */
    public function missingRequired(array $answers): array
    {
        $missing = [];
        foreach ((array) config('art-assistant.required', []) as $field) {
            $value = $answers[$field] ?? null;
            if ($value === null || $value === '' || $value === []) {
                $missing[] = $field;
            }
        }

        return $missing;
    }

    private function analyze(object $session): array
    {
        $client = LlmClient::fromSettings($this->settings, true);
        $dataUrl = $this->images->dataUrl((string) $session->original_path);

        $rows = $this->messages($session);
        $context = '';
        foreach (array_slice($rows, -6) as $row) {
            if ($row->role === 'user') {
                $context .= "\n- ".$row->content;
            }
        }

        $prompt = (string) config('art-assistant.prompts.vision')
            ."\n\nسياق من الفنان (إن وجد):".($context !== '' ? $context : ' لا يوجد.')
            ."\nأضف أيضاً المفاتيح: work_type, category, technique, material, seo_title, meta_description, image_alt_text.";

        try {
            return $client->vision($dataUrl, $prompt, ['max_tokens' => 4096]);
        } catch (Throwable $exception) {
            throw new RuntimeException(__('art-assistant::chat.analysis_failed').' '.$exception->getMessage());
        }
    }

    /** @param array<string,mixed> $box @return array<string,float> */
    private function normalizeBox(array $box): array
    {
        $x = max(0.0, min(95.0, (float) ($box['x'] ?? 3)));
        $y = max(0.0, min(95.0, (float) ($box['y'] ?? 3)));
        $w = max(5.0, min(100.0 - $x, (float) ($box['w'] ?? 94)));
        $h = max(5.0, min(100.0 - $y, (float) ($box['h'] ?? 94)));

        return ['x' => $x, 'y' => $y, 'w' => $w, 'h' => $h];
    }

    private function cleanValue(string $field, mixed $value): mixed
    {
        if (is_array($value)) {
            $value = array_values(array_filter(array_map('trim', array_map('strval', $value))));

            return $value;
        }

        $value = trim((string) $value);

        if (in_array($field, ['is_framed', 'ready_to_hang', 'owns_artwork'], true)) {
            return in_array($value, ['1', 'true', 'on', 'yes'], true);
        }

        if (in_array($field, ['completion_year', 'edition_number', 'edition_total', 'width', 'height', 'depth', 'weight', 'requested_price', 'frame_cost', 'packaging_cost', 'preparation_days'], true)) {
            return $value === '' ? null : (float) $value;
        }

        return $value;
    }

    /** @param array<string,mixed> $answers */
    private function persistDraft(object $session, array $answers): bool
    {
        if ($session->artwork_public_id === null) {
            return false;
        }

        $payload = $this->payload($answers);
        if ($payload === []) {
            return true;
        }

        $row = $this->drafts->artworkByPublicId((string) $session->artwork_public_id);
        if ($row === null) {
            return false;
        }

        try {
            $this->drafts->save(
                (int) $session->core_user_id,
                (string) $session->draft_key,
                (string) $session->artwork_public_id,
                $payload,
                (int) $row->lock_version,
            );

            return true;
        } catch (Throwable $exception) {
            $this->lastDraftError = $exception->getMessage();
            // A stale lock version must not break the chat; the final submit
            // retries once with the fresh version.
            try {
                $fresh = $this->drafts->artworkByPublicId((string) $session->artwork_public_id);
                if ($fresh !== null) {
                    $this->drafts->save(
                        (int) $session->core_user_id,
                        (string) $session->draft_key,
                        (string) $session->artwork_public_id,
                        $payload,
                        (int) $fresh->lock_version,
                    );

                    return true;
                }
            } catch (Throwable $exception) {
                $this->lastDraftError = $exception->getMessage();

                return false;
            }

            return false;
        }
    }

    /** @param array<string,mixed> $answers @return array<string,mixed> */
    private function payload(array $answers): array
    {
        $allowed = [
            'title', 'completion_year', 'work_type', 'collection_name', 'edition_type', 'edition_number',
            'edition_total', 'category', 'artistic_style', 'subject', 'technique', 'material', 'surface',
            'orientation', 'width', 'height', 'depth', 'dimension_unit', 'weight', 'weight_unit',
            'is_framed', 'frame_material', 'condition', 'ready_to_hang', 'short_description',
            'detailed_description', 'artwork_story', 'inspiration_source', 'care_instructions',
            'primary_colors', 'keywords', 'image_alt_text', 'seo_title', 'meta_description',
            'requested_price', 'currency', 'frame_cost', 'packaging_cost', 'availability',
            'preparation_days', 'shipping_notes',
        ];

        $limits = [
            'title' => 180, 'work_type' => 80, 'collection_name' => 160, 'category' => 100,
            'artistic_style' => 100, 'subject' => 160, 'technique' => 160, 'material' => 160,
            'surface' => 120, 'orientation' => 24, 'dimension_unit' => 8,
            'frame_material' => 120, 'condition' => 80, 'edition_type' => 24, 'currency' => 3,
            'image_alt_text' => 180, 'seo_title' => 70, 'meta_description' => 160,
            'short_description' => 500, 'detailed_description' => 10000,
            'artwork_story' => 10000, 'inspiration_source' => 5000, 'care_instructions' => 3000,
            'shipping_notes' => 3000,
        ];

        $payload = [];
        foreach ($allowed as $key) {
            if (! array_key_exists($key, $answers) || $answers[$key] === null || $answers[$key] === '') {
                continue;
            }

            $value = $answers[$key];

            if (in_array($key, ['keywords', 'primary_colors'], true)) {
                $items = is_array($value) ? $value : preg_split('/[,،]/u', (string) $value);
                $items = array_values(array_filter(array_map(
                    static fn ($item): string => trim((string) $item),
                    $items ?: []
                )));
                $payload[$key] = $items;
                continue;
            }

            if (is_array($value)) {
                $value = implode('، ', array_map('strval', $value));
            }

            $value = (string) $value;
            if (isset($limits[$key])) {
                $value = mb_substr($value, 0, $limits[$key]);
            }

            $payload[$key] = $value;
        }

        return $payload;
    }

    /** @param array<string,mixed> $answers */
    private function uploadEvidence(object $session, array $answers, UploadedFile $file): void
    {
        if (! class_exists(\Modules\Exhibition\Application\Authenticity\ArtworkAuthenticityService::class)) {
            return;
        }

        $basis = (bool) ($answers['owns_artwork'] ?? true) ? 'owner' : 'authorized';

        try {
            $service = app(\Modules\Exhibition\Application\Authenticity\ArtworkAuthenticityService::class);
            $roles = $service->rolesForBasis($basis);
            $role = in_array('authenticity_certificate', $roles, true) ? 'authenticity_certificate' : ($roles[0] ?? null);

            if ($role === null) {
                throw new RuntimeException('No evidence role is available for this ownership basis.');
            }

            $service->addEvidence(
                (int) $session->core_user_id,
                (string) $session->artwork_public_id,
                $file,
                (string) $role,
                $basis,
            );
        } catch (Throwable $exception) {
            throw new RuntimeException(__('art-assistant::chat.evidence_failed').' '.$exception->getMessage());
        }
    }

    /** @param array<string,mixed> $answers */
    private function declareAuthenticity(object $session, array $answers): void
    {
        if (! class_exists(\Modules\Exhibition\Application\Authenticity\ArtworkAuthenticityService::class)) {
            return;
        }

        $values = [
            'owns_artwork' => (bool) ($answers['owns_artwork'] ?? true),
            'may_display_and_sell' => true,
            'inspiration_disclosure' => trim((string) ($answers['inspiration_disclosure'] ?? '')) ?: 'لا يوجد',
            'digital_tools_disclosure' => trim((string) ($answers['digital_tools_disclosure'] ?? '')) ?: 'لم تُستخدم أدوات رقمية.',
            'current_physical_location' => trim((string) ($answers['current_physical_location'] ?? '')) ?: 'موقع الفنان',
        ];

        try {
            app(\Modules\Exhibition\Application\Authenticity\ArtworkAuthenticityService::class)
                ->declare((int) $session->core_user_id, (string) $session->artwork_public_id, $values);
        } catch (Throwable $exception) {
            throw new RuntimeException(__('art-assistant::chat.authenticity_failed').' '.$exception->getMessage());
        }
    }

    /** @param array<string,mixed> $answers */
    private function submitPricing(object $session, array $answers): void
    {
        if (! class_exists(\Modules\Exhibition\Application\Pricing\ArtworkPricingService::class)) {
            return;
        }

        $amount = trim((string) ($answers['requested_price'] ?? ''));
        if ($amount === '') {
            return;
        }

        $explanation = trim((string) ($answers['detailed_description'] ?? $answers['short_description'] ?? ''));
        if ($explanation === '') {
            $explanation = 'سعر العمل وفق الأبعاد والخامة والأسلوب.';
        }

        $factors = [
            'dimensions' => trim(($answers['width'] ?? '').' × '.($answers['height'] ?? '').' '.($answers['dimension_unit'] ?? 'cm')),
            'material' => (string) ($answers['material'] ?? ''),
            'technique' => (string) ($answers['technique'] ?? ''),
            'style' => (string) ($answers['artistic_style'] ?? ''),
            'year' => (string) ($answers['completion_year'] ?? ''),
        ];

        try {
            app(\Modules\Exhibition\Application\Pricing\ArtworkPricingService::class)
                ->submit(
                    (int) $session->core_user_id,
                    (string) $session->artwork_public_id,
                    $amount,
                    (string) ($answers['currency'] ?? 'JOD'),
                    $explanation,
                    $factors,
                );
        } catch (Throwable $exception) {
            throw new RuntimeException(__('art-assistant::chat.pricing_failed').' '.$exception->getMessage());
        }
    }

    /** @param array<string,mixed> $answers */
    private function translateAndSave(object $session, array $answers): void
    {
        $texts = [
            'title' => (string) ($answers['title'] ?? ''),
            'short_description' => (string) ($answers['short_description'] ?? ''),
            'detailed_description' => (string) ($answers['detailed_description'] ?? ''),
            'artwork_story' => (string) ($answers['artwork_story'] ?? ''),
            'inspiration_source' => (string) ($answers['inspiration_source'] ?? ''),
            'care_instructions' => (string) ($answers['care_instructions'] ?? ''),
            'seo_title' => (string) ($answers['seo_title'] ?? ''),
            'meta_description' => (string) ($answers['meta_description'] ?? ''),
            'image_alt_text' => (string) ($answers['image_alt_text'] ?? ''),
            'shipping_notes' => (string) ($answers['shipping_notes'] ?? ''),
            'keywords' => is_array($answers['keywords'] ?? null) ? implode('، ', $answers['keywords']) : (string) ($answers['keywords'] ?? ''),
        ];

        $texts = array_filter($texts, static fn (string $v): bool => trim($v) !== '');
        if ($texts === []) {
            return;
        }

        try {
            $client = LlmClient::fromSettings($this->settings);
            $translated = $client->json([
                ['role' => 'system', 'content' => (string) config('art-assistant.prompts.translate')],
                ['role' => 'user', 'content' => json_encode($texts, JSON_UNESCAPED_UNICODE)],
            ], ['max_tokens' => 4096]);

            if (isset($translated['keywords']) && is_array($translated['keywords'])) {
                $translated['keywords'] = json_encode($translated['keywords'], JSON_UNESCAPED_UNICODE);
            }

            $row = $this->drafts->artworkByPublicId((string) $session->artwork_public_id);
            if ($row !== null) {
                $this->drafts->saveTranslation((int) $row->id, (int) $session->core_user_id, 'en', $translated);
            }
        } catch (Throwable) {
            // Translation must not block submission; the artwork can be
            // translated later from the exhibitions dashboard.
        }
    }

    /** @param list<string> $fields @param array<string,mixed> $answers */
    private function summarizeStep(array $fields, array $answers): string
    {
        $parts = [];
        foreach ($fields as $field) {
            $value = $answers[$field] ?? null;
            if (is_array($value)) {
                $value = implode('، ', $value);
            }
            if ($value !== null && $value !== '') {
                $parts[] = $field.': '.mb_substr((string) $value, 0, 60);
            }
        }

        return implode(' · ', $parts);
    }

    /** @param array<string,mixed> $meta */
    private function message(object $session, string $role, string $content, ?string $fieldKey = null, array $meta = []): void
    {
        DB::table('art_assistant_messages')->insert([
            'session_id' => $session->id,
            'role' => $role,
            'field_key' => $fieldKey,
            'content' => $content,
            'meta' => $meta === [] ? null : json_encode($meta, JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function sessionById(int $id): object
    {
        return DB::table('art_assistant_sessions')->where('id', $id)->first();
    }
}
