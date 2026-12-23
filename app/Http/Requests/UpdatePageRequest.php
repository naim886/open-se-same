<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePageRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'title'            => 'required|string|max:255',
            'slug'             => 'nullable|string|max:255|unique:pages,slug,' . $this->route('page')->id,
            'meta_title'       => 'nullable|string|max:255',
            'meta_description' => 'nullable|string|max:500',
            'canonical_url'    => 'nullable|url|max:255',
            'description'      => 'nullable|string',
            'cover_photo'      => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'cover_photo_alt'  => 'nullable|string|max:255',
            'status'           => 'required|in:1,2',
            'sort_order'       => 'nullable|integer|min:0|max:9999',
        ];
    }
}
