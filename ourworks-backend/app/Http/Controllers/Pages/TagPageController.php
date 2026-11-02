<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Models\Tag;
use App\Services\SpaShell;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class TagPageController extends Controller
{
    /**
     * How many works a tag's page lists; the app pages through the rest.
     */
    private const MAX_WORKS = 50;

    /**
     * A tag's page with the summaries of works guests can open, so searches
     * for a fandom, pairing or trope can land here. Only summaries and tags,
     * never chapter text (see WorkPageController).
     *
     * Synonyms redirect to the tag they were merged into. Adult tags, and
     * tags with nothing a guest can open, get the plain app, not indexed.
     */
    public function __invoke(SpaShell $shell, int $id): Response|RedirectResponse
    {
        $tag = Tag::query()->find($id);
        $site = rtrim(config('app.frontend_url'), '/');

        if ($tag === null) {
            return $shell->render('<meta name="robots" content="noindex">', status: 404);
        }

        if ($tag->canonical_id !== null) {
            return redirect()->to("{$site}/tags/{$tag->canonical_id}", 301);
        }

        $guestWorks = $tag->works()->visible()->withoutAdultContent();
        $total = $tag->adult ? 0 : $guestWorks->count();

        if ($total === 0) {
            return $shell->render('<meta name="robots" content="noindex">');
        }

        $works = $guestWorks
            ->with(['pseudonym', 'tags'])
            ->orderByDesc('content_updated_at')
            ->limit(self::MAX_WORKS)
            ->get();
        $description = 'Read '.number_format($total).' fan fiction '.Str::plural('work', $total)
            ." tagged \u{201C}{$tag->name}\u{201D} on ".config('app.name').'.';

        return $shell->render(
            view('pages.tag-head', [
                'tag' => $tag,
                'url' => "{$site}/tags/{$tag->id}",
                'description' => $description,
            ])->render(),
            view('pages.tag-body', ['tag' => $tag, 'works' => $works, 'total' => $total])->render(),
        );
    }
}
