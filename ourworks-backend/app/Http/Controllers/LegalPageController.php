<?php

namespace App\Http\Controllers;

use App\LegalPage;
use Illuminate\Http\JsonResponse;

class LegalPageController extends Controller
{
    /**
     * One of the legal pages: terms, privacy or legal-notice.
     */
    public function __invoke(LegalPage $page): JsonResponse
    {
        return response()->json(['data' => [
            'page' => $page->value,
            'title' => $page->title(),
            'version' => $page->version(),
            'html' => $page->html(),
        ]]);
    }
}
