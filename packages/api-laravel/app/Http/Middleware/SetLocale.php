<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    private const SUPPORTED = [
        'en', 'es', 'ca', 'gl', 'eu', 'fr', 'de', 'it', 'pt',
        'zh', 'ar', 'ru', 'ja', 'ko', 'nl', 'pl', 'sv', 'da', 'no',
        'fi', 'cs', 'hu', 'ro', 'tr', 'el', 'hr', 'sk', 'bg', 'sr',
        'uk', 'lt', 'lv', 'et', 'sl', 'mk', 'sq', 'bs', 'hi', 'bn',
        'id', 'ms', 'vi', 'th', 'fa', 'ur', 'sw', 'ta', 'te', 'mr',
        'pa', 'tl', 'he', 'zh-TW', 'am', 'az', 'kk', 'uz', 'my', 'km', 'ne',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->resolveLocale($request);
        app()->setLocale($locale);

        return $next($request);
    }

    private function resolveLocale(Request $request): string
    {
        // 1. Query param ?lang=xx (for testing)
        $query = $request->query('lang');
        if ($query && in_array($query, self::SUPPORTED, true)) {
            return $query;
        }

        // 2. X-Locale header (sent by frontend after user selects language)
        $header = $request->header('X-Locale');
        if ($header && in_array($header, self::SUPPORTED, true)) {
            return $header;
        }

        // 3. Accept-Language header negotiation
        $acceptLang = $request->header('Accept-Language', '');
        foreach (explode(',', $acceptLang) as $part) {
            $tag = strtolower(trim(explode(';', $part)[0]));
            $short = explode('-', $tag)[0];
            if (in_array($tag, self::SUPPORTED, true)) {
                return $tag;
            }
            if (in_array($short, self::SUPPORTED, true)) {
                return $short;
            }
        }

        return config('app.locale', 'en');
    }
}
