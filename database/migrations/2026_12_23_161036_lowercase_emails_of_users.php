<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Emails are compared in small letters from now on. An address that exists twice, once
     * with capitals, is left as it is.
     */
    public function up(): void
    {
        DB::table('users')->orderBy('id')->each(function (object $user): void {
            $email = mb_strtolower(trim($user->email));

            if ($email === $user->email || DB::table('users')->where('email', $email)->where('id', '!=', $user->id)->exists()) {
                return;
            }

            DB::table('users')->where('id', $user->id)->update(['email' => $email]);
        });
    }

    /**
     * The letters as they were typed are not kept, and nothing depends on them.
     */
    public function down(): void
    {
        //
    }
};
