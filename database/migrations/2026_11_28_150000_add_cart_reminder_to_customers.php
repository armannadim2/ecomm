<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** MAIL-03: when the saved cart last changed, in which language, and when it was last reminded. */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->timestamp('saved_cart_at')->nullable()->after('saved_cart');
            $table->string('saved_cart_locale', 5)->nullable()->after('saved_cart_at');
            $table->timestamp('cart_reminder_sent_at')->nullable()->after('saved_cart_locale');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['saved_cart_at', 'saved_cart_locale', 'cart_reminder_sent_at']);
        });
    }
};
