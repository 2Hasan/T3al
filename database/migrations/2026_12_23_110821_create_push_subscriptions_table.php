<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phones that asked to be told when an order is ready. Each row is one browser that
     * allowed notifications on a customer's card page.
     */
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loyalty_card_id')->constrained()->cascadeOnDelete();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->index();
            $table->string('public_key', 120);
            $table->string('auth_token', 60);
            $table->string('locale', 5)->default('ar');
            $table->timestamps();

            // One phone can follow its cards at several shops, once per card.
            $table->unique(['loyalty_card_id', 'endpoint_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
