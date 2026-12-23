<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When the owner put the list of first steps away, for example because the shop has no
     * team to invite.
     */
    public function up(): void
    {
        Schema::table('merchants', function (Blueprint $table): void {
            $table->timestamp('first_steps_hidden_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('merchants', function (Blueprint $table): void {
            $table->dropColumn('first_steps_hidden_at');
        });
    }
};
