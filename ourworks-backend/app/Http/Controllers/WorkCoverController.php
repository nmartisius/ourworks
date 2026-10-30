<?php

namespace App\Http\Controllers;

use App\Http\Resources\WorkResource;
use App\Models\Work;
use App\Services\CoverService;
use Illuminate\Http\Request;

class WorkCoverController extends Controller
{
    public function __construct(private CoverService $covers) {}

    /**
     * Upload or replace a work's cover image.
     */
    public function store(Request $request, Work $work): WorkResource
    {
        $request->validate(['cover' => CoverService::rules()]);

        $previousPath = $work->cover_path;

        $work->cover_path = $this->covers->store($request->file('cover'));
        $work->save();

        $this->covers->delete($previousPath);

        return WorkResource::make($work->load('tags'));
    }

    /**
     * Remove a work's cover image.
     */
    public function destroy(Work $work): WorkResource
    {
        $this->covers->delete($work->cover_path);
        $work->cover_path = null;
        $work->save();

        return WorkResource::make($work->load('tags'));
    }
}
