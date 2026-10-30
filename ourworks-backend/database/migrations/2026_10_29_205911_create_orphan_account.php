<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The system account that keeps works from deleted accounts online. Its
     * password is random and never stored, and its address uses the reserved
     * .invalid domain, so nobody can sign in or receive mail as it.
     */
    public function up(): void
    {
        $userId = DB::table('users')->insertGetId([
            'email' => User::ORPHAN_ACCOUNT_EMAIL,
            'email_verified_at' => now(),
            'password' => Hash::make(Str::random(64)),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('pseudonyms')->insert([
            'user_id' => $userId,
            'name' => 'orphan_account',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Reverse the migrations.
     *
     * Destructive once works have been orphaned: they would be deleted with it.
     */
    public function down(): void
    {
        DB::table('users')->where('email', User::ORPHAN_ACCOUNT_EMAIL)->delete();
    }
};
