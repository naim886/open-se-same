<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Central place for technical SEO rules: canonical URLs, robots directives,
 * metadata fallbacks and rich SEO content sanitising.
 */
final class Seo
{
    public const TITLE_MAX = 60;

    public const DESCRIPTION_MAX = 160;

    /**
     * Canonical URL for the current request.
     *
     * - an explicit per-page override always wins (when it is a valid URL)
     * - tracking/filter/sort parameters are dropped
     * - pagination is preserved so page 2+ keeps a self-referencing canonical
     */
    public static function canonical(?string $override = null): string
    {
        $override = trim((string) $override);

        if ($override !== '' && filter_var($override, FILTER_VALIDATE_URL)) {
            return self::normaliseUrl($override);
        }

        $request = request();
        $url     = $request->url(); // scheme + host + path, without the query string

        $page = $request->query('page');

        if ($page !== null && ctype_digit((string) $page) && (int) $page > 1) {
            $url .= '?page=' . (int) $page;
        }

        return self::normaliseUrl($url);
    }

    /**
     * Robots directive. Commerce/account pages stay out of the index while
     * still being crawlable through links.
     */
    public static function robots(): string
    {
        $path = trim(request()->path(), '/');

        $blocked = [
            'search',
            'cart',
            'checkout',
            'order-success',
            'order-placed',
            'track-order',
            'payment',
            'account',
            'login',
            'register',
            'password',
        ];

        foreach ($blocked as $segment) {
            if ($path === $segment || str_starts_with($path, $segment . '/')) {
                return 'noindex, follow';
            }
        }

        return 'index, follow';
    }

    /**
     * Title built from the admin value when present, otherwise the fallback,
     * trimmed to a sensible length for the SERP.
     */
    public static function title(?string $custom, ?string $fallback = null): string
    {
        $title = trim((string) ($custom ?: $fallback ?: config('app.name', 'OpenSesame BD')));

        return Str::limit(preg_replace('/\s+/', ' ', strip_tags($title)) ?? '', 70, '');
    }

    /**
     * Meta description built from the admin value, then a plain-text fallback,
     * then a generated sentence.
     */
    public static function description(?string $custom, ?string $fallback = null, ?string $generated = null): string
    {
        $text = $custom ?: $fallback ?: $generated ?: '';

        $text = trim(preg_replace('/\s+/', ' ', strip_tags((string) $text)) ?? '');

        return Str::limit($text, self::DESCRIPTION_MAX, '');
    }

    /**
     * Render stored rich SEO content safely for the page body.
     *
     * `$singleH1` demotes any H1 inside the content to H2 so pages that already
     * have their own H1 (homepage, category, brand) keep exactly one H1.
     */
    public static function content(?string $html, bool $singleH1 = true): string
    {
        $html = trim((string) $html);

        if ($html === '') {
            return '';
        }

        if ($singleH1) {
            $html = (string) preg_replace('/<(\/?)h1(\s[^>]*)?>/i', '<$1h2$2>', $html);
        }

        return $html;
    }

    private static function normaliseUrl(string $url): string
    {
        $url = preg_replace('/#.*$/', '', $url) ?? $url;
        $url = rtrim($url, '/');

        // Keep the root slash: https://example.com/ is the canonical homepage.
        if (preg_match('#^https?://[^/]+$#', $url)) {
            return $url . '/';
        }

        return $url === '' ? url('/') : $url;
    }
}
