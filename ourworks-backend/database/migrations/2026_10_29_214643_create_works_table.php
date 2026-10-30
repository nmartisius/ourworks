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
     * A work is credited to one pseudonym. The database refuses to delete a
     * pseudonym that still has works, so they are only ever removed or
     * orphaned deliberately, by WorkDisposalService.
     *
     * The rating and content warnings are tags, like everything else that
     * describes a work. Markdown fields are stored alongside their rendered,
     * sanitized HTML.
     *
     * word_count, chapter_count and content_updated_at cover published
     * chapters only and are kept in sync by the Chapter model.
     */
    public function up(): void
    {
        Schema::create('works', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pseudonym_id')->index()->constrained()->restrictOnDelete();
            $table->string('title', 200);
            $table->text('summary')->nullable();
            $table->text('summary_html')->nullable();
            $table->string('language', 35)->default('en');
            $table->string('cover_path')->nullable();
            $table->unsignedSmallInteger('expected_chapters')->nullable();
            $table->unsignedInteger('word_count')->default(0);
            $table->unsignedSmallInteger('chapter_count')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('content_updated_at')->nullable();
            $table->timestamps();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE works
                ADD CONSTRAINT works_title_not_blank CHECK (btrim(title) <> ''),
                ADD CONSTRAINT works_expected_chapters_positive CHECK (expected_chapters IS NULL OR expected_chapters > 0),
                ADD CONSTRAINT works_published_have_chapters CHECK (published_at IS NULL OR chapter_count > 0)
            SQL);

        // The public listing: published works, most recently updated first.
        DB::statement('CREATE INDEX works_published_updated_index ON works (content_updated_at DESC, id DESC) WHERE published_at IS NOT NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('works');
    }
};
