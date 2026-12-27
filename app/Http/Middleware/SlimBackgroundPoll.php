<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The panels' live check (partials.auto-refresh) asks for the open page every
 * few seconds only to see whether anything on it has changed. It throws away
 * the page's head, scripts, styles and Livewire's own attributes before it
 * compares, and those are most of the page — so for that check they are left
 * out here, and a school's connection carries a quarter of what it did.
 *
 * Only a request with the check's own header is touched; a page someone opens
 * is sent exactly as it was.
 */
class SlimBackgroundPoll
{
    public const HEADER = 'X-SuperLMS-Background-Poll';

    private const DROP = [
        '~<head\b.*?</head>~is',
        '~<script\b.*?</script>~is',
        '~<style\b.*?</style>~is',
        '~\swire:(?:snapshot|effects)="[^"]*"~i',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET') && $request->headers->has(self::HEADER)
            && $response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')
            && is_string($html = $response->getContent())) {
            // null: a page too big for the pattern — sent whole, as before.
            $slim = preg_replace(self::DROP, '', $html);
            if (is_string($slim)) {
                $response->setContent($slim);
            }
        }

        return $response;
    }
}
