<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('quick_contact_settings')) {
            return;
        }

        Schema::create('quick_contact_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('enabled')->default(true);
            $table->string('whatsapp_url', 500)->nullable();
            $table->string('location_url', 500)->nullable();
            $table->string('popup_text_ar', 500)->nullable();
            $table->string('popup_text_en', 500)->nullable();
            $table->timestamps();
        });

        DB::table('quick_contact_settings')->insert([
            'id' => 1,
            'enabled' => true,
            'whatsapp_url' => null,
            'location_url' => null,
            'popup_text_ar' => null,
            'popup_text_en' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // The owned table is removed only through the explicit plugin purge flow.
    }
};
