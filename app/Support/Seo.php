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
     * The first H1 inside the content is preserved (and the page's own heading
     * is demoted by the view) so H1 is fully supported while every page still
     * keeps exactly one H1. Any extra H1s in the same block become H2.
     */
    public static function content(?string $html, bool $singleH1 = true): string
    {
        $html = trim((string) $html);

        if ($html === '') {
            return '';
        }

        if (! $singleH1) {
            return $html;
        }

        $keepCurrentH1 = false;
        $usedH1        = false;

        return (string) preg_replace_callback(
            '/<(\/?)h1(\s[^>]*)?>/i',
            static function (array $match) use (&$keepCurrentH1, &$usedH1): string {
                if ($match[1] === '/') {
                    if ($keepCurrentH1) {
                        $keepCurrentH1 = false;

                        return '</h1>';
                    }

                    return '</h2>';
                }

                if (! $usedH1) {
                    $usedH1        = true;
                    $keepCurrentH1 = true;

                    return $match[0];
                }

                $keepCurrentH1 = false;

                return '<h2' . ($match[2] ?? '') . '>';
            },
            $html
        );
    }

    /**
     * Whether sanitised content actually contains an H1 heading.
     */
    public static function hasH1(?string $html): bool
    {
        return (bool) preg_match('/<h1(?:\s[^>]*)?>/i', (string) $html);
    }

    /**
     * Re-level headings inside admin/CMS HTML so a content fragment never
     * introduces another H1 or skips levels (H1 -> H4 etc.).
     *
     * Heading hierarchy is normalised sequentially starting at $baseLevel
     * (H1 -> H2, nested headings H2 -> H3, ...). When a tag changes, the
     * original Bootstrap heading class (h3, h4, ...) is added so the visual
     * size of the content stays exactly as the admin designed it.
     */
    public static function normalizeHeadings(?string $html, int $baseLevel = 2): string
    {
        $html = (string) $html;

        if ($html === '' || ! preg_match('/<h[1-6]\b/i', $html)) {
            return $html;
        }

        $base  = max(1, min(6, $baseLevel));
        $stack = [];

        return (string) preg_replace_callback(
            '#<h([1-6])([^>]*)>(.*?)</h\1>#is',
            static function (array $match) use (&$stack, $base): string {
                $level = (int) $match[1];

                while ($stack !== [] && $level <= $stack[array_key_last($stack)]['original']) {
                    array_pop($stack);
                }

                $target = $stack === []
                    ? $base
                    : min(6, $stack[array_key_last($stack)]['target'] + 1);

                $stack[] = ['original' => $level, 'target' => $target];

                if ($target === $level) {
                    return $match[0];
                }

                $attributes = (string) $match[2];
                $sizeClass  = 'h' . $level;

                if (preg_match('/\bclass=(["\'])(.*?)\1/is', $attributes)) {
                    $attributes = (string) preg_replace_callback(
                        '/\bclass=(["\'])(.*?)\1/is',
                        static function (array $classMatch) use ($sizeClass): string {
                            $classes = preg_split('/\s+/', trim($classMatch[2])) ?: [];

                            if (! in_array($sizeClass, $classes, true)) {
                                array_unshift($classes, $sizeClass);
                            }

                            return 'class=' . $classMatch[1] . implode(' ', $classes) . $classMatch[1];
                        },
                        $attributes,
                        1
                    );
                } else {
                    $attributes .= ' class="' . $sizeClass . '"';
                }

                return '<h' . $target . $attributes . '>' . $match[3] . '</h' . $target . '>';
            },
            $html
        );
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
