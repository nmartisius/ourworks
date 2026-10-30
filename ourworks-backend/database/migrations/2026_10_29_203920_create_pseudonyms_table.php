<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Collapses a name to its visual "skeleton" so look-alikes compare equal:
        // case, separators, I/l/1, 0/O, rn/m, vv/w and cl/d. "Inkwell", "lnk_we11"
        // and "INK-WELL" all share the skeleton "lnkwell".
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION pseudonym_skeleton(name text) RETURNS text
                LANGUAGE sql IMMUTABLE STRICT PARALLEL SAFE
                RETURN replace(replace(replace(translate(lower(name), '01i_-', 'oll'), 'rn', 'm'), 'vv', 'w'), 'cl', 'd');
            SQL);

        Schema::create('pseudonyms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index()->constrained()->cascadeOnDelete();
            $table->string('name', 30);
            $table->string('name_skeleton', 30)->storedAs('pseudonym_skeleton(name)')->unique();
            $table->string('avatar_path')->nullable();
            $table->timestamp('renamed_at')->nullable();
            $table->timestamps();
        });

        // Letters and digits, optionally joined by single "_" or "-" separators.
        DB::statement(<<<'SQL'
            ALTER TABLE pseudonyms ADD CONSTRAINT pseudonyms_name_format
                CHECK (char_length(name) BETWEEN 3 AND 30 AND name ~ '^[A-Za-z0-9]+([_-][A-Za-z0-9]+)*$')
            SQL);

        // Backstop for the per-user limit. Locking the owning user row serializes
        // concurrent inserts, so parallel requests can't slip past the count.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION enforce_pseudonym_limit() RETURNS trigger AS $$
            BEGIN
                PERFORM 1 FROM users WHERE id = NEW.user_id FOR UPDATE;

                IF (SELECT count(*) FROM pseudonyms WHERE user_id = NEW.user_id AND id <> NEW.id) >= 5 THEN
                    RAISE EXCEPTION 'A user may not have more than 5 pseudonyms.' USING ERRCODE = 'check_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER pseudonyms_enforce_limit
                BEFORE INSERT OR UPDATE OF user_id ON pseudonyms
                FOR EACH ROW EXECUTE FUNCTION enforce_pseudonym_limit();
            SQL);

        // Every account must always have a pseudonym. The check is deferred to
        // commit, so a user and their first pseudonym can be inserted together.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION ensure_user_has_pseudonym() RETURNS trigger AS $$
            DECLARE
                target_user_id bigint;
            BEGIN
                IF TG_TABLE_NAME = 'users' THEN
                    target_user_id := NEW.id;
                ELSE
                    target_user_id := OLD.user_id;
                END IF;

                IF EXISTS (SELECT 1 FROM users WHERE id = target_user_id)
                    AND NOT EXISTS (SELECT 1 FROM pseudonyms WHERE user_id = target_user_id) THEN
                    RAISE EXCEPTION 'Every account must have at least one pseudonym.' USING ERRCODE = 'check_violation';
                END IF;

                RETURN NULL;
            END;
            $$ LANGUAGE plpgsql;

            CREATE CONSTRAINT TRIGGER users_require_pseudonym
                AFTER INSERT ON users
                DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW EXECUTE FUNCTION ensure_user_has_pseudonym();

            CREATE CONSTRAINT TRIGGER pseudonyms_keep_at_least_one
                AFTER DELETE OR UPDATE OF user_id ON pseudonyms
                DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW EXECUTE FUNCTION ensure_user_has_pseudonym();
            SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS users_require_pseudonym ON users');
        Schema::dropIfExists('pseudonyms');
        DB::unprepared('DROP FUNCTION IF EXISTS ensure_user_has_pseudonym()');
        DB::unprepared('DROP FUNCTION IF EXISTS enforce_pseudonym_limit()');
        DB::unprepared('DROP FUNCTION IF EXISTS pseudonym_skeleton(text)');
    }
};
