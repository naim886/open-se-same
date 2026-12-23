<?php

namespace App\Console\Commands;

use App\Models\Blog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL as UrlFacade;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\Tags\Url;

class GenerateSitemap extends Command
{
    protected $signature   = 'sitemap:generate
                                {--url= : Base URL to use in the sitemap (defaults to SITEMAP_BASE_URL / APP_URL)}
                                {--path= : Output file path (defaults to public/sitemap.xml)}';
    protected $description = 'Generate sitemap.xml covering all public frontend URLs';

    public function handle(): int
    {
        $baseUrl = trim((string) ($this->option('url') ?: config('app.sitemap_base_url') ?: config('app.url')));

        // Never publish local/.test URLs in production even if APP_URL was not updated.
        $looksLocal = $baseUrl === ''
            || str_contains($baseUrl, '.test')
            || str_contains($baseUrl, 'localhost')
            || str_contains($baseUrl, '127.0.0.1');

        if (app()->environment('production') && $looksLocal) {
            $baseUrl = 'https://opensesame.com.bd';
        }

        $baseUrl = rtrim($baseUrl, '/');

        if ($baseUrl !== '') {
            UrlFacade::forceRootUrl($baseUrl);
            UrlFacade::forceScheme(parse_url($baseUrl, PHP_URL_SCHEME) ?: 'https');
        }

        $this->info('');
        $this->info('  OpenSesame BD - Sitemap Generator');
        $this->info('  Base URL: ' . $baseUrl);

        $sitemap = Sitemap::create();
        $count   = 0;

        // Static pages
        $statics = [
            ['url' => route('shop.home'),        'priority' => 1.0, 'freq' => Url::CHANGE_FREQUENCY_DAILY],
            ['url' => route('shop.products'),     'priority' => 1.0, 'freq' => Url::CHANGE_FREQUENCY_DAILY],
            ['url' => route('shop.offer'),        'priority' => 0.8, 'freq' => Url::CHANGE_FREQUENCY_DAILY],
            ['url' => route('shop.flash-sale'),   'priority' => 0.7, 'freq' => Url::CHANGE_FREQUENCY_DAILY],
            ['url' => route('shop.blogs'),        'priority' => 0.8, 'freq' => Url::CHANGE_FREQUENCY_DAILY],
            ['url' => route('shop.contact'),      'priority' => 0.5, 'freq' => Url::CHANGE_FREQUENCY_MONTHLY],
            ['url' => route('shop.track-order'),  'priority' => 0.5, 'freq' => Url::CHANGE_FREQUENCY_MONTHLY],
        ];

        foreach ($statics as $entry) {
            $sitemap->add(
                Url::create($entry['url'])
                    ->setPriority($entry['priority'])
                    ->setChangeFrequency($entry['freq'])
            );
            $count++;
        }

        $this->line("  OK  Added {$count} static pages");

        // Categories (all active categories, including child categories)
        $categories = Category::query()
            ->where('status', Category::STATUS_ACTIVE)
            ->orderBy('sort_order')
            ->get(['slug', 'updated_at']);

        foreach ($categories as $cat) {
            $sitemap->add(
                Url::create(route('shop.category', $cat->slug))
                    ->setLastModificationDate($cat->updated_at)
                    ->setPriority(1.0)
                    ->setChangeFrequency(Url::CHANGE_FREQUENCY_DAILY)
            );
        }

        $this->line("  OK  Added {$categories->count()} category pages");
        $count += $categories->count();

        // Brands
        $brands = Brand::query()
            ->where('status', Brand::STATUS_ACTIVE)
            ->orderBy('sort_order')
            ->get(['slug', 'updated_at']);

        foreach ($brands as $brand) {
            $sitemap->add(
                Url::create(route('shop.brand', $brand->slug))
                    ->setLastModificationDate($brand->updated_at)
                    ->setPriority(0.8)
                    ->setChangeFrequency(Url::CHANGE_FREQUENCY_WEEKLY)
            );
        }

        $this->line("  OK  Added {$brands->count()} brand pages");
        $count += $brands->count();

        // Products
        $products = Product::query()
            ->where('status', Product::STATUS_ACTIVE)
            ->orderBy('created_at', 'desc')
            ->get(['slug', 'updated_at', 'primary_photo']);

        foreach ($products as $product) {
            $url = Url::create(route('shop.product', $product->slug))
                ->setLastModificationDate($product->updated_at)
                ->setPriority(1.0)
                ->setChangeFrequency(Url::CHANGE_FREQUENCY_DAILY);

            if ($product->primary_photo) {
                $url->addImage(
                    asset('storage/' . $product->primary_photo),
                    $product->slug
                );
            }

            $sitemap->add($url);
        }

        $this->line("  OK  Added {$products->count()} product pages");
        $count += $products->count();

        // Blog posts
        $blogs = Blog::query()
            ->where('status', Blog::STATUS_ACTIVE)
            ->orderBy('created_at', 'desc')
            ->get(['slug', 'updated_at', 'cover_photo', 'title']);

        foreach ($blogs as $blog) {
            $url = Url::create(route('shop.blog', $blog->slug))
                ->setLastModificationDate($blog->updated_at)
                ->setPriority(0.7)
                ->setChangeFrequency(Url::CHANGE_FREQUENCY_WEEKLY);

            if ($blog->cover_photo) {
                $url->addImage(
                    asset('storage/' . $blog->cover_photo),
                    $blog->title
                );
            }

            $sitemap->add($url);
        }

        $this->line("  OK  Added {$blogs->count()} blog pages");
        $count += $blogs->count();

        // CMS pages
        $pages = Page::query()
            ->where('status', Page::STATUS_ACTIVE)
            ->orderBy('created_at', 'desc')
            ->get(['slug', 'updated_at']);

        foreach ($pages as $page) {
            $sitemap->add(
                Url::create(route('shop.page', $page->slug))
                    ->setLastModificationDate($page->updated_at)
                    ->setPriority(0.6)
                    ->setChangeFrequency(Url::CHANGE_FREQUENCY_MONTHLY)
            );
        }

        $this->line("  OK  Added {$pages->count()} CMS pages");
        $count += $pages->count();

        // Write file
        $path = $this->option('path') ?: public_path('sitemap.xml');

        if (! is_dir(dirname($path))) {
            @mkdir(dirname($path), 0775, true);
        }

        $sitemap->writeToFile($path);

        $summary = [
            'generated_at' => now()->toDateTimeString(),
            'base_url'     => $baseUrl,
            'url_count'    => $count,
            'path'         => $path,
            'counts'       => [
                'categories' => $categories->count(),
                'brands'     => $brands->count(),
                'products'   => $products->count(),
                'blogs'      => $blogs->count(),
                'pages'      => $pages->count(),
            ],
        ];

        Cache::put('sitemap:last_generated', $summary, now()->addDays(365));

        $this->line('');
        $this->info("  Total URLs written: {$count}");
        $this->info("  Saved to: {$path}");
        $this->line('');

        return self::SUCCESS;
    }
}
