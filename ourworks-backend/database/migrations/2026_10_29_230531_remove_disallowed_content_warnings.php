<?php

use App\Models\Tag;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The warnings for content the site doesn't allow at all.
     */
    private const WARNINGS = ['Sexual Violence', 'Underage Sexual Content'];

    /**
     * Run the migrations.
     *
     * Remove the warning presets for content the site doesn't allow. Any work
     * carrying one describes such content, so it is hidden for a moderator to
     * review rather than having the warning silently dropped.
     */
    public function up(): void
    {
        $tagIds = DB::table('tags')->where('category', 'warning')->whereIn('name', self::WARNINGS)->pluck('id');
        $workIds = DB::table('tag_work')->whereIn('tag_id', $tagIds)->distinct()->pluck('work_id');

        DB::table('works')->whereIn('id', $workIds)->whereNull('hidden_at')->update([
            'hidden_at' => now(),
            'hidden_reason' => 'This work was tagged with a content warning for content that is not allowed here.',
            'updated_at' => now(),
        ]);

        DB::table('tags')->whereIn('id', $tagIds)->delete();

        Tag::refreshWorkCounts(DB::table('tag_work')->whereIn('work_id', $workIds)->distinct()->pluck('tag_id')->all());
    }

    /**
     * Reverse the migrations.
     *
     * Restores the presets only; works that had them don't get them back.
     */
    public function down(): void
    {
        DB::table('tags')->insertOrIgnore(array_map(fn (string $name): array => [
            'category' => 'warning',
            'name' => $name,
            'created_at' => now(),
            'updated_at' => now(),
        ], self::WARNINGS));
    }
};
