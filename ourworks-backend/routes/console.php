<?php

use App\Models\Tag;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Clears expired pseudonym name holds, unused tags and unused chapter images, among any other prunable models.
Schedule::command('model:prune')->daily();

// Tag work counts are kept current as works change; this repairs any drift from concurrent edits.
Schedule::call(fn () => Tag::refreshWorkCounts())->daily()->name('recount-tag-works');

// Expired sessions and rate-limit entries hold IP addresses and emails; the privacy policy says they don't linger.
Schedule::command('privacy:prune')->hourly();
