<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('analytics_gbp_locations')) {
            Schema::create('analytics_gbp_locations', function (Blueprint $table): void {
                $table->id();
                $table->string('account_name', 191);
                $table->string('location_name', 191)->unique();
                $table->string('title', 255)->nullable();
                $table->string('address', 500)->nullable();
                $table->boolean('is_active')->default(true);
                $table->integer('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('analytics_gbp_publications')) {
            Schema::table('analytics_gbp_publications', function (Blueprint $table): void {
                if (! Schema::hasColumn('analytics_gbp_publications', 'location_name')) {
                    $table->string('location_name', 191)->nullable()->after('content_id');
                }
                if (! Schema::hasColumn('analytics_gbp_publications', 'location_title')) {
                    $table->string('location_title', 255)->nullable()->after('location_name');
                }
            });

            try {
                Schema::table('analytics_gbp_publications', function (Blueprint $table): void {
                    $table->index('location_name', 'analytics_gbp_pub_location_idx');
                });
            } catch (\Throwable) {
                // Index may already exist on re-run.
            }
        }

        // Preserve a previously linked single location when upgrading.
        if (Schema::hasTable('analytics_gbp_settings') && Schema::hasTable('analytics_gbp_locations')) {
            $row = DB::table('analytics_gbp_settings')->where('id', 1)->first();
            if ($row !== null && ! empty($row->location_name)) {
                $account = trim((string) ($row->account_name ?? ''));
                $location = trim((string) $row->location_name);
                if (preg_match('#^locations/(\d+)$#', $location, $matches) === 1) {
                    if (preg_match('#^accounts/\d+$#', $account) === 1) {
                        $location = $account.'/'.$location;
                    }
                } elseif (ctype_digit($location)) {
                    if (preg_match('#^accounts/\d+$#', $account) === 1) {
                        $location = $account.'/locations/'.$location;
                    }
                }
                if (preg_match('#^(accounts/\d+)/locations/\d+$#', $location, $matches) === 1) {
                    $exists = DB::table('analytics_gbp_locations')->where('location_name', $location)->exists();
                    if (! $exists) {
                        DB::table('analytics_gbp_locations')->insert([
                            'account_name' => $matches[1],
                            'location_name' => $location,
                            'title' => ($row->location_title ?? null) ?: null,
                            'address' => null,
                            'is_active' => true,
                            'sort_order' => 0,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('analytics_gbp_publications')) {
            if (Schema::hasColumn('analytics_gbp_publications', 'location_name')) {
                try {
                    Schema::table('analytics_gbp_publications', function (Blueprint $table): void {
                        $table->dropIndex('analytics_gbp_pub_location_idx');
                    });
                } catch (\Throwable) {
                }
                Schema::table('analytics_gbp_publications', function (Blueprint $table): void {
                    if (Schema::hasColumn('analytics_gbp_publications', 'location_title')) {
                        $table->dropColumn('location_title');
                    }
                    if (Schema::hasColumn('analytics_gbp_publications', 'location_name')) {
                        $table->dropColumn('location_name');
                    }
                });
            }
        }
        Schema::dropIfExists('analytics_gbp_locations');
    }
};
