<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MKT-02 / MKT-03: coupons (with a code) and automatic discounts (no code), one table.
        Schema::create('discounts', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->string('name');
            // Uppercase code the customer types. Null = automatic discount, applied without a code.
            $table->string('code', 40)->nullable();
            $table->string('type', 20); // percent | fixed | free_shipping
            $table->unsignedTinyInteger('percent')->nullable();
            $table->unsignedInteger('amount_cents')->nullable();
            $table->unsignedInteger('min_subtotal_cents')->default(0);
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('per_customer_limit')->nullable();
            $table->unsignedInteger('times_used')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'starts_at', 'ends_at']);
            $table->index('code');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('discount_id')->nullable()->constrained()->nullOnDelete();
            $table->string('coupon_code', 40)->nullable();
            $table->string('discount_name')->nullable();
            // Money taken off the products (IVA included). Free-shipping coupons just set shipping_cents to 0.
            $table->unsignedInteger('discount_cents')->default(0);
        });

        Schema::table('order_items', function (Blueprint $table) {
            // Share of the order discount in this line; line_total_cents is already net of it.
            $table->unsignedInteger('discount_cents')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('discount_cents'));
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('discount_id');
            $table->dropColumn(['coupon_code', 'discount_name', 'discount_cents']);
        });
        Schema::dropIfExists('discounts');
    }
};
