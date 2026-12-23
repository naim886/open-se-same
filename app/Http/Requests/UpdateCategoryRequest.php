<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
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
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name'              => ['required', 'string', 'max:255'],
            'slug'              => ['required', 'string', 'max:255', 'unique:categories,slug,' . $this->category->id],
            'short_description' => ['required', 'string', 'max:255'],
            'description'       => ['nullable', 'string', 'max:20000'],
            'meta_title'        => ['nullable', 'string', 'max:255'],
            'meta_description'  => ['nullable', 'string', 'max:320'],
            'canonical_url'     => ['nullable', 'url', 'max:255'],
            'status'            => ['required', 'string', 'in:' . implode(',', array_keys(\App\Models\Category::STATUS_LIST))],
            'sort_order'        => ['required', 'numeric'],
            'discount_percent'  => ['nullable', 'numeric', 'min:0', 'max:100'],
            'parent_id'         => [
                'nullable', 'integer', 'exists:categories,id',
                Rule::notIn([$this->category->id]),
            ],
            'icon'              => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'icon_alt'          => ['nullable', 'string', 'max:255'],
            'banner'            => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'banner_alt'        => ['nullable', 'string', 'max:255'],
            'mobile_banner'     => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'mobile_banner_alt' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'name'              => 'Category Name',
            'slug'              => 'Category Slug',
            'short_description' => 'Short Description',
            'status'            => 'Status',
            'sort_order'        => 'Sort Order',
            'parent_id'         => 'Parent Category',
            'icon'              => 'Category Icon',
            'banner'            => 'Category Banner',
            'mobile_banner'     => 'Category Mobile Banner',
        ];
    }

    /**
     * Get custom error messages.
     */
    public function messages(): array
    {
        return [
            'name.required'              => 'The category name is required.',
            'slug.required'              => 'The category slug is required.',
            'slug.unique'                => 'This slug is already taken. Please choose a different one.',
            'short_description.required' => 'The short description is required.',
            'status.required'            => 'Please select a status.',
            'status.in'                  => 'Please select a valid status.',
            'sort_order.required'        => 'The sort order is required.',
            'sort_order.numeric'         => 'The sort order must be a number.',
            'parent_id.integer'          => 'Please select a valid parent category.',
            'parent_id.exists'           => 'The selected parent category is invalid.',
            'parent_id.not_in'           => 'A category cannot be its own parent category.',
            'icon.image'                 => 'The icon must be an image file.',
            'icon.mimes'                 => 'The icon must be a file of type: jpeg, png, jpg, webp.',
            'icon.max'                   => 'The icon may not be greater than 2MB.',
            'banner.image'               => 'The banner must be an image file.',
            'banner.mimes'               => 'The banner must be a file of type: jpeg, png, jpg, webp.',
            'banner.max'                 => 'The banner may not be greater than 2MB.',
        ];
    }
}
