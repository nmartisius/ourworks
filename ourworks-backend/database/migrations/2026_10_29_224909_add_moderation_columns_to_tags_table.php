<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * canonical_id makes a tag a synonym: it was merged into the canonical
     * tag, has no works of its own, and anyone using its name gets the
     * canonical tag instead. official_override lets moderators make a tag
     * official regardless of its work count (true) or never suggest it (false).
     */
    public function up(): void
    {
        Schema::table('tags', function (Blueprint $table) {
            $table->foreignId('canonical_id')->nullable()->index()->constrained('tags')->cascadeOnDelete();
            $table->boolean('official_override')->nullable();
        });

        DB::statement('ALTER TABLE tags ADD CONSTRAINT tags_not_own_synonym CHECK (canonical_id IS DISTINCT FROM id)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE tags DROP CONSTRAINT tags_not_own_synonym');

        Schema::table('tags', function (Blueprint $table) {
            $table->dropConstrainedForeignId('canonical_id');
            $table->dropColumn('official_override');
        });
    }
};
