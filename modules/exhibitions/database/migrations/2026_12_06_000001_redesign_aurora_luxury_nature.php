<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Redesigns the Aurora Grand Salon for 1.16.0: a more luxurious marble hall
 * with crystal chandeliers, a great glazed skylight over the nave and, most
 * importantly, a clerestory of tall windows opening onto a planted terrace and
 * a painted landscape — so the salon reads as a natural, daylit space.
 *
 * The 50-slot layout, room bounds, spawn and visitor route are unchanged, so
 * existing artwork placements are preserved. The install migration only seeds
 * an environment once, therefore this migration refreshes the *already
 * installed* hall in place:
 *   1. copies the new runtime + collision GLBs into private storage under the
 *      new content hash (new immutable URL, so no stale browser cache),
 *   2. repoints every version of the environment at the new artifacts,
 *   3. refreshes the metadata/stats reports and bumps the placement version.
 */
return new class extends Migration
{
    private const CODE = 'aurora-grand-salon-50';

    public function up(): void
    {
        foreach ([
            'exhibition_virtual_environments',
            'exhibition_virtual_environment_versions',
            'exhibition_virtual_environment_rooms',
            'exhibition_virtual_environment_slots',
        ] as $table) {
            if (! Schema::hasTable($table)) {
                return;
            }
        }

        $environment = DB::table('exhibition_virtual_environments')->where('code', self::CODE)->first();
        if (! $environment) {
            // A fresh install is handled by the 2026_12_02_000001 seed migration
            // which runs before this one; nothing to refresh here.
            return;
        }

        $source = base_path('modules/exhibitions/resources/ve03/'.self::CODE);
        $environmentFile = $source.'/environment.glb';
        $collisionFile = $source.'/collision.glb';
        $hallFile = $source.'/hall.json';
        if (! is_file($environmentFile) || ! is_file($collisionFile) || ! is_file($hallFile)) {
            return;
        }

        $disk = Storage::disk('local');
        $environmentBytes = (string) file_get_contents($environmentFile);
        $collisionBytes = (string) file_get_contents($collisionFile);
        $environmentHash = hash('sha256', $environmentBytes);
        $collisionHash = hash('sha256', $collisionBytes);
        $relativeDirectory = 'exhibitions/ve-03/runtime/'.$environmentHash;

        foreach ([
            'environment.glb' => [$environmentBytes, $environmentHash],
            'collision.glb' => [$collisionBytes, $collisionHash],
        ] as $name => [$bytes, $hash]) {
            $relative = $relativeDirectory.'/'.$name;
            $absolute = $disk->path($relative);
            if (is_file($absolute) && hash_file('sha256', $absolute) === $hash) {
                continue;
            }
            if (! $disk->put($relative, $bytes)) {
                throw new RuntimeException('Unable to write the redesigned Aurora runtime asset: '.$name);
            }
            if (hash_file('sha256', $disk->path($relative)) !== $hash) {
                throw new RuntimeException('The redesigned Aurora runtime asset failed its integrity check: '.$name);
            }
        }

        $hall = json_decode((string) file_get_contents($hallFile), true, 512, JSON_THROW_ON_ERROR);
        $metadata = $hall['metadata'] ?? [];
        if (($metadata['environment_code'] ?? null) !== self::CODE
            || count($metadata['rooms'] ?? []) < 2
            || count($metadata['slots'] ?? []) !== 50
            || count($metadata['spawns'] ?? []) !== 1) {
            return;
        }

        $now = now();
        $versions = DB::table('exhibition_virtual_environment_versions')
            ->where('environment_id', $environment->id)
            ->get();

        foreach ($versions as $version) {
            DB::table('exhibition_virtual_environment_versions')->where('id', $version->id)->update([
                'source_path' => $relativeDirectory.'/environment.glb',
                'source_size' => strlen($environmentBytes),
                'source_sha256' => $environmentHash,
                'runtime_path' => $relativeDirectory.'/environment.glb',
                'runtime_size' => strlen($environmentBytes),
                'runtime_sha256' => $environmentHash,
                'collision_path' => $relativeDirectory.'/collision.glb',
                'collision_size' => strlen($collisionBytes),
                'collision_sha256' => $collisionHash,
                'metadata_report' => json_encode($metadata, JSON_THROW_ON_ERROR),
                'stats_report' => json_encode($hall['stats'] ?? [], JSON_THROW_ON_ERROR),
                'optimization_report' => json_encode([
                    'pipeline' => 'Art INPA Aurora luxury-nature redesign',
                    'runtime_bytes' => strlen($environmentBytes),
                    'collision_bytes' => strlen($collisionBytes),
                    'runtime_sha256' => $environmentHash,
                    'collision_sha256' => $collisionHash,
                ], JSON_THROW_ON_ERROR),
                'updated_at' => $now,
            ]);

            // Keep the room records in step with the (unchanged) bounds but
            // refreshed descriptions/metadata.
            foreach ($metadata['rooms'] as $room) {
                DB::table('exhibition_virtual_environment_rooms')
                    ->where('version_id', $version->id)
                    ->where('room_code', $room['code'])
                    ->update([
                        'title' => $room['title'] ?? $room['code'],
                        'bounds' => json_encode($room['bounds'] ?? [], JSON_THROW_ON_ERROR),
                        'metadata' => json_encode($room, JSON_THROW_ON_ERROR),
                        'updated_at' => $now,
                    ]);
            }
        }

        // Signal a placement refresh so caches/manifests rebuild.
        DB::table('exhibition_virtual_environments')->where('id', $environment->id)->increment('placement_version');
    }

    public function down(): void
    {
    }
};
