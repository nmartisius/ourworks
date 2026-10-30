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
     * Evidence locks for suspected illegal content. A locked work (locked_at)
     * is hidden and frozen: its author can't change or delete it, and the
     * database refuses to delete it or change its chapters. Each lock keeps a
     * snapshot of the author's account and the content at the time, which
     * outlives the author deleting their account. Only admins can see it.
     */
    public function up(): void
    {
        Schema::table('works', function (Blueprint $table) {
            $table->timestamp('locked_at')->nullable();
        });

        Schema::create('evidence_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->foreignId('report_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason');
            $table->json('author');
            $table->json('content');
            $table->timestamp('released_at')->nullable();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('release_note')->nullable();
            $table->timestamps();
        });

        // Backstops, so no code path can destroy evidence while the lock holds.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION protect_locked_work() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'Work % is locked as evidence and cannot be deleted.', OLD.id USING ERRCODE = 'restrict_violation';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER works_protect_locked
                BEFORE DELETE ON works
                FOR EACH ROW WHEN (OLD.locked_at IS NOT NULL)
                EXECUTE FUNCTION protect_locked_work();

            CREATE OR REPLACE FUNCTION protect_locked_chapters() RETURNS trigger AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM works WHERE id = OLD.work_id AND locked_at IS NOT NULL) THEN
                    RAISE EXCEPTION 'Work % is locked as evidence; its chapters cannot be changed.', OLD.work_id USING ERRCODE = 'restrict_violation';
                END IF;

                RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER chapters_protect_locked
                BEFORE UPDATE OR DELETE ON chapters
                FOR EACH ROW EXECUTE FUNCTION protect_locked_chapters();
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS chapters_protect_locked ON chapters');
        DB::unprepared('DROP FUNCTION IF EXISTS protect_locked_chapters()');
        DB::unprepared('DROP TRIGGER IF EXISTS works_protect_locked ON works');
        DB::unprepared('DROP FUNCTION IF EXISTS protect_locked_work()');
        Schema::dropIfExists('evidence_records');

        Schema::table('works', function (Blueprint $table) {
            $table->dropColumn('locked_at');
        });
    }
};
