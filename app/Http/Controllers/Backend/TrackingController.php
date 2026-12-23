<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Throwable;

class TrackingController extends Controller
{
    public function index(Request $request): View
    {
        $cms_content = [
            'page_title'   => 'Tracking & Integrations',
            'module'       => 'Tracking & Integrations',
            'module_url'   => route('tracking.index'),
            'sub_module'   => 'Manage',
            'button_title' => 'Settings',
            'button_url'   => route('settings.index'),
            'type'         => 'list',
        ];

        $settings = Setting::map();
        $capiTokenConfigured = Setting::hasSecret('analytics.meta.capi_token');
        $baseUrl = $this->requestBaseUrl($request);
        $sitemapUrl = $baseUrl . '/sitemap.xml';
        $sitemapSummary = Cache::get('sitemap:last_generated');

        return view('backend.modules.tracking.index', compact(
            'cms_content',
            'settings',
            'capiTokenConfigured',
            'sitemapUrl',
            'sitemapSummary'
        ));
    }

    public function regenerateSitemap(Request $request): RedirectResponse
    {
        @set_time_limit(180);

        try {
            $baseUrl = $this->requestBaseUrl($request);

            $exitCode = Artisan::call('sitemap:generate', ['--url' => $baseUrl]);
            $summary = Cache::get('sitemap:last_generated');

            if ($exitCode !== 0) {
                return back()->with('error', 'Sitemap generation failed. Please check the application logs.');
            }

            $count = number_format((int) ($summary['url_count'] ?? 0));

            return back()->with(
                'success',
                "Sitemap regenerated for {$baseUrl}. Total URLs: {$count} (products, categories, brands, blogs, CMS pages and static pages included)."
            );
        } catch (Throwable $e) {
            app_error_log('Sitemap Regenerate', $e);

            return back()->with('error', 'Could not regenerate sitemap: ' . $e->getMessage());
        }
    }

    private function requestBaseUrl(Request $request): string
    {
        $baseUrl = rtrim($request->root(), '/');

        if (app()->environment('production') && str_starts_with($baseUrl, 'http://')) {
            $baseUrl = 'https://' . substr($baseUrl, 7);
        }

        return $baseUrl;
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'meta_pixel_id'              => ['nullable', 'string', 'max:50', 'regex:/^[0-9]*$/'],
            'meta_pixel_code'            => ['nullable', 'string', 'max:20000'],
            'meta_capi_token'            => ['nullable', 'string', 'max:2000'],
            'meta_test_event_code'       => ['nullable', 'string', 'max:100'],
            'ga4_measurement_id'         => ['nullable', 'string', 'max:50', 'regex:/^(G-[A-Za-z0-9]+)?$/'],
            'ga_measurement_id'          => ['nullable', 'string', 'max:50'],
            'google_tag_code'            => ['nullable', 'string', 'max:20000'],
            'google_site_verification'   => ['nullable', 'string', 'max:2000'],
            'custom_header_scripts'      => ['nullable', 'string', 'max:20000'],
            'custom_body_scripts'        => ['nullable', 'string', 'max:20000'],
        ], [
            'meta_pixel_id.regex'        => 'Meta Pixel ID must contain digits only.',
            'ga4_measurement_id.regex'   => 'GA4 Measurement ID must look like G-XXXXXXXXXX.',
        ]);

        Setting::setMany([
            'analytics.meta.pixel_id'              => trim((string) ($data['meta_pixel_id'] ?? '')),
            'analytics.meta.pixel_code'            => trim((string) ($data['meta_pixel_code'] ?? '')),
            'analytics.meta.capi_enabled'          => $request->boolean('meta_capi_enabled') ? '1' : '0',
            'analytics.meta.test_event_code'       => trim((string) ($data['meta_test_event_code'] ?? '')),
            'analytics.ga4.measurement_id'         => trim((string) ($data['ga4_measurement_id'] ?? '')),
            'analytics.ga.measurement_id'          => trim((string) ($data['ga_measurement_id'] ?? '')),
            'analytics.google.tag_code'            => trim((string) ($data['google_tag_code'] ?? '')),
            'analytics.google.site_verification'   => trim((string) ($data['google_site_verification'] ?? '')),
            'tracking.header_scripts'              => trim((string) ($data['custom_header_scripts'] ?? '')),
            'tracking.body_scripts'                => trim((string) ($data['custom_body_scripts'] ?? '')),
        ]);

        // Sensitive credentials: stored encrypted, never overwritten by an empty field.
        if ($request->filled('meta_capi_token')) {
            Setting::setSecret('analytics.meta.capi_token', (string) $request->input('meta_capi_token'));
        } elseif ($request->boolean('remove_meta_capi_token')) {
            Setting::setSecret('analytics.meta.capi_token', '');
        }

        return redirect()->route('tracking.index')
            ->with('success', 'Tracking & integrations saved successfully.');
    }
}
