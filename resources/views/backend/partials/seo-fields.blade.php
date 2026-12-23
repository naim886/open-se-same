@php
    $seoPrefix          = $seoPrefix ?? 'seo';
    $seoMetaTitle       = $seoMetaTitle ?? '';
    $seoMetaDescription = $seoMetaDescription ?? '';
    $seoCanonical       = $seoCanonical ?? '';
    $seoContent         = $seoContent ?? null;          // null = this page type has no rich content block
    $seoContentName     = $seoContentName ?? 'description';
    $seoContentLabel    = $seoContentLabel ?? 'Page content';
    $seoPreviewUrl      = $seoPreviewUrl ?? url('/');
    $seoIntro           = $seoIntro ?? 'Shown in search results. Leave blank to use the automatic fallback.';
    $seoTitleName       = $seoTitleName ?? 'meta_title';
    $seoDescriptionName = $seoDescriptionName ?? 'meta_description';
    $seoCanonicalName   = $seoCanonicalName ?? 'canonical_url';
    $seoUseOld          = $seoUseOld ?? true;
    $seoOld             = static fn (string $name, $value) => $seoUseOld ? old($name, $value) : $value;

    // Quick-insert list for internal links in the editor: key landing pages,
    // active categories and active brands. Any external URL can still be typed
    // manually in the link dialog.
    $seoLinkList = [];

    if ($seoContent !== null) {
        $seoLinkList = [
            ['title' => 'Home', 'value' => route('shop.home')],
            ['title' => 'All Products', 'value' => route('shop.products')],
            ['title' => 'Offers', 'value' => route('shop.offer')],
            ['title' => 'Flash Sale', 'value' => route('shop.flash-sale')],
            ['title' => 'Blog', 'value' => route('shop.blogs')],
            ['title' => 'Contact', 'value' => route('shop.contact')],
            ['title' => 'Track Order', 'value' => route('shop.track-order')],
        ];

        foreach (\App\Models\Category::query()->where('status', \App\Models\Category::STATUS_ACTIVE)->orderBy('name')->limit(100)->get(['name', 'slug']) as $seoNavCategory) {
            $seoLinkList[] = [
                'title' => 'Category: ' . $seoNavCategory->name,
                'value' => route('shop.category', $seoNavCategory->slug),
            ];
        }

        foreach (\App\Models\Brand::query()->where('status', \App\Models\Brand::STATUS_ACTIVE)->orderBy('name')->limit(100)->get(['name', 'slug']) as $seoNavBrand) {
            $seoLinkList[] = [
                'title' => 'Brand: ' . $seoNavBrand->name,
                'value' => route('shop.brand', $seoNavBrand->slug),
            ];
        }

        foreach (\App\Models\Page::query()->where('status', \App\Models\Page::STATUS_ACTIVE)->orderBy('title')->limit(50)->get(['title', 'slug']) as $seoNavPage) {
            $seoLinkList[] = [
                'title' => 'Page: ' . $seoNavPage->title,
                'value' => route('shop.page', $seoNavPage->slug),
            ];
        }
    }
@endphp

<div class="col-12">
    <h6 class="mb-1 mt-1"><i class="fas fa-magnifying-glass-chart me-2 text-primary"></i>Search engine optimisation</h6>
    <p class="small text-muted mb-0">{{ $seoIntro }}</p>
</div>

<div class="col-lg-6 mb-4">
    <label class="form-label" for="{{ $seoPrefix }}_meta_title">SEO title</label>
    <input type="text" name="{{ $seoTitleName }}" id="{{ $seoPrefix }}_meta_title" class="form-control"
           maxlength="255" value="{{ $seoOld($seoTitleName, $seoMetaTitle) }}"
           data-seo-title placeholder="Leave blank for the automatic title">
    <div class="form-text">
        <span data-seo-counter-for="{{ $seoPrefix }}_meta_title">0</span>/60 characters recommended
        <span class="seo-field-warning" data-seo-warning-for="{{ $seoPrefix }}_meta_title"></span>
    </div>
    @error($seoTitleName)
    <p class="validation-message">{{ $message }}</p>
    @enderror
</div>

<div class="col-lg-6 mb-4">
    <label class="form-label" for="{{ $seoPrefix }}_canonical_url">Canonical URL</label>
    <input type="url" name="{{ $seoCanonicalName }}" id="{{ $seoPrefix }}_canonical_url" class="form-control"
           maxlength="255" value="{{ $seoOld($seoCanonicalName, $seoCanonical) }}"
           placeholder="Leave blank to use this page's URL">
    <div class="form-text">
        Leave blank to use this page's URL automatically: <code>{{ $seoPreviewUrl }}</code>.
        Only set a value when this page should point somewhere else.
    </div>
    @error($seoCanonicalName)
    <p class="validation-message">{{ $message }}</p>
    @enderror
</div>

<div class="col-12 mb-4">
    <label class="form-label" for="{{ $seoPrefix }}_meta_description">Meta description</label>
    <textarea name="{{ $seoDescriptionName }}" id="{{ $seoPrefix }}_meta_description" class="form-control" rows="3"
              maxlength="320" data-seo-description
              placeholder="Leave blank for the automatic description">{{ $seoOld($seoDescriptionName, $seoMetaDescription) }}</textarea>
    <div class="form-text">
        <span data-seo-counter-for="{{ $seoPrefix }}_meta_description">0</span>/160 characters recommended
        <span class="seo-field-warning" data-seo-warning-for="{{ $seoPrefix }}_meta_description"></span>
    </div>
    @error($seoDescriptionName)
    <p class="validation-message">{{ $message }}</p>
    @enderror
</div>

<div class="col-12 mb-4">
    <div class="seo-preview" aria-hidden="true">
        <div class="seo-preview-url">{{ \Illuminate\Support\Str::limit($seoPreviewUrl, 80) }}</div>
        <div class="seo-preview-title" data-seo-preview-title data-seo-fallback="Page title preview">Page title preview</div>
        <div class="seo-preview-desc" data-seo-preview-desc data-seo-fallback="Meta description preview — start typing above to see how the result will look.">Meta description preview — start typing above to see how the result will look.</div>
    </div>
</div>

@if($seoContent !== null)
    <div class="col-12 mb-4">
        <label class="form-label" for="{{ $seoPrefix }}_content">{{ $seoContentLabel }}</label>
        <textarea name="{{ $seoContentName }}" id="{{ $seoPrefix }}_content"
                  class="form-control seo-rich-text" rows="12">{{ $seoOld($seoContentName, $seoContent) }}</textarea>
        <div class="form-text">
            Supports H1–H6 headings, bold, italic, underlined text, bulleted and numbered lists, internal links (quick list includes categories, brands and key pages), external links with custom anchor text, images with ALT text, and raw HTML via the Code view. The page title is always the single primary H1; content headings are re-levelled starting at H2 (their visual size is preserved) so the heading hierarchy stays logical.
        </div>
        @error($seoContentName)
        <p class="validation-message">{{ $message }}</p>
        @enderror
    </div>
@endif

@once
    @push('styles')
        <style>
            .seo-preview {
                border: 1px solid rgba(255, 255, 255, .12);
                border-radius: 10px;
                padding: 12px 14px;
                background: rgba(255, 255, 255, .03);
                max-width: 640px;
            }
            .seo-preview-url { font-size: 12px; color: #8ab4a0; word-break: break-all; }
            .seo-preview-title { font-size: 17px; color: #8fb7ff; line-height: 1.3; margin: 2px 0 3px; }
            .seo-preview-desc { font-size: 12.5px; color: rgba(228, 245, 236, .75); line-height: 1.45; }
            .seo-counter-over { color: #ffcf2f; font-weight: 600; }
        </style>
    @endpush

    @if($seoContent !== null)
        @push('scripts')
            <script src="{{ asset('vendor/tinymce/tinymce.min.js') }}?v=7.9.3"></script>
        @endpush
    @endif

    @push('scripts')
        <script>
            // Rich SEO content: WYSIWYG with an HTML/source mode. H1-H6 are
            // all available; rendered publicly, content headings are re-levelled
            // below the single page H1. Editors only initialise when visible.
            document.addEventListener('DOMContentLoaded', function () {
                if (!window.tinymce) return;

                function isVisible(el) {
                    return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
                }

                function initSeoEditors() {
                    document.querySelectorAll('textarea.seo-rich-text').forEach(function (field) {
                        if (!isVisible(field) || field.dataset.seoEditorReady === '1') {
                            return;
                        }

                        field.dataset.seoEditorReady = '1';

                        tinymce.init({
                            target: field,
                            base_url: @json(asset('vendor/tinymce')),
                            suffix: '.min',
                            height: 380,
                            skin: 'oxide-dark',
                            content_css: 'dark',
                            menubar: false,
                            promotion: false,
                            branding: false,
                            license_key: 'gpl',
                            plugins: 'anchor autolink lists link image table code searchreplace visualblocks wordcount',
                            toolbar: 'undo redo | blocks | bold italic underline | bullist numlist | link image | table | removeformat | code',
                            block_formats: 'Paragraph=p;Heading 1=h1;Heading 2=h2;Heading 3=h3;Heading 4=h4;Heading 5=h5;Heading 6=h6',
                            link_list: @json($seoLinkList),
                            link_default_protocol: 'https',
                            target_list: [
                                { title: 'Same window', value: '' },
                                { title: 'New window', value: '_blank' }
                            ],
                            rel_list: [
                                { title: 'No rel', value: '' },
                                { title: 'noopener', value: 'noopener' },
                                { title: 'nofollow', value: 'nofollow' },
                                { title: 'noopener noreferrer', value: 'noopener noreferrer' }
                            ],
                            image_description: true,
                            image_advtab: true,
                            image_caption: true,
                            a11y_advanced_options: true,
                            promotion: false,
                            images_upload_handler: function (blobInfo) {
                                return new Promise(function (resolve, reject) {
                                    var fd = new FormData();
                                    fd.append('file', blobInfo.blob(), blobInfo.filename());

                                    fetch('{{ route('tinymce.upload') }}', {
                                        method: 'POST',
                                        headers: {
                                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                                        },
                                        body: fd
                                    })
                                        .then(function (r) { return r.json(); })
                                        .then(function (d) { d.location ? resolve(d.location) : reject('Upload failed'); })
                                        .catch(function () { reject('Upload failed'); });
                                });
                            },
                            setup: function (editor) {
                                editor.on('change', function () { editor.save(); });
                            }
                        });
                    });
                }

                initSeoEditors();

                // Settings/entity forms keep tabs; initialise when a hidden editor becomes visible.
                document.addEventListener('shown.bs.tab', function () { initSeoEditors(); });

                document.querySelectorAll('form').forEach(function (form) {
                    form.addEventListener('submit', function () {
                        if (window.tinymce) window.tinymce.triggerSave();
                    });
                });
            });
        </script>
    @endpush
@endonce
