@extends('backend.layouts.app')
@section('content')
    <div class="row justify-content-center my-5">
        <div class="col-lg-8">
            {{html()->modelForm($brand, 'PUT', route('brand.update', $brand))->acceptsFiles()->open()}}
            <fieldset>
                <legend>{{$cms_content['page_title'] ?? 'Edit Brand' }}</legend>
                <div class="row">
                    <div class="col-lg-6 mb-4 position-relative">
                        {{html()->label('Brand Name', 'name')}}
                        <x-required/>
                        {{html()->text('name')->placeholder('Ex. Yellow')->class('form-control')}}
                        @error('name')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                    </div>
                    <div class="col-lg-6 mb-4 position-relative">
                        {{html()->label('Brand Slug', 'slug')}}
                        <x-required/>
                        {{html()->text('slug')->placeholder('Ex. yellow')->class('form-control')}}
                        @error('slug')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                    </div>
                    <div class="col-lg-12 mb-4 position-relative">
                        {{html()->label('Brand short description', 'short_description')}}
                        <x-required/>
                        {{html()->textarea('short_description')->placeholder('Ex. Premium clothing brand')->class('form-control')}}
                        @error('short_description')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                    </div>
                    <div class="col-lg-6 mb-4 position-relative">
                        {{html()->label('Brand status', 'status')}}
                        <x-required/>
                        {{html()->select('status', \App\Models\Brand::STATUS_LIST)->placeholder('Select status')->class('form-select')}}
                        @error('status')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                    </div>
                    <div class="col-lg-6 mb-4 position-relative">
                        {{html()->label('Brand sort order', 'sort_order')}}
                        <x-required/>
                        {{html()->number('sort_order')->placeholder('Ex. 1')->class('form-control')}}
                        @error('sort_order')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                    </div>
                    <div class="col-lg-6 mb-4 position-relative">
                        {{html()->label('Brand logo (400px X 400px)', 'logo')}}
                        {{html()->file('logo')->class('form-control')}}
                        @error('logo')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                        <div class="mt-2">
                            {{html()->label('Logo Alt Text', 'logo_alt')->class('form-label')}}
                            {{html()->text('logo_alt')->placeholder('Describe the brand logo')->class('form-control')}}
                            <small class="form-text text-muted">Leave blank to use the brand name.</small>
                            @error('logo_alt') <p class="validation-message">{{$message}}</p> @enderror
                        </div>
                        @if($brand->getRawOriginal('logo'))
                            <div class="mt-2">
                                <label class="form-label">Current Logo:</label>
                                <div>
                                    <img src="{{ $brand->logo_url }}"
                                         alt="{{ $brand->name }}"
                                         class="img-thumbnail"
                                         style="max-width: 160px; height: auto;"
                                         onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
                                    <div style="display: none; padding: 10px; background: var(--bg-surface-alt); border: 1px dashed var(--border-strong); text-align: center;">
                                        <i class="fa fa-exclamation-triangle text-warning"></i> Image not found
                                    </div>
                                </div>
                            </div>
                        @endif
                        <div class="brand-logo-display-area mt-2" style="display:none;">
                            <img src="" alt="Logo Preview" class="img-thumbnail" style="max-width: 160px; height: auto;">
                        </div>
                    </div>
                    <div class="col-lg-6 mb-4 position-relative">
                        {{html()->label('Brand banner (1920px X 480px)', 'banner')}}
                        {{html()->file('banner')->class('form-control')}}
                        @error('banner')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                        <div class="mt-2">
                            {{html()->label('Banner Alt Text', 'banner_alt')->class('form-label')}}
                            {{html()->text('banner_alt')->placeholder('Describe the brand banner')->class('form-control')}}
                            <small class="form-text text-muted">Leave blank to use the brand name.</small>
                            @error('banner_alt') <p class="validation-message">{{$message}}</p> @enderror
                        </div>
                        @if($brand->getRawOriginal('banner'))
                            <div class="mt-2">
                                <label class="form-label">Current Banner:</label>
                                <div>
                                    <img src="{{ $brand->banner_url }}"
                                         alt="{{ $brand->name }}"
                                         class="img-thumbnail"
                                         style="max-width: 100%; height: auto;"
                                         onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
                                    <div style="display: none; padding: 10px; background: var(--bg-surface-alt); border: 1px dashed var(--border-strong); text-align: center;">
                                        <i class="fa fa-exclamation-triangle text-warning"></i> Image not found
                                    </div>
                                </div>
                            </div>
                        @endif
                        <div class="brand-banner-display-area mt-2" style="display:none;">
                            <img src="" alt="Banner Preview" class="img-thumbnail" style="max-width: 100%; height: auto;">
                        </div>
                    </div>
                    <div class="col-lg-6 mb-4 position-relative">
                        {{html()->label('Brand mobile banner (770px X 430px)', 'mobile_banner')}}
                        {{html()->file('mobile_banner')->class('form-control')}}
                        @error('mobile_banner')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                        <div class="mt-2">
                            {{html()->label('Mobile Banner Alt Text', 'mobile_banner_alt')->class('form-label')}}
                            {{html()->text('mobile_banner_alt')->placeholder('Describe the mobile brand banner')->class('form-control')}}
                            <small class="form-text text-muted">Leave blank to use the brand name.</small>
                            @error('mobile_banner_alt') <p class="validation-message">{{$message}}</p> @enderror
                        </div>
                        <small class="text-muted">Optional. Used on screens 767px and below.</small>
                        @if($brand->getRawOriginal('mobile_banner'))
                            <div class="mt-2">
                                <label class="form-label">Current Mobile Banner:</label>
                                <div>
                                    <img src="{{ $brand->mobile_banner_url }}"
                                         alt="{{ $brand->name }} mobile banner"
                                         class="img-thumbnail"
                                         style="max-width: 100%; height: auto;"
                                         onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
                                    <div style="display: none; padding: 10px; background: var(--bg-surface-alt); border: 1px dashed var(--border-strong); text-align: center;">
                                        <i class="fa fa-exclamation-triangle text-warning"></i> Image not found
                                    </div>
                                </div>
                            </div>
                        @endif
                        <div class="brand-mobile-banner-display-area mt-2" style="display:none;">
                            <img src="" alt="Mobile Banner Preview" class="img-thumbnail" style="max-width: 100%; height: auto;">
                        </div>
                    </div>

                    @include('backend.partials.seo-fields', [
                        'seoPrefix'          => 'brand',
                        'seoMetaTitle'       => $brand->meta_title,
                        'seoMetaDescription' => $brand->meta_description,
                        'seoCanonical'       => $brand->canonical_url,
                        'seoContent'         => (string) $brand->description,
                        'seoContentName'     => 'description',
                        'seoContentLabel'    => 'Brand SEO content',
                        'seoPreviewUrl'      => route('shop.brand', $brand->slug),
                        'seoIntro'           => 'Brand pages get their own title, description and content block so each brand can rank for brand searches.',
                    ])
                </div>
                <div class="row mt-4 justify-content-center">
                    <div class="col-lg-4">
                        <div class="d-grid">
                            <button type="submit" class="btn theme-button-outline"><i class="fa fa-save"></i> Update Brand</button>
                        </div>
                    </div>
                </div>
            </fieldset>
            {{html()->form()->close()}}
        </div>
    </div>
@endsection

@push('scripts')
<script>
    $('#name').on('input', function (){
        let str = $(this).val();
        str = String(str).normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        str = str.replace(/[^\p{L}\p{N}]+/gu, '-');
        str = str.replace(/-+/g, '-').replace(/^-|-$/g, '');
        $('#slug').val(str)
    })

    document.addEventListener('DOMContentLoaded', function() {
        function bindPreview(inputName, previewSelector) {
            const input = document.querySelector('input[name="' + inputName + '"]');
            const preview = document.querySelector(previewSelector);
            if (!input || !preview) return;

            const img = preview.querySelector('img');

            input.addEventListener('change', function(e) {
                const file = e.target.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        img.src = e.target.result;
                        preview.style.display = 'block';
                    }
                    reader.readAsDataURL(file);
                } else {
                    preview.style.display = 'none';
                }
            });
        }

        bindPreview('logo', '.brand-logo-display-area');
        bindPreview('banner', '.brand-banner-display-area');
        bindPreview('mobile_banner', '.brand-mobile-banner-display-area');
    });
</script>
@endpush
