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
     * Each chapter has an optional author's note before the text and end note
     * after it. Like works, Markdown is stored next to its rendered HTML.
     */
    public function up(): void
    {
        Schema::create('chapters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('title', 200)->nullable();
            $table->text('notes')->nullable();
            $table->text('notes_html')->nullable();
            $table->text('body');
            $table->text('body_html');
            $table->text('end_notes')->nullable();
            $table->text('end_notes_html')->nullable();
            $table->unsignedInteger('word_count')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        // Positions are 1..n within a work. Deferred, so a reorder or a deletion
        // can shift positions one row at a time inside a transaction.
        DB::statement(<<<'SQL'
            ALTER TABLE chapters
                ADD CONSTRAINT chapters_work_position_unique UNIQUE (work_id, position) DEFERRABLE INITIALLY DEFERRED,
                ADD CONSTRAINT chapters_position_positive CHECK (position > 0)
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chapters');
    }
};
