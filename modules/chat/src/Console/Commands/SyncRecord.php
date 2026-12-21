<?php

namespace Modules\Chat\Console\Commands;

use Illuminate\Console\Command;
use Modules\Chat\Services\ContentSyncService;
use Throwable;

final class SyncRecord extends Command
{
    protected $signature = 'chat:sync-record {--table= : Source table} {--id= : Record id}';

    protected $description = 'Re-index one site record in the chat sources (used by model events).';

    public function handle(ContentSyncService $sync): int
    {
        $table = trim((string) $this->option('table'));
        $id = (int) $this->option('id');

        if ($table === '' || $id <= 0) {
            $this->error('Both --table and --id are required.');

            return self::FAILURE;
        }

        try {
            $result = $sync->syncRecord($table, $id);
            $this->info(sprintf('Synced %s #%d (errors: %d).', $table, $id, count($result['errors'])));

            return $result['errors'] === [] ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
