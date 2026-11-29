<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MKT-03: scheduled sale prices. While a sale runs, price_cents holds the sale price and
        // compare_at_price_cents the normal one (shown struck through); the originals are kept here to restore them.
        Schema::table('product_variants', function (Blueprint $table) {
            $table->unsignedInteger('sale_price_cents')->nullable();
            $table->timestamp('sale_starts_at')->nullable();
            $table->timestamp('sale_ends_at')->nullable();
            $table->unsignedInteger('sale_original_price_cents')->nullable();
            $table->unsignedInteger('sale_original_compare_at_cents')->nullable();

            $table->index('sale_price_cents');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropIndex(['sale_price_cents']);
            $table->dropColumn(['sale_price_cents', 'sale_starts_at', 'sale_ends_at', 'sale_original_price_cents', 'sale_original_compare_at_cents']);
        });
    }
};
