@extends('backend.layouts.app')

@section('content')
@php
    $val = fn (string $key) => (string) ($settings[$key] ?? '');
    $sitemapExists = file_exists(public_path('sitemap.xml'));
    $sitemapGeneratedAt = $sitemapSummary['generated_at'] ?? ($sitemapExists ? date('d M Y, h:i A', filemtime(public_path('sitemap.xml'))) : null);
    $sitemapCount = $sitemapSummary['url_count'] ?? null;
    $sitemapBaseUrl = $sitemapSummary['base_url'] ?? null;
@endphp

<div class="row justify-content-center my-5">
    <div class="col-lg-11">

        <div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-2">
            <div>
                <h4 class="mb-0"><i class="fas fa-bullseye me-2"></i>Tracking &amp; Integrations</h4>
                <span class="text-muted" style="font-size:13px;">Manage analytics, pixels, Search Console verification and custom scripts without code deployment.</span>
            </div>
        </div>

        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger">
                <strong>Please fix the following:</strong>
                <ul class="mb-0 mt-1">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @can('settings.update')
            <form id="sitemap-regenerate-form" action="{{ route('tracking.sitemap') }}" method="POST" class="d-none"
                  data-confirm="Regenerate /sitemap.xml from all active products, categories, brands, blogs, CMS pages and static pages?"
                  data-confirm-title="Regenerate sitemap?"
                  data-confirm-icon="question"
                  data-confirm-button="Yes, regenerate">
                @csrf
            </form>
        @endcan

        <form action="{{ route('tracking.update') }}" method="POST">
            @csrf
            @method('PUT')

            {{-- Meta / Facebook Pixel + Server-side tracking --}}
            <div class="card mb-4">
                <div class="card-header fw-bold">
                    <i class="fab fa-facebook me-2"></i>Meta / Facebook Pixel &amp; Server-Side Tracking
                </div>
                <div class="card-body">
                    <p class="text-muted mb-3" style="font-size:13px;">
                        The Pixel ID generates the browser pixel automatically and sends a <strong>PageView</strong> as soon as the page is ready
                        (loaded asynchronously during idle time so it does not block rendering). If you paste a complete
                        <strong>Pixel Code</strong> below, it replaces the auto-generated Pixel snippet (so it is never installed twice).
                    </p>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" style="font-size:13px; font-weight:600;">Meta Pixel ID</label>
                            <input type="text" class="form-control" name="meta_pixel_id" inputmode="numeric"
                                   value="{{ old('meta_pixel_id', $val('analytics.meta.pixel_id')) }}" placeholder="e.g. 2238997253621126">
                            <div class="text-muted mt-1" style="font-size:12px;">Digits only. Required for server-side Conversions API events too.</div>
                            @error('meta_pixel_id') <p class="validation-message">{{ $message }}</p> @enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" style="font-size:13px; font-weight:600;">Meta Pixel Code (optional override)</label>
                            <textarea class="form-control" name="meta_pixel_code" rows="3" spellcheck="false"
                                      placeholder="Paste the full Meta Pixel &lt;script&gt; code if you want to manage it manually">{{ old('meta_pixel_code', $val('analytics.meta.pixel_code')) }}</textarea>
                            <div class="text-muted mt-1" style="font-size:12px;">If filled, the auto-generated Meta Pixel snippet is disabled.</div>
                            @error('meta_pixel_code') <p class="validation-message">{{ $message }}</p> @enderror
                        </div>

                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="meta-capi-enabled"
                                       name="meta_capi_enabled" value="1" @checked(filter_var(old('meta_capi_enabled', $val('analytics.meta.capi_enabled')), FILTER_VALIDATE_BOOLEAN))>
                                <label class="form-check-label" for="meta-capi-enabled">
                                    Enable server-side tracking (Meta Conversions API)
                                    <div class="text-muted" style="font-size:12px;">Sends server-side events (ViewContent, AddToCart, Purchase, etc.) deduplicated with the browser pixel.</div>
                                </label>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label" style="font-size:13px; font-weight:600;">Conversions API Access Token</label>
                            <input type="password" class="form-control" name="meta_capi_token" autocomplete="new-password"
                                   placeholder="{{ $capiTokenConfigured ? 'Saved securely — leave blank to keep existing token' : 'Paste Conversions API access token' }}">
                            <div class="mt-1" style="font-size:12px;">
                                @if($capiTokenConfigured)
                                    <span class="badge bg-success">Configured &amp; encrypted</span>
                                @else
                                    <span class="badge bg-secondary">Not configured</span>
                                @endif
                                <span class="text-muted">Stored encrypted (APP_KEY) in the database.</span>
                            </div>
                            @if($capiTokenConfigured)
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" id="remove-meta-capi-token" name="remove_meta_capi_token" value="1">
                                    <label class="form-check-label" for="remove-meta-capi-token" style="font-size:12px;">Remove saved token</label>
                                </div>
                            @endif
                            @error('meta_capi_token') <p class="validation-message">{{ $message }}</p> @enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" style="font-size:13px; font-weight:600;">Test Event Code</label>
                            <input type="text" class="form-control" name="meta_test_event_code"
                                   value="{{ old('meta_test_event_code', $val('analytics.meta.test_event_code')) }}" placeholder="Optional, e.g. TEST12345">
                            <div class="text-muted mt-1" style="font-size:12px;">Use only while testing in Events Manager → Test Events.</div>
                            @error('meta_test_event_code') <p class="validation-message">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>
            </div>

            {{-- Google Analytics 4 --}}
            <div class="card mb-4">
                <div class="card-header fw-bold">
                    <i class="fas fa-chart-line me-2"></i>Google Analytics (GA4) / Google Tag
                </div>
                <div class="card-body">
                    <p class="text-muted mb-3" style="font-size:13px;">
                        Enter the GA4 Measurement ID to enable automatic page views and ecommerce events
                        (view_item, add_to_cart, begin_checkout, add_payment_info, purchase, search, generate_lead)
                        using the deferred loader for better performance.
                    </p>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" style="font-size:13px; font-weight:600;">GA4 Measurement ID</label>
                            <input type="text" class="form-control" name="ga4_measurement_id"
                                   value="{{ old('ga4_measurement_id', $val('analytics.ga4.measurement_id')) }}" placeholder="G-XXXXXXXXXX">
                            @error('ga4_measurement_id') <p class="validation-message">{{ $message }}</p> @enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" style="font-size:13px; font-weight:600;">Legacy Universal Analytics ID (optional)</label>
                            <input type="text" class="form-control" name="ga_measurement_id"
                                   value="{{ old('ga_measurement_id', $val('analytics.ga.measurement_id')) }}" placeholder="UA-XXXXXXXXX-X">
                            @error('ga_measurement_id') <p class="validation-message">{{ $message }}</p> @enderror
                        </div>
                        <div class="col-12">
                            <label class="form-label" style="font-size:13px; font-weight:600;">Google Tag Code (optional override)</label>
                            <textarea class="form-control" name="google_tag_code" rows="3" spellcheck="false"
                                      placeholder="Paste the full Google tag (gtag.js) code if you want to manage it manually">{{ old('google_tag_code', $val('analytics.google.tag_code')) }}</textarea>
                            <div class="text-muted mt-1" style="font-size:12px;">
                                If filled, the auto-generated GA4 snippet is disabled to prevent duplicate gtag installation.
                                The site's ecommerce event helpers still send events through the <code>gtag()</code> function.
                            </div>
                            @error('google_tag_code') <p class="validation-message">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>
            </div>

            {{-- Google Search Console --}}
            <div class="card mb-4">
                <div class="card-header fw-bold">
                    <i class="fas fa-search me-2"></i>Google Search Console
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-lg-7">
                            <label class="form-label" style="font-size:13px; font-weight:600;">Ownership Verification Meta Tag or Code</label>
                            <textarea class="form-control" name="google_site_verification" rows="2"
                                      placeholder='Paste the full &lt;meta name="google-site-verification" content="..."&gt; tag or only the verification code'>{{ old('google_site_verification', $val('analytics.google.site_verification')) }}</textarea>
                            <div class="text-muted mt-1" style="font-size:12px;">
                                Output automatically in the <code>&lt;head&gt;</code> as
                                <code>&lt;meta name="google-site-verification" content="..."&gt;</code>.
                            </div>
                            @error('google_site_verification') <p class="validation-message">{{ $message }}</p> @enderror
                        </div>
                        <div class="col-lg-5">
                            <div class="border rounded p-3 h-100">
                                <div class="fw-bold mb-2" style="font-size:13px;">Sitemap</div>
                                <div class="mb-2" style="font-size:12.5px; word-break:break-all;">
                                    <a href="{{ $sitemapUrl }}" target="_blank" rel="noopener">{{ $sitemapUrl }}</a>
                                </div>
                                <div class="text-muted mb-3" style="font-size:12px;">
                                    @if($sitemapGeneratedAt)
                                        Last generated: {{ $sitemapGeneratedAt }}
                                        @if($sitemapCount) &middot; {{ number_format((int) $sitemapCount) }} URLs @endif
                                        @if($sitemapBaseUrl) &middot; base: <code>{{ $sitemapBaseUrl }}</code> @endif
                                        <br>Includes products, categories, brands, blogs, CMS pages and static pages.
                                    @else
                                        Sitemap file has not been generated yet. Click below to generate it now.
                                    @endif
                                </div>
                                <div class="d-flex flex-wrap gap-2">
                                    <a href="https://search.google.com/search-console" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">
                                        <i class="fas fa-external-link-alt me-1"></i>Open Search Console
                                    </a>
                                    @can('settings.update')
                                        <button type="submit" form="sitemap-regenerate-form" class="btn btn-sm btn-primary">
                                            <i class="fas fa-sync-alt me-1"></i>Regenerate Sitemap
                                        </button>
                                    @endcan
                                </div>
                            </div>
                        </div>
                    </div>
                    <ol class="text-muted mt-3 mb-0" style="font-size:12.5px; line-height:1.8;">
                        <li>In Google Search Console add the property for your domain and choose the <strong>HTML tag</strong> verification method.</li>
                        <li>Paste the tag (or just the code) above, save, then click <strong>Verify</strong> in Search Console.</li>
                        <li>Open <strong>Sitemaps</strong> in Search Console and submit <code>{{ $sitemapUrl }}</code>.</li>
                        <li>Use <strong>URL Inspection</strong> to test a product, category and blog page; check <strong>Pages</strong> report for indexing/crawling errors.</li>
                    </ol>
                </div>
            </div>

            {{-- Custom tracking scripts --}}
            <div class="card mb-4">
                <div class="card-header fw-bold">
                    <i class="fas fa-code me-2"></i>Custom Tracking Codes
                </div>
                <div class="card-body">
                    <p class="text-muted mb-3" style="font-size:13px;">
                        Paste complete <code>&lt;script&gt;</code> / <code>&lt;meta&gt;</code> tags when you need extra tracking tools.
                        Header scripts are output inside <code>&lt;head&gt;</code>; body scripts are output just before <code>&lt;/body&gt;</code>.
                        Duplicate scripts (for example the same snippet pasted in both header and body, or duplicating the Pixel/Google tag above) are skipped automatically.
                        For best performance add <code>async</code> or <code>defer</code> to external scripts.
                    </p>
                    <div class="row g-3">
                        <div class="col-lg-6">
                            <label class="form-label" style="font-size:13px; font-weight:600;">Header Scripts</label>
                            <textarea class="form-control" name="custom_header_scripts" rows="6" spellcheck="false"
                                      placeholder="&lt;script async src=&quot;https://example.com/tag.js&quot;&gt;&lt;/script&gt;">{{ old('custom_header_scripts', $val('tracking.header_scripts')) }}</textarea>
                            @error('custom_header_scripts') <p class="validation-message">{{ $message }}</p> @enderror
                        </div>
                        <div class="col-lg-6">
                            <label class="form-label" style="font-size:13px; font-weight:600;">Body Scripts</label>
                            <textarea class="form-control" name="custom_body_scripts" rows="6" spellcheck="false"
                                      placeholder="&lt;script&gt;/* custom body tracking */&lt;/script&gt;">{{ old('custom_body_scripts', $val('tracking.body_scripts')) }}</textarea>
                            @error('custom_body_scripts') <p class="validation-message">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end mb-5">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save me-1"></i>Save Tracking &amp; Integrations
                </button>
            </div>
        </form>

    </div>
</div>
@endsection
