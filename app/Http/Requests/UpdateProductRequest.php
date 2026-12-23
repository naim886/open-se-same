<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesProductSkus;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProductRequest extends FormRequest
{
    use ValidatesProductSkus;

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
        $productId = $this->route('product')->id;

        return [
            'product_type'        => 'required|in:simple,group_with_variant',
            'category_id'         => 'required|exists:categories,id',
            'category_ids'        => 'nullable|array',
            'category_ids.*'      => 'integer|exists:categories,id',
            'brand_id'            => 'nullable|integer|exists:brands,id',
            'sku'                 => 'nullable|string|max:191|unique:products,sku,' . $productId,
            'name'                => 'required|string|max:255',
            'slug'                => 'required|string|max:255|unique:products,slug,' . $productId,
            'short_description'   => 'required|string|max:500',
            'description'         => 'nullable|string',
            'cost'                => 'nullable|numeric|min:0',
            'price'               => 'required_if:product_type,simple|nullable|numeric|min:0',
            'sale_price'          => 'nullable|numeric|min:0|lt:price',
            'stock'               => 'required_if:product_type,simple|nullable|integer|min:0',
            'meta_title'          => 'nullable|string|max:255',
            'meta_description'    => 'nullable|string|max:500',
            'canonical_url'       => 'nullable|url|max:255',
            'status'              => 'required|in:0,1',
            'sort_order'          => 'required|integer|min:1',
            'primary_photo'       => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,svg,avif|max:2048',
            'primary_photo_alt'   => 'nullable|string|max:255',
            'gallery.*'           => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,svg,avif|max:2048',
            'gallery_order'       => 'nullable|array',
            'gallery_order.*'     => 'nullable|string|max:40',
            'gallery_managed'     => 'nullable|boolean',
            'gallery_alts'        => 'nullable|array',
            'gallery_alts.*'      => 'nullable|string|max:255',
            'gallery_new_alts'    => 'nullable|array',
            'gallery_new_alts.*'  => 'nullable|string|max:255',
            'photo_order'         => 'nullable|array',
            'photo_order.*'       => 'nullable|integer|min:0',
            'delete_photos'       => 'nullable|array',
            'delete_photos.*'     => 'nullable|integer|exists:product_photos,id',
            'og_image'            => 'nullable|image|mimes:jpeg,png,jpg,gif,webp,svg,avif|max:2048',
            'og_image_alt'        => 'nullable|string|max:255',
            'specifications'      => 'nullable|array',
            'specifications.*.specification_id' => 'nullable|integer|exists:specifications,id',
            'specifications.*.value' => 'nullable|string|max:255',
            'variants'            => 'required_if:product_type,group_with_variant|array',
            'variants.*.sku'      => 'nullable|string|max:191|distinct',
            'variants.*.price'    => 'required_with:variants|numeric|min:0',
            'variants.*.stock'    => 'required_with:variants|integer|min:0',
            'variants.*.cost'     => 'nullable|numeric|min:0',
            'variants.*.sale_price' => 'nullable|numeric|min:0',
            'variants.*.image_alt'  => 'nullable|string|max:255',
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array
     */
    public function messages(): array
    {
        return [
            'product_type.required'      => 'The product type field is required.',
            'category_id.required'       => 'The category field is required.',
            'category_id.exists'         => 'The selected category is invalid.',
            'brand_id.exists'            => 'The selected brand is invalid.',
            'sku.unique'                 => 'This SKU has already been taken.',
            'name.required'              => 'The product name field is required.',
            'slug.required'              => 'The product slug field is required.',
            'slug.unique'                => 'The product slug has already been taken.',
            'short_description.required' => 'The short description field is required.',
            'price.required_if'          => 'The price field is required for simple products.',
            'stock.required_if'          => 'The stock field is required for simple products.',
            'sale_price.lt'              => 'The sale price must be less than the regular price.',
            'status.required'            => 'The status field is required.',
            'sort_order.required'        => 'The sort order field is required.',
            'primary_photo.image'        => 'The primary photo must be an image.',
            'variants.required_if'       => 'Variants are required for variant products.',
            'variants.*.sku.distinct'    => 'Each variation must have its own unique SKU.',
            'variants.*.price.required_with' => 'Price is required for all variants.',
            'variants.*.stock.required_with' => 'Stock is required for all variants.',
        ];
    }

    /**
     * The product route-model binding gives the row being updated.
     */
    protected function currentProductId(): ?int
    {
        return $this->route('product')?->id;
    }
}
