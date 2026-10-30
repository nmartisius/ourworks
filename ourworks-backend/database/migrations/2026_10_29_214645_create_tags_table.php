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
     * Tags are grouped into categories (TagCategory). In the open categories,
     * any name is a tag: it is created the first time someone uses it, and
     * the first spelling used becomes the displayed one. The rating and
     * warning categories are closed: their tags are the presets below.
     *
     * work_count counts published works only, and decides when an open tag
     * is popular enough to be suggested (Tag::OFFICIAL_THRESHOLD).
     */
    public function up(): void
    {
        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('category', 20);
            $table->string('name', 100);
            $table->string('name_normalized', 100)->storedAs('lower(name)');
            $table->unsignedInteger('work_count')->default(0);
            $table->timestamps();

            $table->unique(['category', 'name_normalized']);
        });

        // Trimmed, single-spaced, and comma-free so tag lists can be comma-separated.
        DB::statement(<<<'SQL'
            ALTER TABLE tags
                ADD CONSTRAINT tags_category_valid CHECK (category IN ('rating', 'warning', 'fandom', 'pairing', 'character', 'freeform')),
                ADD CONSTRAINT tags_name_format CHECK (
                    char_length(name) BETWEEN 1 AND 100
                    AND name = btrim(name)
                    AND name !~ '[,[:cntrl:]]'
                    AND name !~ '\s{2,}'
                )
            SQL);

        // Suggestions match a typed prefix within one category.
        DB::statement('CREATE INDEX tags_suggestions_index ON tags (category, name_normalized text_pattern_ops)');

        Schema::create('tag_work', function (Blueprint $table) {
            $table->foreignId('work_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->index()->constrained()->cascadeOnDelete();

            $table->primary(['work_id', 'tag_id']);
        });

        $presets = [
            'rating' => ['General Audiences', 'Teen and Up', 'Mature', 'Explicit', 'Not Rated'],
            'warning' => [
                'No Warnings Apply',
                'Author Chose Not to Warn',
                'Graphic Violence',
                'Major Character Death',
                'Sexual Violence',
                'Underage Sexual Content',
                'Self-Harm and Suicide',
            ],
        ];

        foreach ($presets as $category => $names) {
            DB::table('tags')->insert(array_map(fn (string $name): array => [
                'category' => $category,
                'name' => $name,
                'created_at' => now(),
                'updated_at' => now(),
            ], $names));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tag_work');
        Schema::dropIfExists('tags');
    }
};
