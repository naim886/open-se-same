<?php

namespace App\Http\Requests;

use App\Models\Category;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreCategoryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    final public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array|string>
     */
    final public function rules(): array
    {
        return [
            'name'              => ['required', 'string', 'max:255'],
            'slug'              => ['required', 'string', 'max:255', 'unique:categories,slug'],
            'short_description' => ['required', 'string', 'max:255'],
            'description'       => ['nullable', 'string', 'max:20000'],
            'meta_title'        => ['nullable', 'string', 'max:255'],
            'meta_description'  => ['nullable', 'string', 'max:320'],
            'canonical_url'     => ['nullable', 'url', 'max:255'],
            'status'            => ['required', 'string', 'in:' . implode(',', array_keys(Category::STATUS_LIST))],
            'sort_order'        => ['required', 'numeric'],
            'discount_percent'  => ['nullable', 'numeric', 'min:0', 'max:100'],
            'parent_id'         => ['nullable', 'integer', 'exists:categories,id'],
            'icon'              => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'icon_alt'          => ['nullable', 'string', 'max:255'],
            'banner'            => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'banner_alt'        => ['nullable', 'string', 'max:255'],
            'mobile_banner'     => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'mobile_banner_alt' => ['nullable', 'string', 'max:255'],
        ];
    }
}
