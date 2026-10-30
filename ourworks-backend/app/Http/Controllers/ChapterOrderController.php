<?php

namespace App\Http\Controllers;

use App\Http\Resources\ChapterResource;
use App\Models\Chapter;
use App\Models\Work;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChapterOrderController extends Controller
{
    /**
     * Reorder a work's chapters. The request lists every chapter ID in the new order.
     */
    public function update(Request $request, Work $work): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'chapter_ids' => ['required', 'list'],
            'chapter_ids.*' => ['integer', 'distinct'],
        ]);

        $chapters = DB::transaction(function () use ($work, $validated) {
            $work = $work->lockedForUpdate();
            $chapterIds = array_map(intval(...), $validated['chapter_ids']);
            $existingIds = $work->chapters()->pluck('id')->all();

            if (count($chapterIds) !== count($existingIds) || array_diff($chapterIds, $existingIds) !== []) {
                throw ValidationException::withMessages([
                    'chapter_ids' => 'List every chapter of this work exactly once.',
                ]);
            }

            // A query update, so the chapters' text doesn't need loading. The
            // unique (work_id, position) constraint is checked at commit.
            foreach ($chapterIds as $index => $chapterId) {
                Chapter::query()->whereKey($chapterId)->update(['position' => $index + 1]);
            }

            return $work->chapters()->select(Chapter::SUMMARY_COLUMNS)->orderBy('position')->get();
        });

        return ChapterResource::collection($chapters);
    }
}
