@extends('backend.layouts.app')

@section('content')
<div class="row justify-content-center my-5">
    <div class="col-lg-10">
        {{ html()->form('PUT', route('blog.update', $blog))->acceptsFiles()->open() }}
        <fieldset>
            <legend>{{ $cms_content['page_title'] }}</legend>
            <div class="row">

                <div class="col-lg-8 mb-4 position-relative">
                    {{ html()->label('Blog Title', 'title') }}
                    <x-required />
                    {{ html()->text('title')->class('form-control')->id('title')->value($blog->title) }}
                    @error('title') <p class="validation-message">{{ $message }}</p> @enderror
                </div>

                <div class="col-lg-4 mb-4 position-relative">
                    {{ html()->label('Status', 'status') }}
                    <x-required />
                    {{ html()->select('status', \App\Models\Blog::STATUS_LIST)->placeholder('Select Status')->class('form-select')->value($blog->status) }}
                    @error('status') <p class="validation-message">{{ $message }}</p> @enderror
                </div>

                <div class="col-lg-12 mb-4 position-relative">
                    {{ html()->label('Slug', 'slug') }}
                    {{ html()->text('slug')->class('form-control')->value($blog->slug) }}
                    @error('slug') <p class="validation-message">{{ $message }}</p> @enderror
                </div>

                <div class="col-lg-12 mb-4 position-relative">
                    {{ html()->label('Meta Title', 'meta_title') }}
                    {{ html()->text('meta_title')->class('form-control')->id('blog_meta_title')->attribute('data-seo-title', true)->value(old('meta_title', $blog->meta_title)) }}
                    <div class="form-text">
                        <span data-seo-counter-for="blog_meta_title">0</span>/60 characters recommended
                        <span class="seo-field-warning" data-seo-warning-for="blog_meta_title"></span>
                    </div>
                    @error('meta_title') <p class="validation-message">{{ $message }}</p> @enderror
                </div>

                <div class="col-lg-4 mb-4 position-relative">
                    {{ html()->label('Author', 'author') }}
                    {{ html()->text('author')->class('form-control')->value($blog->author) }}
                    @error('author') <p class="validation-message">{{ $message }}</p> @enderror
                </div>

                <div class="col-lg-4 mb-4 position-relative">
                    {{ html()->label('Read Time (min)', 'read_time') }}
                    {{ html()->number('read_time')->class('form-control')->value($blog->read_time)->attribute('min', 1) }}
                    @error('read_time') <p class="validation-message">{{ $message }}</p> @enderror
                </div>

                <div class="col-lg-4 mb-4 position-relative">
                    {{ html()->label('Views', 'view_count') }}
                    {{ html()->text('_view_count')->class('form-control')->value(number_format($blog->view_count))->attribute('readonly', true) }}
                    <small class="text-muted">Read-only</small>
                </div>

                <div class="col-lg-12 mb-4 position-relative">
                    {{ html()->label('Meta Description', 'meta_description') }}
                    {{ html()->textarea('meta_description')->class('form-control')->id('blog_meta_description')->rows(2)->maxlength(500)->attribute('data-seo-description', true)->value(old('meta_description', $blog->meta_description)) }}
                    <div class="form-text">
                        <span data-seo-counter-for="blog_meta_description">0</span>/160 characters recommended
                        <span class="seo-field-warning" data-seo-warning-for="blog_meta_description"></span>
                    </div>
                    @error('meta_description') <p class="validation-message">{{ $message }}</p> @enderror
                </div>

                <div class="col-lg-12 mb-4 position-relative">
                    {{ html()->label('Canonical URL', 'canonical_url') }}
                    <input type="url" name="canonical_url" id="blog_canonical_url" class="form-control" maxlength="255"
                           placeholder="Leave blank to use this blog's URL automatically"
                           value="{{ old('canonical_url', $blog->canonical_url) }}">
                    <div class="form-text">
                        Leave blank to use this blog's URL automatically: <code>{{ route('shop.blog', $blog->slug) }}</code>.
                        Only set a value when this post should point somewhere else.
                    </div>
                    @error('canonical_url') <p class="validation-message">{{ $message }}</p> @enderror
                </div>

                <div class="col-lg-12 mb-4 position-relative">
                    {{ html()->label('Cover Photo (1200px X 630px recommended)', 'cover_photo') }}
                    @if($blog->cover_photo)
                        <div class="mb-2">
                            <img src="{{ asset('storage/' . $blog->cover_photo) }}" alt="Cover" class="img-thumbnail" style="max-height:120px;">
                            <small class="d-block text-muted mt-1">Upload a new image to replace.</small>
                        </div>
                    @endif
                    {{ html()->file('cover_photo')->class('form-control')->accept('image/*') }}
                    @error('cover_photo') <p class="validation-message">{{ $message }}</p> @enderror
                    <div class="mt-2">
                        {{ html()->label('Cover Photo Alt Text', 'cover_photo_alt')->class('form-label') }}
                        {{ html()->text('cover_photo_alt')->placeholder('Describe the cover image for SEO and screen readers')->class('form-control') }}
                        <small class="form-text text-muted">Leave blank to use the blog title.</small>
                        @error('cover_photo_alt') <p class="validation-message">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="col-lg-12 mb-4 position-relative">
                    {{ html()->label('Description', 'description') }}
                    {{ html()->textarea('description')->class('form-control')->id('description')->rows(8)->value($blog->description) }}
                    @error('description') <p class="validation-message">{{ $message }}</p> @enderror
                </div>

                <div class="col-lg-12 mb-4">
                    <div class="alert alert-info py-2 px-3 mb-0" style="font-size:12px;">
                        <i class="fas fa-code me-1"></i>
                        <strong>Blog Schema (JSON-LD):</strong> BlogPosting structured data is generated automatically from the blog title, meta description, author, cover photo and published/modified dates. Use the editor's <em>Styles → Callout Boxes</em> menu to insert callout boxes; tables, lists and links are styled automatically on the published page.
                    </div>
                </div>

                <!-- FAQ Section -->
                <div class="col-lg-12 mb-4">
                    <div class="card border">
                        <div class="card-header">
                            <strong><i class="fa fa-question-circle me-1"></i> FAQs</strong>
                        </div>
                        <div class="card-body" id="faq-container">
                            @forelse($blog->faqs as $faq)
                                <div class="border rounded p-3 mb-3 faq-item">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <strong>FAQ #{{ $loop->iteration }}</strong>
                                        <button type="button" class="btn btn-sm btn-outline-danger remove-faq"><i class="fa fa-times"></i></button>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Question <span class="text-danger">*</span></label>
                                        <input type="text" name="faq_question[]" class="form-control" value="{{ $faq->question }}" required>
                                    </div>
                                    <div>
                                        <label class="form-label">Answer <span class="text-danger">*</span></label>
                                        <textarea name="faq_answer[]" class="form-control" rows="3" required>{{ $faq->answer }}</textarea>
                                    </div>
                                </div>
                            @empty
                                <p class="text-muted mb-0" id="faq-empty-msg">No FAQs added yet.</p>
                            @endforelse
                        </div>
                        <div class="card-footer">
                            <button type="button" class="btn btn-sm btn-primary" id="add-faq-btn">
                                <i class="fa fa-plus me-1"></i> Add FAQ
                            </button>
                        </div>
                    </div>
                </div>

            </div>
            <div class="text-center">
                {{ html()->submit('Update Blog')->class('btn btn-primary px-4') }}
                <a href="{{ route('blog.index') }}" class="btn btn-secondary px-4 ms-2">Cancel</a>
            </div>
        </fieldset>
        {{ html()->form()->close() }}
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('vendor/tinymce/tinymce.min.js') }}?v=7.9.3"></script>
<script>
function initBlogEditor() {
    // TinyMCE (self-hosted) — initialise first so other UI code can never
    // block the editor from mounting.
    const descriptionField = document.getElementById('description');
    if (window.tinymce && descriptionField && !descriptionField.dataset.tinymceReady) {
        descriptionField.dataset.tinymceReady = '1';
        tinymce.init({
            target: descriptionField,
            base_url: @json(asset('vendor/tinymce')),
            suffix: '.min',
            height: 450,
            skin: 'oxide-dark',
            content_css: 'dark',
            promotion: false,
            branding: false,
            license_key: 'gpl',
            plugins: 'anchor autolink charmap code codesample emoticons image link lists media searchreplace table visualblocks wordcount',
            toolbar: 'undo redo | blocks styles | fontfamily fontsize | bold italic underline strikethrough | link image | numlist bullist | table | removeformat | code',
            style_formats: [
                { title: 'Callout Boxes', items: [
                    { title: 'Callout Box', block: 'div', classes: 'callout-box' },
                    { title: 'Info Box', block: 'div', classes: 'callout-info' },
                    { title: 'Warning Box', block: 'div', classes: 'callout-warning' },
                    { title: 'Success Box', block: 'div', classes: 'callout-success' }
                ]},
                { title: 'Inline', items: [
                    { title: 'Highlight', inline: 'span', styles: { backgroundColor: '#fff3b0', padding: '1px 4px', borderRadius: '3px' } }
                ]}
            ],
            content_style: 'body{font-family:Poppins,Arial,sans-serif;font-size:15px;line-height:1.8} a{color:#5fd4a5;text-decoration:underline;font-weight:600} table{width:100%;border-collapse:collapse} th,td{border:1px solid #3c514a;padding:8px 10px;text-align:left} th{background:rgba(255,255,255,.08)} .callout-box,.callout,.box,.note-box,.highlight-box{padding:12px 16px;margin:12px 0;border-left:4px solid #5fd4a5;border-radius:8px;background:rgba(0,125,80,.18)} .callout-info,.info-box{padding:12px 16px;margin:12px 0;border-left:4px solid #60a5fa;border-radius:8px;background:rgba(59,130,246,.18)} .callout-warning,.warning-box{padding:12px 16px;margin:12px 0;border-left:4px solid #fbbf24;border-radius:8px;background:rgba(245,158,11,.18)} .callout-success,.success-box{padding:12px 16px;margin:12px 0;border-left:4px solid #34d399;border-radius:8px;background:rgba(34,197,94,.18)}',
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
                        headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '' },
                        body: fd
                    })
                    .then(function (r) { return r.json(); })
                    .then(function (d) { d.location ? resolve(d.location) : reject('Upload failed'); })
                    .catch(function () { reject('Upload failed'); });
                });
            },
            setup: function (editor) { editor.on('change', function () { editor.save(); }); }
        });
    }

    const form = document.querySelector('form');
    if (form) {
        form.addEventListener('submit', function () {
            if (window.tinymce) tinymce.triggerSave();
        });
    }

    // FAQ remove buttons for other existing faqs (bound via container delegation below)
    const container = document.getElementById('faq-container');
    if (container) {
        container.addEventListener('click', function (event) {
            const removeBtn = event.target.closest('.remove-faq');
            if (!removeBtn) return;
            const item = removeBtn.closest('.faq-item');
            if (item) item.remove();
        });
    }

    // Add new FAQ
    const addFaqBtn = document.getElementById('add-faq-btn');
    if (addFaqBtn && container) {
        addFaqBtn.addEventListener('click', function () {
            const emptyMsg = document.getElementById('faq-empty-msg');
            if (emptyMsg) emptyMsg.style.display = 'none';
            const count = container.querySelectorAll('.faq-item').length + 1;
            const div = document.createElement('div');
            div.className = 'border rounded p-3 mb-3 faq-item';
            div.innerHTML = `
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <strong>FAQ #${count}</strong>
                    <button type="button" class="btn btn-sm btn-outline-danger remove-faq"><i class="fa fa-times"></i></button>
                </div>
                <div class="mb-2">
                    <label class="form-label">Question <span class="text-danger">*</span></label>
                    <input type="text" name="faq_question[]" class="form-control" placeholder="Enter question" required>
                </div>
                <div>
                    <label class="form-label">Answer <span class="text-danger">*</span></label>
                    <textarea name="faq_answer[]" class="form-control" rows="3" placeholder="Enter answer" required></textarea>
                </div>`;
            container.appendChild(div);
        });
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initBlogEditor);
} else {
    initBlogEditor();
}
</script>
@endpush
