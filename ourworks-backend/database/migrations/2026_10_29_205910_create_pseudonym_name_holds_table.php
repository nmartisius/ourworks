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
     * A hold keeps a released pseudonym name (after a rename, deletion or account
     * deletion) from being claimed by anyone else until it expires. The user who
     * released it may reclaim it; a null user_id means nobody can.
     */
    public function up(): void
    {
        Schema::create('pseudonym_name_holds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->string('name_skeleton', 30)->unique();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });

        // Backstop so no code path can claim a name another user still holds.
        // Raised as a unique violation, since that is what a held name amounts to.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION enforce_pseudonym_name_holds() RETURNS trigger AS $$
            BEGIN
                IF EXISTS (
                    SELECT 1 FROM pseudonym_name_holds
                    WHERE name_skeleton = pseudonym_skeleton(NEW.name)
                        AND expires_at > (now() AT TIME ZONE 'UTC')
                        AND user_id IS DISTINCT FROM NEW.user_id
                ) THEN
                    RAISE EXCEPTION 'The pseudonym name "%" is reserved.', NEW.name USING ERRCODE = 'unique_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER pseudonyms_enforce_name_holds
                BEFORE INSERT OR UPDATE OF name ON pseudonyms
                FOR EACH ROW EXECUTE FUNCTION enforce_pseudonym_name_holds();
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS pseudonyms_enforce_name_holds ON pseudonyms');
        DB::unprepared('DROP FUNCTION IF EXISTS enforce_pseudonym_name_holds()');
        Schema::dropIfExists('pseudonym_name_holds');
    }
};
