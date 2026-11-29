<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discounts', function (Blueprint $table) {
            // Category sales: ids of the categories the discount is limited to (subcategories count). Null = whole shop.
            $table->json('category_ids')->nullable();
            // The abandoned-cart e-mail (MAIL-03) offers this coupon.
            $table->boolean('abandoned_cart_offer')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('discounts', fn (Blueprint $table) => $table->dropColumn(['category_ids', 'abandoned_cart_offer']));
    }
};
