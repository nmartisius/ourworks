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
     * Works with an adult rating are hidden from guests, and readers confirm
     * once that they are 18 or older before opening one. "Not Rated" counts
     * as adult, so leaving a work unrated can't get it past the gate.
     */
    public function up(): void
    {
        Schema::table('tags', function (Blueprint $table) {
            $table->boolean('adult')->default(false);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('adult_confirmed_at')->nullable();
        });

        DB::table('tags')
            ->where('category', 'rating')
            ->whereIn('name', ['Mature', 'Explicit', 'Not Rated'])
            ->update(['adult' => true]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tags', function (Blueprint $table) {
            $table->dropColumn('adult');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('adult_confirmed_at');
        });
    }
};
