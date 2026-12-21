<?php

namespace Modules\Library\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Library\Services\IngestPipeline;
use Modules\Library\Services\JobRunner;
use Modules\Library\Support\IngestSettings;
use Throwable;

final class WebhookController extends Controller
{
    public function __construct(
        private readonly IngestSettings $settings,
        private readonly JobRunner $runner,
        private readonly IngestPipeline $pipeline,
    ) {}

    public function transcript(Request $request): JsonResponse
    {
        if (! $this->settings->enabled()) {
            return response()->json(['ok' => false, 'message' => __('library::api.ingest_disabled')], 503);
        }

        $payload = $request->json()->all();
        $uuid = strtolower(trim((string) data_get($payload, 'video.uuid', '')));

        if ($uuid === '') {
            return response()->json(['ok' => false, 'message' => __('library::api.video_uuid_required')], 422);
        }

        $existing = DB::table('library_ingest_jobs')->where('video_uuid', $uuid)->first();

        if ($existing !== null && in_array((string) $existing->status, ['queued', 'processing', 'done'], true)) {
            return response()->json([
                'ok' => true,
                'job_id' => (string) $existing->public_id,
                'status' => (string) $existing->status,
                'dedupe' => true,
                'status_url' => $this->statusUrl((string) $existing->public_id),
            ], 202);
        }

        $publicId = 'ing_'.now()->format('Ymd_His').'_'.Str::lower(Str::random(8));
        $now = now();

        if ($existing !== null) {
            $jobId = (int) $existing->id;
            DB::table('library_ingest_jobs')->where('id', $jobId)->update([
                'public_id' => $publicId,
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'status' => 'queued',
                'stage' => 'queued',
                'source_text' => null,
                'corrected_text' => null,
                'rewritten_html' => null,
                'metadata' => null,
                'book_id' => null,
                'chapter_id' => null,
                'lesson_id' => null,
                'attempts' => 0,
                'error' => null,
                'started_at' => null,
                'finished_at' => null,
                'updated_at' => $now,
            ]);
        } else {
            $jobId = (int) DB::table('library_ingest_jobs')->insertGetId([
                'public_id' => $publicId,
                'video_uuid' => $uuid,
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE),
                'status' => 'queued',
                'stage' => 'queued',
                'attempts' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $dispatched = $this->runner->dispatch($jobId);

        if (! $dispatched) {
            // Last resort: process inline so the webhook still works when the
            // host forbids spawning processes.
            ignore_user_abort(true);
            @set_time_limit(0);
            try {
                $this->pipeline->process($jobId);
            } catch (Throwable $exception) {
                return response()->json([
                    'ok' => false,
                    'job_id' => $publicId,
                    'message' => $exception->getMessage(),
                ], 500);
            }
        }

        $job = DB::table('library_ingest_jobs')->where('id', $jobId)->first();

        return response()->json([
            'ok' => true,
            'job_id' => $publicId,
            'status' => (string) ($job->status ?? 'queued'),
            'dedupe' => false,
            'status_url' => $this->statusUrl($publicId),
        ], 202);
    }

    public function status(string $job): JsonResponse
    {
        $row = DB::table('library_ingest_jobs')->where('public_id', $job)->first();

        if ($row === null) {
            return response()->json(['ok' => false, 'message' => __('library::api.not_found')], 404);
        }

        $lessonUrl = null;
        if ($row->lesson_id !== null) {
            $lesson = DB::table('library_lessons')->where('id', $row->lesson_id)->first();
            $chapter = $lesson !== null ? DB::table('library_chapters')->where('id', $lesson->chapter_id)->first() : null;
            $book = $chapter !== null ? DB::table('library_books')->where('id', $chapter->book_id)->first() : null;
            if ($lesson !== null && $chapter !== null && $book !== null) {
                $lessonUrl = url('/library/'.$book->slug.'/'.$chapter->slug.'/'.$lesson->slug);
            }
        }

        return response()->json([
            'ok' => true,
            'job_id' => (string) $row->public_id,
            'video_uuid' => (string) $row->video_uuid,
            'status' => (string) $row->status,
            'stage' => (string) $row->stage,
            'attempts' => (int) $row->attempts,
            'error' => $row->error,
            'lesson_id' => $row->lesson_id !== null ? (int) $row->lesson_id : null,
            'lesson_url' => $lessonUrl,
            'started_at' => $row->started_at,
            'finished_at' => $row->finished_at,
        ]);
    }

    public function retry(string $job): JsonResponse
    {
        $row = DB::table('library_ingest_jobs')->where('public_id', $job)->first();

        if ($row === null) {
            return response()->json(['ok' => false, 'message' => __('library::api.not_found')], 404);
        }

        if ((string) $row->status === 'processing') {
            return response()->json(['ok' => false, 'message' => __('library::api.job_busy')], 409);
        }

        DB::table('library_ingest_jobs')->where('id', $row->id)->update([
            'status' => 'queued',
            'stage' => 'queued',
            'error' => null,
            'finished_at' => null,
            'updated_at' => now(),
        ]);

        $this->runner->dispatch((int) $row->id);

        return response()->json([
            'ok' => true,
            'job_id' => (string) $row->public_id,
            'status' => 'queued',
            'status_url' => $this->statusUrl((string) $row->public_id),
        ], 202);
    }

    private function statusUrl(string $publicId): string
    {
        return url('/api/library/webhook/jobs/'.$publicId);
    }
}
