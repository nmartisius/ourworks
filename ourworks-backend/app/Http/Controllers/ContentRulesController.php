<?php

namespace App\Http\Controllers;

use App\ContentRules;
use Illuminate\Http\JsonResponse;

class ContentRulesController extends Controller
{
    /**
     * The current content rules. Posting a new work requires agreeing to this version.
     */
    public function __invoke(): JsonResponse
    {
        return response()->json(['data' => [
            'version' => ContentRules::VERSION,
            'html' => ContentRules::html(),
        ]]);
    }
}
