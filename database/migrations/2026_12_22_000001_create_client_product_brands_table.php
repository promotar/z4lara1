<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('client_product_brands')) {
            return;
        }

        Schema::create('client_product_brands', function (Blueprint $table): void {
            $table->foreignId('product_id')->constrained('store_products')->cascadeOnDelete();
            $table->foreignId('brand_id')->constrained('store_brands')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->primary(['product_id', 'brand_id']);
            $table->index('brand_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_product_brands');
    }
};
