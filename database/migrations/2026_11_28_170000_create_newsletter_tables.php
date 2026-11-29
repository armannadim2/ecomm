<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MKT-04: newsletter with double opt-in. A subscriber receives editions only after confirming the e-mail.
        Schema::create('newsletter_subscribers', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->string('email')->unique();
            $table->string('locale', 5)->default('es');
            $table->timestamp('confirmation_sent_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            // Proof of consent (GDPR): hashed IP of the sign-up.
            $table->string('ip_hash', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('newsletters', function (Blueprint $table) {
            $table->id();
            $table->ulid()->unique();
            $table->string('subject');
            $table->string('headline');
            $table->text('intro')->nullable();
            // Featured story
            $table->string('feature_title')->nullable();
            $table->text('feature_body')->nullable();
            $table->string('feature_cta_label', 60)->nullable();
            $table->string('feature_cta_url')->nullable();
            // Up to 3 products of the shop shown as offers: ["product ulid", ...]
            $table->json('product_ulids')->nullable();
            $table->text('extra_body')->nullable();
            $table->string('status', 10)->default('draft'); // draft | sent
            $table->timestamp('sent_at')->nullable();
            $table->unsignedInteger('recipients_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletters');
        Schema::dropIfExists('newsletter_subscribers');
    }
};
