<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Turns the Aurora Grand Salon spawn around so the visitor enters facing the
 * nave instead of the apse wall. The authored yaw used the same convention as
 * the older halls (+180°), but the apse sits behind the entry point.
 */
return new class extends Migration
{
    private const CODE = 'aurora-grand-salon-50';

    public function up(): void
    {
        if (! Schema::hasTable('exhibition_virtual_environments')
            || ! Schema::hasTable('exhibition_virtual_environment_versions')) {
            return;
        }

        $environment = DB::table('exhibition_virtual_environments')->where('code', self::CODE)->first();
        if (! $environment) {
            return;
        }

        $now = now();
        foreach (DB::table('exhibition_virtual_environment_versions')->where('environment_id', $environment->id)->get() as $version) {
            $report = json_decode((string) $version->metadata_report, true) ?: [];
            if (! is_array($report['spawns'] ?? null) || ! isset($report['spawns'][0]) || ! is_array($report['spawns'][0])) {
                continue;
            }
            $report['spawns'][0]['yaw_degrees'] = 0;

            DB::table('exhibition_virtual_environment_versions')->where('id', $version->id)->update([
                'metadata_report' => json_encode($report, JSON_THROW_ON_ERROR),
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
    }
};
