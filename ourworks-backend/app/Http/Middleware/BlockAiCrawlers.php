<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockAiCrawlers
{
    /**
     * User agents of crawlers that gather text for AI models or AI answers.
     * Matched case-insensitively anywhere in the User-Agent header.
     */
    private const USER_AGENTS = [
        'GPTBot', 'ChatGPT-User', 'OAI-SearchBot',
        'ClaudeBot', 'Claude-User', 'Claude-SearchBot', 'Claude-Web', 'anthropic-ai',
        'PerplexityBot', 'Perplexity-User',
        'CCBot', 'Bytespider', 'Amazonbot', 'Applebot-Extended',
        'meta-externalagent', 'meta-externalfetcher', 'FacebookBot',
        'cohere-ai', 'cohere-training-data-crawler', 'MistralAI-User',
        'Diffbot', 'ImagesiftBot', 'Omgilibot', 'YouBot', 'AI2Bot', 'Timpibot', 'DuckAssistBot',
    ];

    /**
     * Refuse chapter text to AI crawlers, which robots.txt only asks to stay away.
     * Crawlers that hide who they are need blocking at the edge (e.g. Cloudflare).
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $userAgent = (string) $request->userAgent();

        foreach (self::USER_AGENTS as $crawler) {
            if (stripos($userAgent, $crawler) !== false) {
                abort(403, 'Works on this site may not be read by AI crawlers.');
            }
        }

        return $next($request);
    }
}
