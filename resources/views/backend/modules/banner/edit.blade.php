@extends('backend.layouts.app')

@section('content')
    <div class="row justify-content-center my-5">
        <div class="col-lg-8">
            {{html()->modelForm($banner, 'PUT', route('banner.update', $banner))->acceptsFiles()->open()}}
            <fieldset>
                <legend>{{$cms_content['page_title'] ?? 'Edit Banner' }}</legend>
                <div class="row">
                    <div class="col-lg-12 mb-4 position-relative">
                        {{html()->label('Banner Title', 'title')}}
                        <x-required/>
                        {{html()->text('title')->placeholder('Enter banner title')->class('form-control')}}
                        @error('title')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                    </div>

                    <div class="col-lg-12 mb-4 position-relative">
                        {{html()->label('Description', 'description')}}
                        {{html()->textarea('description')->placeholder('Enter banner description')->class('form-control')->rows(4)}}
                        @error('description')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                    </div>

                    <div class="col-lg-6 mb-4 position-relative">
                        {{html()->label('Button Text', 'button_text')}}
                        {{html()->text('button_text')->placeholder('e.g., Shop Now')->class('form-control')}}
                        @error('button_text')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                    </div>

                    <div class="col-lg-6 mb-4 position-relative">
                        {{html()->label('Button URL', 'button_url')}}
                        {{html()->text('button_url')->placeholder('https://example.com')->class('form-control')}}
                        @error('button_url')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                    </div>

                    <div class="col-lg-12 mb-4 position-relative">
                        {{html()->label('Banner Image (1920px X 520px recommended)', 'image')}}
                        {{html()->file('image')->class('form-control')->accept('image/*')}}
                        @error('image')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                        <small class="form-text text-muted">Leave empty to keep current image. Max file size: 2MB. Supported formats: jpg, png, gif, webp</small>
                        <div class="mt-2">
                            {{ html()->label('Banner Image Alt Text', 'image_alt')->class('form-label') }}
                            {{ html()->text('image_alt')->placeholder('Describe the banner image for SEO and screen readers')->class('form-control') }}
                            <small class="form-text text-muted">Leave blank to use the banner title.</small>
                            @error('image_alt') <p class="validation-message">{{ $message }}</p> @enderror
                        </div>

                        @if($banner->image)
                            <div class="mt-2">
                                <label class="form-label">Current Image:</label>
                                <div>
                                    <img src="{{ asset('storage/' . $banner->image) }}"
                                         alt="{{ $banner->title }}"
                                         class="img-thumbnail"
                                         style="max-width: 200px; height: auto;">
                                </div>
                            </div>
                        @endif

                        <div id="image-preview" class="mt-2" style="display: none;">
                            <label class="form-label">New Image Preview:</label>
                            <div>
                                <img id="preview-img" src="" alt="Preview" class="img-thumbnail" style="max-width: 200px; height: auto;">
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-12 mb-4 position-relative">
                        {{html()->label('Mobile Banner Image (770x430px recommended)', 'mobile_image')}}
                        {{html()->file('mobile_image')->class('form-control')->accept('image/*')}}
                        @error('mobile_image')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                        <small class="form-text text-muted">Optional. Used on screens 767px and below. Leave empty to keep the current mobile image.</small>
                        <div class="mt-2">
                            {{ html()->label('Mobile Image Alt Text', 'mobile_image_alt')->class('form-label') }}
                            {{ html()->text('mobile_image_alt')->placeholder('Describe the mobile banner image')->class('form-control') }}
                            <small class="form-text text-muted">Leave blank to use the banner title.</small>
                            @error('mobile_image_alt') <p class="validation-message">{{ $message }}</p> @enderror
                        </div>

                        @if($banner->mobile_image)
                            <div class="mt-2">
                                <label class="form-label">Current Mobile Image:</label>
                                <div>
                                    <img src="{{ asset('storage/' . $banner->mobile_image) }}"
                                         alt="{{ $banner->title }} mobile"
                                         class="img-thumbnail"
                                         style="max-width: 200px; height: auto;">
                                </div>
                            </div>
                        @endif

                        <div id="mobile-image-preview" class="mt-2" style="display: none;">
                            <label class="form-label">New Mobile Image Preview:</label>
                            <div>
                                <img id="mobile-preview-img" src="" alt="Mobile Preview" class="img-thumbnail" style="max-width: 200px; height: auto;">
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6 mb-4 position-relative">
                        {{html()->label('Sort Order', 'sort_order')}}
                        <x-required/>
                        {{html()->number('sort_order')->placeholder('1')->class('form-control')}}
                        @error('sort_order')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                    </div>

                    <div class="col-lg-6 mb-4 position-relative">
                        {{html()->label('Status', 'status')}}
                        <x-required/>
                        {{html()->select('status', \App\Models\Banner::STATUS_LIST)->placeholder('Select Status')->class('form-select')}}
                        @error('status')
                        <p class="validation-message">{{$message}}</p>
                        @enderror
                    </div>
                </div>
                <div class="text-center">
                    {{html()->submit('Update Banner')->class('btn btn-primary px-4')}}
                    <a href="{{ route('banner.index') }}" class="btn btn-secondary px-4 ms-2">Cancel</a>
                </div>
            </fieldset>
            {{html()->closeModelForm()}}
        </div>
    </div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const imageInput = document.getElementById('image');
        const previewContainer = document.getElementById('image-preview');
        const previewImg = document.getElementById('preview-img');

        if (imageInput) {
            imageInput.addEventListener('change', function(e) {
                const file = e.target.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        previewImg.src = e.target.result;
                        previewContainer.style.display = 'block';
                    }
                    reader.readAsDataURL(file);
                } else {
                    previewContainer.style.display = 'none';
                }
            });
        }

        const mobileInput = document.querySelector('input[name="mobile_image"]');
        const mobilePreviewContainer = document.getElementById('mobile-image-preview');
        const mobilePreviewImg = document.getElementById('mobile-preview-img');

        if (mobileInput && mobilePreviewContainer && mobilePreviewImg) {
            mobileInput.addEventListener('change', function(e) {
                const file = e.target.files[0];
                if (file) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        mobilePreviewImg.src = e.target.result;
                        mobilePreviewContainer.style.display = 'block';
                    }
                    reader.readAsDataURL(file);
                } else {
                    mobilePreviewContainer.style.display = 'none';
                }
            });
        }
    });
</script>
@endpush
