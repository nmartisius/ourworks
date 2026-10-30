<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NAME = 'Sexual Violence (Non-Graphic)';

    /**
     * Run the migrations.
     *
     * Non-graphic, non-sexualised sexual violence is allowed with this
     * warning; graphic or eroticised depictions remain banned by the
     * content rules.
     */
    public function up(): void
    {
        DB::table('tags')->insertOrIgnore([
            'category' => 'warning',
            'name' => self::NAME,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Reverse the migrations.
     *
     * Removes the warning from any works that use it.
     */
    public function down(): void
    {
        DB::table('tags')->where('category', 'warning')->where('name', self::NAME)->delete();
    }
};
