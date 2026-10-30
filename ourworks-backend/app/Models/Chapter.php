<?php

namespace App\Models;

use App\Services\MarkdownService;
use Database\Factories\ChapterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['title', 'notes', 'body', 'end_notes'])]
class Chapter extends Model
{
    /** @use HasFactory<ChapterFactory> */
    use HasFactory;

    public const TITLE_MAX = 200;

    public const NOTES_MAX = 10_000;

    public const BODY_MAX = 500_000;

    /**
     * The Markdown fields, each rendered into a matching "_html" column.
     */
    public const MARKDOWN_FIELDS = ['notes', 'body', 'end_notes'];

    /**
     * The columns needed to list chapters without loading their text.
     */
    public const SUMMARY_COLUMNS = ['id', 'work_id', 'position', 'title', 'word_count', 'published_at', 'created_at', 'updated_at'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'word_count' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Append after the work's last chapter. Callers lock the work row first, so positions can't collide.
        static::creating(function (self $chapter): void {
            $chapter->position ??= (self::query()->where('work_id', $chapter->work_id)->max('position') ?? 0) + 1;
        });

        static::saving(function (self $chapter): void {
            $markdown = app(MarkdownService::class);

            foreach (self::MARKDOWN_FIELDS as $field) {
                if ($chapter->isDirty($field)) {
                    $chapter->{$field.'_html'} = $markdown->toHtml($chapter->{$field}, allowImages: true);
                }
            }

            if ($chapter->isDirty('body')) {
                $chapter->body_html ??= '';
                $chapter->word_count = MarkdownService::countWords($chapter->body_html);
            }
        });

        static::saved(function (self $chapter): void {
            if ($chapter->wasChanged(['published_at', 'word_count']) || ($chapter->wasRecentlyCreated && $chapter->isPublished())) {
                $chapter->work->refreshStats();
            }
        });

        static::deleted(function (self $chapter): void {
            $chapter->work->refreshStats();
        });
    }

    /**
     * @return BelongsTo<Work, $this>
     */
    public function work(): BelongsTo
    {
        return $this->belongsTo(Work::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published_at');
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }
}
