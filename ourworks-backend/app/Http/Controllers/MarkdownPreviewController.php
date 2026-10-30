<?php

namespace App\Http\Controllers;

use App\Models\Chapter;
use App\Services\MarkdownService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MarkdownPreviewController extends Controller
{
    /**
     * Render Markdown exactly as a saved summary or chapter would be, for the
     * editor's preview, so the author never sees a different result after saving.
     * Send "images" for chapter text, where uploaded images are shown.
     */
    public function __invoke(Request $request, MarkdownService $markdown): JsonResponse
    {
        $validated = $request->validate([
            'markdown' => ['present', 'nullable', 'string', 'max:'.Chapter::BODY_MAX],
            'images' => ['sometimes', 'boolean'],
        ]);

        $html = $markdown->toHtml($validated['markdown'], allowImages: $request->boolean('images')) ?? '';

        return response()->json(['data' => [
            'html' => $html,
            'word_count' => MarkdownService::countWords($html),
        ]]);
    }
}
