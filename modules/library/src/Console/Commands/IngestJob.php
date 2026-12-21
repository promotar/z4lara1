<?php

namespace Modules\Library\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Library\Services\IngestPipeline;
use Throwable;

final class IngestJob extends Command
{
    protected $signature = 'library:ingest
        {--job= : Process a single ingest job id}
        {--limit=10 : Process up to this many queued jobs}';

    protected $description = 'Process queued Library webhook ingest jobs (correct, rewrite, archive, index).';

    public function handle(IngestPipeline $pipeline): int
    {
        $jobId = (int) $this->option('job');

        if ($jobId > 0) {
            return $this->processOne($pipeline, $jobId);
        }

        $limit = max(1, (int) $this->option('limit'));
        $jobs = DB::table('library_ingest_jobs')
            ->where('status', 'queued')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        if ($jobs->isEmpty()) {
            $this->info('No queued ingest jobs.');

            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($jobs as $id) {
            if ($this->processOne($pipeline, (int) $id) !== self::SUCCESS) {
                $failed++;
            }
        }

        $this->info(sprintf('Processed %d job(s), %d failed.', $jobs->count(), $failed));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function processOne(IngestPipeline $pipeline, int $jobId): int
    {
        $job = DB::table('library_ingest_jobs')->where('id', $jobId)->first();
        if ($job === null) {
            $this->error('Job #'.$jobId.' was not found.');

            return self::FAILURE;
        }

        $this->line(sprintf('Processing %s (%s)...', $job->public_id, $job->video_uuid));

        try {
            $pipeline->process($jobId);
            $this->info('Done: '.$job->public_id);

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error('Failed: '.$exception->getMessage());

            return self::FAILURE;
        }
    }
}
