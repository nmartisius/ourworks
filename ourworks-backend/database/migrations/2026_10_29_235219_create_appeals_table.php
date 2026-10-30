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
     * Appeals against moderation decisions: a hidden work (subject_id is the
     * work) or a suspension (subject_id is the account). decision_at is when
     * the appealed decision was made, so each decision can be appealed once.
     * The original reason and moderator are kept, since the decision itself
     * may change later.
     */
    public function up(): void
    {
        Schema::create('appeals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id');
            // For suspensions: the pseudonym it was applied through, which moderators see instead of the account.
            $table->foreignId('pseudonym_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('decision_at');
            $table->string('original_reason', 1000);
            $table->foreignId('original_actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('message');
            $table->string('status', 20)->default('open');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 2000)->nullable();
            $table->timestamps();

            $table->unique(['subject_type', 'subject_id', 'decision_at']);
            $table->index(['status', 'created_at']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE appeals
                ADD CONSTRAINT appeals_subject_type_valid CHECK (subject_type IN ('work', 'suspension')),
                ADD CONSTRAINT appeals_status_valid CHECK (status IN ('open', 'granted', 'upheld'))
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('appeals');
    }
};
