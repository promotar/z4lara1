<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Repairs the Aurora Grand Salon after the first install.
 *
 * Two defects were fixed in 1.10.4:
 *   1. the five south-apse frames were rotated by +angle instead of -angle,
 *      so their flat planes cut through the curved apse wall;
 *   2. the brass mouldings around those same slots used the same wrong yaw.
 *
 * The version shipped in 1.10.4 therefore has a new runtime hash. This
 * migration refreshes the installed artifacts in place and rewrites the
 * south-apse slot rotations, keeping the environment, version and any
 * existing placements untouched.
 */
return new class extends Migration
{
    private const CODE = 'aurora-grand-salon-50';

    private const APSE_CENTER_Z = -13.0;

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
        $relativeDirectory = 'media/exhibitions/ve-03/runtime/'.$environmentHash;

        foreach ([
            'environment.glb' => [$environmentBytes, $environmentHash],
            'collision.glb' => [$collisionBytes, $collisionHash],
        ] as $name => [$bytes, $hash]) {
            $relative = $relativeDirectory.'/'.$name;
            $absolute = $disk->path($relative);
            if (! is_file($absolute) || hash_file('sha256', $absolute) !== $hash) {
                $disk->put($relative, $bytes);
            }
        }

        $hall = json_decode((string) file_get_contents($hallFile), true, 512, JSON_THROW_ON_ERROR);
        $metadata = $hall['metadata'] ?? [];
        if (($metadata['environment_code'] ?? null) !== self::CODE
            || count($metadata['rooms'] ?? []) < 2
            || count($metadata['slots'] ?? []) !== 50) {
            return;
        }

        $now = now();
        $versions = DB::table('exhibition_virtual_environment_versions')
            ->where('environment_id', $environment->id)
            ->get();

        foreach ($versions as $version) {
            DB::table('exhibition_virtual_environment_versions')->where('id', $version->id)->update([
                'runtime_path' => $relativeDirectory.'/environment.glb',
                'runtime_size' => strlen($environmentBytes),
                'runtime_sha256' => $environmentHash,
                'collision_path' => $relativeDirectory.'/collision.glb',
                'collision_size' => strlen($collisionBytes),
                'collision_sha256' => $collisionHash,
                'metadata_report' => json_encode($metadata, JSON_THROW_ON_ERROR),
                'stats_report' => json_encode($hall['stats'] ?? [], JSON_THROW_ON_ERROR),
                'updated_at' => $now,
            ]);

            $roomIds = DB::table('exhibition_virtual_environment_rooms')
                ->where('version_id', $version->id)
                ->where('room_code', 'south-apse')
                ->pluck('id');
            if ($roomIds->isEmpty()) {
                continue;
            }

            $slots = DB::table('exhibition_virtual_environment_slots')
                ->where('version_id', $version->id)
                ->whereIn('room_id', $roomIds)
                ->get();

            foreach ($slots as $slot) {
                $translation = json_decode((string) $slot->translation, true);
                if (! is_array($translation) || count($translation) !== 3) {
                    continue;
                }
                $yaw = atan2(-(float) $translation[0], -((float) $translation[2] - self::APSE_CENTER_Z));
                $rotation = [0.0, round(sin($yaw / 2), 8), 0.0, round(cos($yaw / 2), 8)];
                $slotMetadata = json_decode((string) $slot->metadata, true) ?: [];
                $slotMetadata['rotation'] = $rotation;

                DB::table('exhibition_virtual_environment_slots')->where('id', $slot->id)->update([
                    'rotation' => json_encode($rotation, JSON_THROW_ON_ERROR),
                    'metadata' => json_encode($slotMetadata, JSON_THROW_ON_ERROR),
                    'updated_at' => $now,
                ]);
            }
        }

        DB::table('exhibition_virtual_environments')->where('id', $environment->id)->increment('placement_version');
    }

    public function down(): void
    {
    }
};
