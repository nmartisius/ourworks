<?php

namespace App\Http\Controllers;

use App\Services\TurnstileService;
use Illuminate\Http\JsonResponse;

class PublicConfigController extends Controller
{
    /**
     * Settings the frontend needs before anyone signs in.
     */
    public function __invoke(TurnstileService $turnstile): JsonResponse
    {
        return response()->json(['data' => [
            'turnstile_site_key' => $turnstile->enabled() ? config('services.turnstile.site_key') : null,
            'discord_invite_url' => config('services.discord.invite_url') ?: null,
        ]]);
    }
}
