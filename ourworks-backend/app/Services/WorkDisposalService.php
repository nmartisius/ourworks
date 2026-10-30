<?php

namespace App\Services;

use App\Models\Pseudonym;
use App\Models\Tag;
use App\Models\User;
use App\Models\Work;
use App\Models\WorkImage;
use App\WorkDisposition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class WorkDisposalService
{
    public function __construct(private CoverService $covers, private ChapterImageService $images) {}

    /**
     * Orphan or delete every work credited to the given pseudonyms, before
     * they are deleted. Call inside the transaction that deletes them.
     *
     * Orphaned works move to the orphan account's pseudonym and stay online.
     * Deleted works go with their chapters; pass the returned files to
     * deleteFiles() once the transaction commits. Works locked as evidence
     * are always orphaned, never deleted (their evidence record keeps who
     * posted them).
     *
     * @param  list<int>  $pseudonymIds
     * @return array{covers: list<string>, images: list<string>}
     */
    public function dispose(array $pseudonymIds, WorkDisposition $disposition): array
    {
        $works = Work::query()->whereIn('pseudonym_id', $pseudonymIds);

        // Works locked as evidence must survive, so they are orphaned whatever was chosen.
        (clone $works)
            ->when($disposition === WorkDisposition::Delete, fn (Builder $query) => $query->whereNotNull('locked_at'))
            ->update(['pseudonym_id' => $this->orphanPseudonym()->id]);

        if ($disposition === WorkDisposition::Orphan) {
            return ['covers' => [], 'images' => []];
        }

        return $this->deleteWorks($works);
    }

    /**
     * Delete the matching works with their chapters, keeping tag counts right.
     * Call inside a transaction; pass the returned files to deleteFiles() once it commits.
     *
     * @param  Builder<Work>  $works
     * @return array{covers: list<string>, images: list<string>}
     */
    public function deleteWorks(Builder $works): array
    {
        $workIds = (clone $works)->select('works.id');
        $files = [
            'covers' => (clone $works)->whereNotNull('cover_path')->pluck('cover_path')->all(),
            'images' => WorkImage::query()->whereIn('work_id', $workIds)->pluck('path')->all(),
        ];
        $tagIds = DB::table('tag_work')->whereIn('work_id', $workIds)->distinct()->pluck('tag_id')->all();

        $works->delete();
        Tag::refreshWorkCounts($tagIds);

        return $files;
    }

    /**
     * Delete the image files of works removed by dispose() or deleteWorks().
     *
     * @param  array{covers: list<string>, images: list<string>}  $files
     */
    public function deleteFiles(array $files): void
    {
        foreach ($files['covers'] as $path) {
            $this->covers->delete($path);
        }

        foreach ($files['images'] as $path) {
            $this->images->delete($path);
        }
    }

    /**
     * The orphan account's only pseudonym, which orphaned works are credited to.
     */
    private function orphanPseudonym(): Pseudonym
    {
        return Pseudonym::query()->whereRelation('user', 'email', User::ORPHAN_ACCOUNT_EMAIL)->sole();
    }
}
