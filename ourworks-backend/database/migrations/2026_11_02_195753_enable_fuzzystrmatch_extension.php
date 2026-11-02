<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Levenshtein distance, so tag suggestions can forgive typos. A trusted
     * extension: the database's owner can enable it without superuser rights.
     */
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS fuzzystrmatch');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP EXTENSION IF EXISTS fuzzystrmatch');
    }
};
