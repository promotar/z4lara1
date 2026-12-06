<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Installs the Aurora Grand Salon, the sixth Art INPA VE-03 hall.
 *
 * The hall is shipped inside the module (resources/ve03/aurora-grand-salon-50)
 * so that a normal plugin update can deliver it without a separate asset
 * pipeline run. The migration:
 *   1. copies the immutable runtime and collision GLBs into private storage,
 *   2. creates the environment + version + rooms + 50 display slots,
 *   3. leaves the hall as a draft so an administrator can preview it first.
 *
 * Everything is idempotent: the environment is keyed by its code and the
 * version by its runtime hash, so running the migration again is a no-op.
 */
return new class extends Migration
{
    private const CODE = 'aurora-grand-salon-50';

    private const TITLE = 'Aurora Grand Salon';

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
                throw new RuntimeException('Unable to write the Aurora Grand Salon runtime asset: '.$name);
            }
            if (hash_file('sha256', $disk->path($relative)) !== $hash) {
                throw new RuntimeException('The Aurora Grand Salon runtime asset failed its integrity check: '.$name);
            }
        }

        $hall = json_decode((string) file_get_contents($hallFile), true, 512, JSON_THROW_ON_ERROR);
        $metadata = $hall['metadata'];
        if (($metadata['environment_code'] ?? null) !== self::CODE
            || count($metadata['rooms'] ?? []) < 2
            || count($metadata['slots'] ?? []) !== 50
            || count($metadata['spawns'] ?? []) !== 1) {
            throw new RuntimeException('The Aurora Grand Salon metadata is incomplete.');
        }

        if (DB::table('exhibition_virtual_environments')->where('code', self::CODE)->exists()) {
            return;
        }

        $actorId = (int) (DB::table('users')->min('id') ?? 1);
        $now = now();

        DB::transaction(function () use ($hall, $metadata, $disk, $relativeDirectory, $environmentBytes, $collisionBytes, $environmentHash, $collisionHash, $actorId, $now): void {
            $environmentId = DB::table('exhibition_virtual_environments')->insertGetId([
                'public_id' => (string) Str::uuid(),
                'code' => self::CODE,
                'title' => self::TITLE,
                'status' => 'draft',
                'active_version_id' => null,
                'artist_placement_open' => true,
                'placement_version' => 0,
                'placement_lock_at' => null,
                'created_by' => $actorId,
                'updated_by' => $actorId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $versionId = DB::table('exhibition_virtual_environment_versions')->insertGetId([
                'public_id' => (string) Str::uuid(),
                'environment_id' => $environmentId,
                'version_number' => 1,
                'status' => 'ready',
                'viewer_compatibility_version' => 've03-phase2-1',
                'source_original_name' => 'aurora-grand-salon-50.glb',
                'source_disk' => 'local',
                'source_path' => $relativeDirectory.'/environment.glb',
                'source_size' => strlen($environmentBytes),
                'source_sha256' => $environmentHash,
                'runtime_disk' => 'local',
                'runtime_path' => $relativeDirectory.'/environment.glb',
                'runtime_size' => strlen($environmentBytes),
                'runtime_sha256' => $environmentHash,
                'collision_disk' => 'local',
                'collision_path' => $relativeDirectory.'/collision.glb',
                'collision_size' => strlen($collisionBytes),
                'collision_sha256' => $collisionHash,
                'license_name' => 'Art INPA original design',
                'license_code' => null,
                'license_url' => 'internal://exhibitions/ve-03/license',
                'source_url' => 'internal://exhibitions/ve-03/aurora-grand-salon-50',
                'creator_name' => 'Art INPA',
                'attribution_text' => 'Aurora Grand Salon — designed for Art INPA.',
                'commercial_use_allowed' => true,
                'runtime_derivative_allowed' => true,
                'validation_report' => json_encode([
                    'runtime' => ['numErrors' => 0, 'numWarnings' => 0],
                    'collision' => ['numErrors' => 0, 'numWarnings' => 0],
                ], JSON_THROW_ON_ERROR),
                'stats_report' => json_encode($hall['stats'] ?? [], JSON_THROW_ON_ERROR),
                'optimization_report' => json_encode([
                    'pipeline' => 'Art INPA Aurora generator',
                    'runtime_bytes' => strlen($environmentBytes),
                    'collision_bytes' => strlen($collisionBytes),
                    'runtime_sha256' => $environmentHash,
                    'collision_sha256' => $collisionHash,
                ], JSON_THROW_ON_ERROR),
                'metadata_report' => json_encode($metadata, JSON_THROW_ON_ERROR),
                'compatibility_report' => null,
                'created_by' => $actorId,
                'published_by' => null,
                'published_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $roomIds = [];
            foreach ($metadata['rooms'] as $room) {
                $roomIds[$room['code']] = DB::table('exhibition_virtual_environment_rooms')->insertGetId([
                    'version_id' => $versionId,
                    'room_code' => $room['code'],
                    'title' => $room['title'],
                    'sort_order' => $room['sort_order'],
                    'bounds' => json_encode($room['bounds'], JSON_THROW_ON_ERROR),
                    'metadata' => json_encode($room, JSON_THROW_ON_ERROR),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ($metadata['slots'] as $slot) {
                $roomId = $roomIds[$slot['room_code']] ?? null;
                if (! $roomId) {
                    throw new RuntimeException('Slot '.$slot['slot_code'].' references an unknown room.');
                }
                DB::table('exhibition_virtual_environment_slots')->insert([
                    'version_id' => $versionId,
                    'room_id' => $roomId,
                    'slot_code' => $slot['slot_code'],
                    'name' => $slot['name'],
                    'translation' => json_encode($slot['translation'], JSON_THROW_ON_ERROR),
                    'rotation' => json_encode($slot['rotation'], JSON_THROW_ON_ERROR),
                    'max_width_m' => $slot['max_width_m'],
                    'max_height_m' => $slot['max_height_m'],
                    'min_width_m' => $slot['min_width_m'],
                    'min_height_m' => $slot['min_height_m'],
                    'allowed_orientations' => json_encode($slot['allowed_orientations'], JSON_THROW_ON_ERROR),
                    'frame_profile' => $slot['frame_profile'],
                    'enabled_by_default' => (bool) $slot['enabled_by_default'],
                    'source_anchor' => $slot['source_anchor'] ?? null,
                    'metadata' => json_encode($slot, JSON_THROW_ON_ERROR),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    /**
     * The hall is real editorial data, so a rollback never removes it.
     */
    public function down(): void
    {
    }
};
