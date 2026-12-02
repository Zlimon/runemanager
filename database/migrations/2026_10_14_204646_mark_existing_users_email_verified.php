<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Grandfather every existing user as verified, so turning on
     * EMAIL_VERIFICATION later doesn't lock out accounts that registered
     * while verification did not exist.
     */
    public function up(): void
    {
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
    }

    /**
     * The original nulls are not recorded, so there is nothing to undo.
     */
    public function down(): void
    {
        //
    }
};
