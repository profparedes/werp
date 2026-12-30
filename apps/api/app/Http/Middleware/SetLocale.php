<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the request locale from `Accept-Language` and applies it to the
 * application before validation/controllers run.
 *
 * Supported locales: `pt_BR` (default) and `en`. The header may be a simple
 * tag (`en`, `en-US`, `pt-BR`) or a quality-weighted list
 * (`pt-BR,pt;q=0.9,en;q=0.8`). Missing/unknown tags keep the configured
 * default locale captured at boot (`app.default_locale`).
 *
 * Every API request runs this middleware and sets the locale explicitly, so
 * no locale leaks between requests (Octane/tests).
 */
final class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale($this->resolveLocale($request));

        return $next($request);
    }

    private function resolveLocale(Request $request): string
    {
        $default = (string) config('app.default_locale', 'pt_BR');
        $header = $request->headers->get('Accept-Language');

        if (! is_string($header) || trim($header) === '') {
            return $default;
        }

        $candidates = [];

        foreach (explode(',', $header) as $index => $part) {
            $segments = explode(';', $part);
            $tag = strtolower(trim((string) array_shift($segments)));
            $tag = str_replace('_', '-', $tag);

            if ($tag === '') {
                continue;
            }

            $quality = 1.0;

            foreach ($segments as $segment) {
                $segment = trim($segment);

                if (str_starts_with(strtolower($segment), 'q=')) {
                    $raw = trim(substr($segment, 2));

                    if (is_numeric($raw)) {
                        $quality = (float) $raw;
                    }
                }
            }

            if ($quality <= 0.0) {
                continue;
            }

            $candidates[] = [
                'tag' => $tag,
                'quality' => $quality,
                'order' => $index,
            ];
        }

        usort($candidates, static function (array $a, array $b): int {
            if ($a['quality'] === $b['quality']) {
                return $a['order'] <=> $b['order'];
            }

            return $b['quality'] <=> $a['quality'];
        });

        foreach ($candidates as $candidate) {
            $tag = $candidate['tag'];

            if ($tag === 'en' || str_starts_with($tag, 'en-')) {
                return 'en';
            }

            if ($tag === 'pt' || str_starts_with($tag, 'pt-')) {
                return 'pt_BR';
            }
        }

        return $default;
    }
}
