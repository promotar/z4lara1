<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_header_snippets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('site_id')->constrained('seo_sites')->cascadeOnDelete();
            $table->string('name', 255);
            $table->longText('code');
            $table->boolean('is_active')->default(true);
            $table->string('show_on', 20)->default('all');
            $table->json('targets')->nullable();
            $table->integer('sort_order')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['site_id', 'is_active', 'sort_order'], 'seo_header_snippets_site_active_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_header_snippets');
    }
};
