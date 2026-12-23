<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lets the till undo a mistaken stamp or redemption. "card_before" holds the card's
     * balance from before the operation, so undoing restores it exactly.
     */
    public function up(): void
    {
        Schema::table('card_activities', function (Blueprint $table) {
            $table->unsignedSmallInteger('bonus')->default(0)->after('quantity');
            $table->json('card_before')->nullable()->after('bonus');
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('card_activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reversed_by');
            $table->dropColumn(['bonus', 'card_before', 'reversed_at']);
        });
    }
};
