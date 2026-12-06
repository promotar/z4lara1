<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Publishes the Aurora Grand Salon visitor route to existing installs.
 *
 * The route is stored with the hall metadata so the public manifest can hand
 * it to the viewer. Fresh installs read it from hall.json; this migration
 * copies it into versions that were imported before the route existed.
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

        $hallFile = base_path('modules/exhibitions/resources/ve03/'.self::CODE.'/hall.json');
        if (! is_file($hallFile)) {
            return;
        }

        $hall = json_decode((string) file_get_contents($hallFile), true, 512, JSON_THROW_ON_ERROR);
        $route = $hall['metadata']['visitor_route'] ?? null;
        if (! is_array($route) || count($route) < 4) {
            return;
        }

        $now = now();
        $versions = DB::table('exhibition_virtual_environment_versions')
            ->where('environment_id', $environment->id)
            ->get();

        foreach ($versions as $version) {
            $report = json_decode((string) $version->metadata_report, true) ?: [];
            $report['visitor_route'] = $route;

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
