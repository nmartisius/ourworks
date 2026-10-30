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
     * Account roles (UserRole) and suspensions. A suspended account can still
     * sign in, read and delete its own things, but not create or change any.
     * A suspension with no end date lasts until it is lifted.
     *
     * Moderators suspend through a pseudonym and only see the suspension
     * through that same pseudonym, so they can't learn which pseudonyms share
     * an account. suspended_via_pseudonym_id records which one it was.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('user')->index();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('suspended_until')->nullable();
            $table->string('suspension_reason', 1000)->nullable();
            $table->foreignId('suspended_via_pseudonym_id')->nullable()->constrained('pseudonyms')->nullOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE users
                ADD CONSTRAINT users_role_valid CHECK (role IN ('user', 'moderator', 'admin')),
                ADD CONSTRAINT users_suspension_complete CHECK (suspended_at IS NOT NULL OR (suspended_until IS NULL AND suspension_reason IS NULL))
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_valid, DROP CONSTRAINT users_suspension_complete');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('suspended_via_pseudonym_id');
            $table->dropColumn(['role', 'suspended_at', 'suspended_until', 'suspension_reason']);
        });
    }
};
