<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The secret part of the address of the shop's order screen (the numbers customers
     * watch at the counter). It is created the first time the shop opens the screen.
     */
    public function up(): void
    {
        Schema::table('merchants', function (Blueprint $table) {
            $table->string('display_token', 40)->nullable()->unique()->after('logo_path');
        });
    }

    public function down(): void
    {
        Schema::table('merchants', function (Blueprint $table) {
            $table->dropColumn('display_token');
        });
    }
};
