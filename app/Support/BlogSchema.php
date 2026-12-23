<?php

namespace App\Support;

use App\Models\Blog;
use Illuminate\Support\Str;
use Spatie\SchemaOrg\BlogPosting;
use Spatie\SchemaOrg\Schema;

/**
 * Builds the BlogPosting JSON-LD snippet from live blog data.
 *
 * Used on the blog detail page and on the blog listing page so both expose
 * the same complete, valid article schema (headline, description, author,
 * featured image, published/modified dates, publisher, canonical URL).
 */
final class BlogSchema
{
    public static function url(Blog $blog): string
    {
        $canonical = trim((string) ($blog->canonical_url ?? ''));

        if ($canonical !== '' && filter_var($canonical, FILTER_VALIDATE_URL)) {
            return $canonical;
        }

        return route('shop.blog', $blog->slug);
    }

    public static function description(Blog $blog): string
    {
        $description = trim((string) ($blog->meta_description ?? ''));

        if ($description !== '') {
            return $description;
        }

        return trim(Str::limit(trim(strip_tags((string) ($blog->description ?? ''))), 160));
    }

    public static function image(Blog $blog): string
    {
        return $blog->cover_photo
            ? asset('storage/' . $blog->cover_photo)
            : asset('images/og.webp');
    }

    public static function build(Blog $blog): BlogPosting
    {
        $url         = self::url($blog);
        $description = self::description($blog) ?: $blog->title;
        $authorName  = trim((string) ($blog->author ?? ''));

        return Schema::blogPosting()
            ->headline($blog->title)
            ->name($blog->title)
            ->description($description)
            ->image([self::image($blog)])
            ->url($url)
            ->mainEntityOfPage(Schema::webPage()->url($url))
            ->datePublished($blog->created_at->toIso8601String())
            ->dateModified(($blog->updated_at ?? $blog->created_at)->toIso8601String())
            ->inLanguage('en')
            ->author(
                $authorName !== ''
                    ? Schema::person()->name($authorName)
                    : Schema::organization()->name('OpenSesame BD')->url(url('/'))
            )
            ->publisher(
                Schema::organization()
                    ->name('OpenSesame BD')
                    ->url(url('/'))
                    ->logo(Schema::imageObject()->url(asset('images/logo-web.png')))
            );
    }

    public static function render(Blog $blog): string
    {
        return self::build($blog)->toScript();
    }
}
