@extends('backend.layouts.app')

@section('content')
<div class="row justify-content-center my-5">
    <div class="col-lg-9">
        {{ html()->form('POST', route('page.store'))->acceptsFiles()->open() }}
        <fieldset>
            <legend>{{ $cms_content['page_title'] }}</legend>
            <div class="row">

                <div class="col-lg-8 mb-4 position-relative">
                    {{ html()->label('Page Title', 'title') }}
                    <x-required />
                    {{ html()->text('title')->placeholder('Enter page title')->class('form-control')->id('title') }}
                    @error('title') <p class="validation-message">{{ $message }}</p> @enderror
                </div>

                <div class="col-lg-4 mb-4 position-relative">
                    {{ html()->label('Status', 'status') }}
                    <x-required />
                    {{ html()->select('status', \App\Models\Page::STATUS_LIST)->placeholder('Select Status')->class('form-select') }}
                    @error('status') <p class="validation-message">{{ $message }}</p> @enderror
                </div>

                <div class="col-lg-5 mb-4 position-relative">
                    {{ html()->label('Slug (auto-generated)', 'slug') }}
                    {{ html()->text('slug')->placeholder('auto-generated-from-title')->class('form-control')->id('slug') }}
                    @error('slug') <p class="validation-message">{{ $message }}</p> @enderror
                    <small class="text-muted">Leave blank to auto-generate from title.</small>
                </div>

                <div class="col-lg-2 mb-4 position-relative">
                    {{ html()->label('Sort Order', 'sort_order') }}
                    <input type="number" name="sort_order" class="form-control" min="0" max="9999"
                           value="{{ old('sort_order', 0) }}">
                    @error('sort_order') <p class="validation-message">{{ $message }}</p> @enderror
                    <small class="text-muted">Lower first.</small>
                </div>

                <div class="col-lg-7 mb-4 position-relative">
                    {{ html()->label('Meta Title (auto-generated)', 'meta_title') }}
                    {{ html()->text('meta_title')->placeholder('auto-generated from title')->class('form-control')->id('page_meta_title')->attribute('data-seo-title', true)->value(old('meta_title')) }}
                    <div class="form-text">
                        <span data-seo-counter-for="page_meta_title">0</span>/60 characters recommended
                        <span class="seo-field-warning" data-seo-warning-for="page_meta_title"></span>
                    </div>
                    @error('meta_title') <p class="validation-message">{{ $message }}</p> @enderror
                </div>

                <div class="col-lg-12 mb-4 position-relative">
                    {{ html()->label('Meta Description', 'meta_description') }}
                    {{ html()->textarea('meta_description')->placeholder('Enter meta description (recommended max 160 chars)')->class('form-control')->id('page_meta_description')->rows(2)->maxlength(500)->attribute('data-seo-description', true)->value(old('meta_description')) }}
                    <div class="form-text">
                        <span data-seo-counter-for="page_meta_description">0</span>/160 characters recommended
                        <span class="seo-field-warning" data-seo-warning-for="page_meta_description"></span>
                    </div>
                    @error('meta_description') <p class="validation-message">{{ $message }}</p> @enderror
                </div>

                <div class="col-lg-12 mb-4 position-relative">
                    {{ html()->label('Canonical URL', 'canonical_url') }}
                    <input type="url" name="canonical_url" id="page_canonical_url" class="form-control" maxlength="255"
                           placeholder="Leave blank to use this page's URL automatically"
                           value="{{ old('canonical_url') }}">
                    <div class="form-text">Leave blank to use this page's URL automatically. Only set a value when this page should point somewhere else.</div>
                    @error('canonical_url') <p class="validation-message">{{ $message }}</p> @enderror
                </div>

                <div class="col-lg-12 mb-4 position-relative">
                    {{ html()->label('Description', 'description') }}
                    {{ html()->textarea('description')->class('form-control')->id('description')->rows(8) }}
                    @error('description') <p class="validation-message">{{ $message }}</p> @enderror
                </div>

                <div class="col-lg-12 mb-4 position-relative">
                    {{ html()->label('Cover Photo (1200px X 630px recommended)', 'cover_photo') }}
                    {{ html()->file('cover_photo')->class('form-control')->accept('image/*') }}
                    @error('cover_photo') <p class="validation-message">{{ $message }}</p> @enderror
                    <small class="text-muted">Max 2MB. jpg, png, webp accepted.</small>
                    <div class="mt-2">
                        {{ html()->label('Cover Photo Alt Text', 'cover_photo_alt')->class('form-label') }}
                        {{ html()->text('cover_photo_alt')->value(old('cover_photo_alt'))->placeholder('Describe the cover image for SEO and screen readers')->class('form-control') }}
                        <small class="form-text text-muted">Leave blank to use the page title.</small>
                        @error('cover_photo_alt') <p class="validation-message">{{ $message }}</p> @enderror
                    </div>
                    <div id="cover-preview" class="mt-2" style="display:none;">
                        <img id="cover-preview-img" src="" alt="Preview" class="img-thumbnail" style="max-width:200px;">
                    </div>
                </div>

            </div>
            <div class="text-center">
                {{ html()->submit('Create Page')->class('btn btn-primary px-4') }}
                <a href="{{ route('page.index') }}" class="btn btn-secondary px-4 ms-2">Cancel</a>
            </div>
        </fieldset>
        {{ html()->form()->close() }}
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('vendor/tinymce/tinymce.min.js') }}?v=7.9.3"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // Auto-generate slug and meta_title from title
    const titleInput    = document.getElementById('title');
    const slugInput     = document.getElementById('slug');
    const metaInput     = document.getElementById('meta_title');

    if (titleInput) {
        titleInput.addEventListener('input', function () {
            if (!slugInput.dataset.manual) {
                slugInput.value = titleInput.value.toLowerCase().replace(/[^a-z0-9\u0980-\u09FF]+/g, '-').replace(/^-+|-+$/g, '');
            }
            if (!metaInput.dataset.manual) {
                metaInput.value = titleInput.value;
            }
        });
        slugInput.addEventListener('input', function () { slugInput.dataset.manual = '1'; });
        metaInput.addEventListener('input', function () { metaInput.dataset.manual = '1'; });
    }

    // Cover photo preview
    const coverInput = document.querySelector('input[name=cover_photo]');
    if (coverInput) {
        coverInput.addEventListener('change', function (e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = e => {
                    document.getElementById('cover-preview-img').src = e.target.result;
                    document.getElementById('cover-preview').style.display = 'block';
                };
                reader.readAsDataURL(file);
            }
        });
    }

    // TinyMCE (self-hosted)
    if (window.tinymce) tinymce.init({
        selector: '#description',
        base_url: @json(asset('vendor/tinymce')),
        suffix: '.min',
        height: 450,
        skin: 'oxide-dark',
        content_css: 'dark',
        promotion: false,
        branding: false,
        license_key: 'gpl',
        plugins: 'anchor autolink charmap code codesample emoticons image link lists media searchreplace table visualblocks wordcount',
        toolbar: 'undo redo | blocks fontfamily fontsize | bold italic underline strikethrough | link image | numlist bullist | table | removeformat | code',
        block_formats: 'Paragraph=p;Heading 1=h1;Heading 2=h2;Heading 3=h3;Heading 4=h4;Heading 5=h5;Heading 6=h6',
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
        images_upload_handler: function (blobInfo, progress) {
            return new Promise(function (resolve, reject) {
                var fd = new FormData();
                fd.append('file', blobInfo.blob(), blobInfo.filename());
                fetch('{{ route("tinymce.upload") }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content') },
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

    $('form').on('submit', function () { if (window.tinymce) tinymce.triggerSave(); });
});
</script>
@endpush
