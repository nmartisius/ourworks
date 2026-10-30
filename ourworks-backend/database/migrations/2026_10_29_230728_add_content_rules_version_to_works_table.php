<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Which version of the content rules (ContentRules::VERSION) the author
     * agreed to when posting the work. Null for works from before the rules.
     */
    public function up(): void
    {
        Schema::table('works', function (Blueprint $table) {
            $table->string('content_rules_version', 20)->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('works', function (Blueprint $table) {
            $table->dropColumn('content_rules_version');
        });
    }
};
