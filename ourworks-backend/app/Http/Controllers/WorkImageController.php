<?php

namespace App\Http\Controllers;

use App\Models\Work;
use App\Models\WorkImage;
use App\Services\ChapterImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class WorkImageController extends Controller
{
    /**
     * Upload an image to use in the work's chapters. The response's URL goes
     * into the chapter's Markdown as ![description](url).
     */
    public function store(Request $request, Work $work, ChapterImageService $images): JsonResponse
    {
        $request->validate(['image' => ChapterImageService::rules()]);

        $path = $images->store($request->file('image'));

        try {
            $image = DB::transaction(function () use ($work, $path, $images): WorkImage {
                $work = $work->lockedForUpdate();

                if (WorkImage::query()->where('work_id', $work->id)->count() >= WorkImage::MAX_PER_WORK) {
                    throw ValidationException::withMessages([
                        'image' => 'A work can have at most '.WorkImage::MAX_PER_WORK.' images.',
                    ]);
                }

                [$width, $height] = $images->dimensions($path);

                $image = new WorkImage;
                $image->work()->associate($work);
                $image->path = $path;
                $image->width = $width;
                $image->height = $height;
                $image->save();

                return $image;
            });
        } catch (Throwable $exception) {
            $images->delete($path); // The upload never got a row, so nothing else would remove it.

            throw $exception;
        }

        return response()->json(['data' => [
            'id' => $image->id,
            'url' => $images->url($image->path),
            'width' => $image->width,
            'height' => $image->height,
        ]], 201);
    }
}
