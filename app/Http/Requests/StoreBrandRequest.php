<?php

namespace App\Http\Requests;

use App\Models\Brand;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreBrandRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name'              => ['required', 'string', 'max:255'],
            'slug'              => ['required', 'string', 'max:255', 'unique:brands,slug'],
            'short_description' => ['required', 'string', 'max:500'],
            'description'       => ['nullable', 'string', 'max:20000'],
            'meta_title'        => ['nullable', 'string', 'max:255'],
            'meta_description'  => ['nullable', 'string', 'max:320'],
            'canonical_url'     => ['nullable', 'url', 'max:255'],
            'status'            => ['required', 'in:' . implode(',', array_keys(Brand::STATUS_LIST))],
            'sort_order'        => ['required', 'integer', 'min:1'],
            'logo'              => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp,svg', 'max:2048'],
            'logo_alt'          => ['nullable', 'string', 'max:255'],
            'banner'            => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'banner_alt'        => ['nullable', 'string', 'max:255'],
            'mobile_banner'     => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'mobile_banner_alt' => ['nullable', 'string', 'max:255'],
        ];
    }
}
