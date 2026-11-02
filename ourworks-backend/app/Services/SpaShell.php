<?php

namespace App\Services;

use Illuminate\Http\Response;
use RuntimeException;

/**
 * The built frontend's index.html, served by Laravel for pages that search
 * engines should be able to read without running JavaScript. Extra tags go
 * into its <head>, and content into <div id="app">, which the app replaces
 * with the real page once it starts.
 */
class SpaShell
{
    public function render(string $head = '', string $body = '', int $status = 200): Response
    {
        $path = config('app.frontend_index');
        $html = is_readable($path) ? file_get_contents($path) : false;

        if ($html === false) {
            throw new RuntimeException("The frontend's index.html was not found at {$path}. Build the frontend, or set FRONTEND_INDEX.");
        }

        // The page's own title and description replace the app's defaults.
        if (str_contains($head, '<title>')) {
            $html = preg_replace('#<title>.*?</title>\s*#s', '', $html, 1);
        }
        if (str_contains($head, '<meta name="description"')) {
            $html = preg_replace('#<meta name="description"[^>]*>\s*#', '', $html, 1);
        }

        $html = str_replace('</head>', $head."\n  </head>", $html);
        $html = str_replace('<div id="app"></div>', '<div id="app">'.$body.'</div>', $html);

        return response($html, $status)->header('Content-Type', 'text/html; charset=UTF-8');
    }
}
