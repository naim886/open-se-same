@extends('backend.layouts.app')
@section('content')
    <div class="row justify-content-center my-5">
        <div class="col-lg-8">
            {{html()->form('POST', route('brand.store'))->acceptsFiles()->open()}}
            <fieldset>
                <legend>{{$cms_content['page_title'] ?? null }}</legend>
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
                        <div class="mt-2">
                            {{html()->label('Logo Alt Text', 'logo_alt')->class('form-label')}}
                            {{html()->text('logo_alt')->value(old('logo_alt'))->placeholder('Describe the brand logo')->class('form-control')}}
                            <small class="form-text text-muted">Leave blank to use the brand name.</small>
                            @error('logo_alt') <p class="validation-message">{{$message}}</p> @enderror
                        </div>
                        <div class="brand-logo-display-area mt-4" style="display: none">
                            <img src="" alt="" class="img-fluid">
                        </div>
                        @error('logo')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                    </div>
                    <div class="col-lg-6 mb-4 position-relative">
                        {{html()->label('Brand banner (1920px X 480px)', 'banner')}}
                        {{html()->file('banner')->class('form-control')}}
                        <div class="mt-2">
                            {{html()->label('Banner Alt Text', 'banner_alt')->class('form-label')}}
                            {{html()->text('banner_alt')->value(old('banner_alt'))->placeholder('Describe the brand banner')->class('form-control')}}
                            <small class="form-text text-muted">Leave blank to use the brand name.</small>
                            @error('banner_alt') <p class="validation-message">{{$message}}</p> @enderror
                        </div>
                        <div class="brand-banner-display-area mt-4" style="display: none">
                            <img src="" alt="" class="img-fluid">
                        </div>
                        @error('banner')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                    </div>
                    <div class="col-lg-6 mb-4 position-relative">
                        {{html()->label('Brand mobile banner (770px X 430px)', 'mobile_banner')}}
                        {{html()->file('mobile_banner')->class('form-control')}}
                        <div class="mt-2">
                            {{html()->label('Mobile Banner Alt Text', 'mobile_banner_alt')->class('form-label')}}
                            {{html()->text('mobile_banner_alt')->value(old('mobile_banner_alt'))->placeholder('Describe the mobile brand banner')->class('form-control')}}
                            <small class="form-text text-muted">Leave blank to use the brand name.</small>
                            @error('mobile_banner_alt') <p class="validation-message">{{$message}}</p> @enderror
                        </div>
                        <div class="brand-mobile-banner-display-area mt-4" style="display: none">
                            <img src="" alt="" class="img-fluid">
                        </div>
                        <small class="text-muted">Optional. Used on screens 767px and below.</small>
                        @error('mobile_banner')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                    </div>

                    @include('backend.partials.seo-fields', [
                        'seoPrefix'          => 'brand',
                        'seoContent'         => '',
                        'seoContentName'     => 'description',
                        'seoContentLabel'    => 'Brand SEO content',
                        'seoPreviewUrl'      => url('/'),
                        'seoIntro'           => 'Brand pages get their own title, description and content block so each brand can rank for brand searches.',
                    ])
                </div>
                <div class="row mt-4 justify-content-center">
                    <div class="col-lg-4">
                        <div class="d-grid">
                            <button type="submit" class="btn theme-button-outline"><i class="fa fa-plus"></i> Add Brand</button>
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
