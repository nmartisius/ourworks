<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Models\Tag;
use App\Models\Work;
use App\Services\CoverService;
use App\Services\SpaShell;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class WorkPageController extends Controller
{
    /**
     * A work's page with its title, summary and tags already in the HTML, so
     * search engines and link previews can read them. Never the chapter text:
     * writers may not want it read by crawlers (see RobotsController).
     *
     * Rendered as a guest sees the work; the app shows the signed-in view.
     * Works a guest can't open get the plain app, marked not to be indexed.
     */
    public function __invoke(SpaShell $shell, int $id): Response
    {
        $work = Work::query()->with(['tags', 'pseudonym'])->find($id);
        $access = $work === null ? null : Gate::forUser(null)->inspect('view', $work);

        if ($access === null || $access->denied()) {
            return $shell->render(
                '<meta name="robots" content="noindex">',
                status: $access === null || $access->status() === 404 ? 404 : 200,
            );
        }

        $url = rtrim(config('app.frontend_url'), '/')."/works/{$work->id}";
        $description = Str::limit(Str::squish(strip_tags((string) $work->summary_html)), 160)
            ?: "{$work->title} by {$work->pseudonym->name}";

        $tagGroups = $work->tags
            ->sortBy(fn (Tag $tag): string => $tag->category->sortOrder().':'.$tag->name_normalized)
            ->groupBy(fn (Tag $tag): string => $tag->category->label());

        return $shell->render(
            view('pages.work-head', [
                'work' => $work,
                'url' => $url,
                'description' => $description,
                'coverUrl' => app(CoverService::class)->url($work->cover_path),
            ])->render(),
            view('pages.work-body', ['work' => $work, 'tagGroups' => $tagGroups])->render(),
        );
    }
}
