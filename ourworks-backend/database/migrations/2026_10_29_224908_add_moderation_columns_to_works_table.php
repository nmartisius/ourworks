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
     * A hidden work was taken down by a moderator: only its author (who sees
     * the reason) and moderators can see it, and its tags don't count it.
     */
    public function up(): void
    {
        Schema::table('works', function (Blueprint $table) {
            $table->timestamp('hidden_at')->nullable();
            $table->string('hidden_reason', 1000)->nullable();
        });

        DB::statement('ALTER TABLE works ADD CONSTRAINT works_hidden_has_reason CHECK ((hidden_at IS NULL) = (hidden_reason IS NULL))');

        // The public listing now skips hidden works as well as drafts.
        DB::statement('DROP INDEX works_published_updated_index');
        DB::statement('CREATE INDEX works_published_updated_index ON works (content_updated_at DESC, id DESC) WHERE published_at IS NOT NULL AND hidden_at IS NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX works_published_updated_index');
        DB::statement('CREATE INDEX works_published_updated_index ON works (content_updated_at DESC, id DESC) WHERE published_at IS NOT NULL');
        DB::statement('ALTER TABLE works DROP CONSTRAINT works_hidden_has_reason');

        Schema::table('works', function (Blueprint $table) {
            $table->dropColumn(['hidden_at', 'hidden_reason']);
        });
    }
};
