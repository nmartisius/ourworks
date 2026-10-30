<?php

namespace App\Models;

use App\Services\ChapterImageService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;

class WorkImage extends Model
{
    use Prunable;

    public const MAX_PER_WORK = 200;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Work, $this>
     */
    public function work(): BelongsTo
    {
        return $this->belongsTo(Work::class);
    }

    /**
     * Images that none of their work's chapters (drafts included) refer to any
     * more, cleared by the scheduled model:prune command. The grace period
     * covers an image uploaded into a chapter that hasn't been saved yet.
     * Images of works locked as evidence are always kept.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::query()
            ->where('created_at', '<', now()->subDay())
            ->whereRelation('work', 'locked_at', null)
            ->whereNotExists(fn (QueryBuilder $query) => $query
                ->from('chapters')
                ->whereColumn('chapters.work_id', 'work_images.work_id')
                ->where(fn (QueryBuilder $query) => $query
                    ->whereRaw('strpos(chapters.body, work_images.path) > 0')
                    ->orWhereRaw("strpos(coalesce(chapters.notes, ''), work_images.path) > 0")
                    ->orWhereRaw("strpos(coalesce(chapters.end_notes, ''), work_images.path) > 0")));
    }

    /**
     * Delete the file along with the row.
     */
    protected function pruning(): void
    {
        app(ChapterImageService::class)->delete($this->path);
    }
}
