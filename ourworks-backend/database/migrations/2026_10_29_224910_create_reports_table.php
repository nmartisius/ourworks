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
     * Reports from users about a work, chapter or pseudonym. The reporter is
     * kept only to stop duplicate reports and is never shown to moderators.
     */
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id');
            $table->string('reason', 30);
            $table->text('details')->nullable();
            $table->string('status', 20)->default('open');
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolution_note', 1000)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['subject_type', 'subject_id']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE reports
                ADD CONSTRAINT reports_subject_type_valid CHECK (subject_type IN ('work', 'chapter', 'pseudonym')),
                ADD CONSTRAINT reports_status_valid CHECK (status IN ('open', 'resolved', 'dismissed'))
            SQL);

        // One open report per person per thing; they can report it again once it's been handled.
        DB::statement("CREATE UNIQUE INDEX reports_one_open_per_reporter ON reports (reporter_id, subject_type, subject_id) WHERE status = 'open'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
