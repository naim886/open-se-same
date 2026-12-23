<?php

namespace App\Models;

use App\Manager\Constant\GlobalConstants;
use App\Manager\Image\ImageUploadManager;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;

class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'key_benefits'          => 'array',
        'low_stock_notified_at' => 'datetime',
        'stock_synced_at'       => 'datetime',
    ];

    /**
     * Clear the low-stock alert flag once stock is replenished, so the admin is
     * warned again the next time it dips below the threshold.
     */
    protected static function booted(): void
    {
        static::saving(function (Product $product) {
            if (! $product->isDirty('stock')) {
                return;
            }

            $threshold = Setting::int('inventory.low_stock_threshold');

            if ($threshold > 0 && (int) $product->stock >= $threshold) {
                $product->low_stock_notified_at = null;
            }
        });
    }

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 0;

    public const STATUS_LIST = [
        self::STATUS_ACTIVE   => 'Active',
        self::STATUS_INACTIVE => 'Inactive',
    ];

    public const PRODUCT_TYPE_SIMPLE = 'simple';
    public const PRODUCT_TYPE_VARIANT = 'group_with_variant';

    public const PRODUCT_TYPE_LIST = [
        self::PRODUCT_TYPE_SIMPLE  => 'Simple Product',
        self::PRODUCT_TYPE_VARIANT => 'Group with Variant',
    ];

    public const PRIMARY_PHOTO_PATH   = '/uploads/products/primary/';
    public const PRIMARY_PHOTO_WIDTH  = 800;
    public const PRIMARY_PHOTO_HEIGHT = 800;

    public const OG_IMAGE_PATH   = '/uploads/products/og/';
    public const OG_IMAGE_WIDTH  = 1200;
    public const OG_IMAGE_HEIGHT = 630;

    public const GALLERY_PATH   = '/uploads/products/gallery/';
    public const GALLERY_WIDTH  = 800;
    public const GALLERY_HEIGHT = 800;

    public const THUMB_WIDTH  = 265;
    public const THUMB_HEIGHT = 265;

    public const PRIMARY_PHOTO_THUMB_PATH = '/uploads/products/primary/thumbs/';
    public const GALLERY_THUMB_PATH       = '/uploads/products/gallery/thumbs/';

    /**
     * Derive the thumbnail path from a full-size path.
     * e.g. uploads/products/primary/abc.webp → uploads/products/primary/thumbs/abc.webp
     */
    public static function toThumbPath(string $path): string
    {
        return dirname($path) . '/thumbs/' . basename($path);
    }

    /**
     * Accessor: thumbnail path for primary_photo.
     */
    public function getPrimaryPhotoThumbAttribute(): ?string
    {
        return $this->primary_photo ? self::toThumbPath($this->primary_photo) : null;
    }

    /**
     * Apply the storefront pricing to a list of products (mutates sale_price).
     *
     * Combines three discount sources and keeps the cheapest:
     *  - the product's own sale_price
     *  - the effective category discount (a parent category covers children)
     *  - the running flash sale (product price or category discount)
     *
     * Accepts a paginator, a collection or a plain array so it can be called
     * right where products are loaded.
     */
    public static function applyStorePricing(iterable $products): void
    {
        if ($products instanceof \Illuminate\Contracts\Pagination\Paginator) {
            $products = $products->getCollection();
        }

        $categoryDiscounts = Category::discountMap();
        $flashSale         = FlashSale::runningSale();

        foreach ($products as $product) {
            if (! $product instanceof self) {
                continue;
            }

            $base = (float) $product->price;

            if ($base <= 0) {
                continue;
            }

            $best = ($product->sale_price !== null && (float) $product->sale_price > 0)
                ? (float) $product->sale_price
                : null;

            $discountFromCampaign = false;

            $percent = (float) ($categoryDiscounts[(int) $product->category_id] ?? 0);

            if ($percent > 0) {
                $candidate = round($base * (1 - min(100, $percent) / 100), 2);

                if ($candidate > 0 && ($best === null || $candidate < $best)) {
                    $best = $candidate;
                    $discountFromCampaign = true;
                }
            }

            if ($flashSale) {
                $candidate = $flashSale->priceForProduct($product);

                if ($candidate !== null && $candidate > 0 && ($best === null || $candidate < $best)) {
                    $best = $candidate;
                    $discountFromCampaign = true;
                }
            }

            if ($best !== null && $best > 0 && $best < $base) {
                $product->sale_price = $best;

                // Variant products sell through their variation prices, so the
                // campaign discount has to reach the variations as well.
                if ($discountFromCampaign) {
                    self::applyDiscountToLoadedVariations($product, $best / $base);
                }
            }
        }
    }

    /**
     * Scale a campaign discount onto the already-loaded variations of a
     * variant product (never raises an existing variation sale price).
     *
     * @param  float  $ratio  final price / base price (e.g. 0.85 for 15% off)
     */
    private static function applyDiscountToLoadedVariations(self $product, float $ratio): void
    {
        if (! $product->relationLoaded('activeVariations')) {
            return;
        }

        foreach ($product->activeVariations as $variation) {
            $variationPrice = (float) $variation->price;

            if ($variationPrice <= 0) {
                continue;
            }

            $candidate = round($variationPrice * $ratio, 2);

            if ($candidate <= 0 || $candidate >= $variationPrice) {
                continue;
            }

            $current = $variation->sale_price !== null && (float) $variation->sale_price > 0
                ? (float) $variation->sale_price
                : null;

            if ($current === null || $candidate < $current) {
                $variation->sale_price = $candidate;
            }
        }
    }

    final public function getProducts(array $filters = [])
    {
        $query = self::query()
            ->with(['category', 'categories', 'brand', 'photos', 'activeVariations'])
            ->orderBy('created_at', 'desc');

        $name = trim((string) ($filters['name'] ?? ''));
        if ($name !== '') {
            $query->where('name', 'like', '%' . $name . '%');
        }

        $slug = trim((string) ($filters['slug'] ?? ''));
        if ($slug !== '') {
            $query->where('slug', 'like', '%' . $slug . '%');
        }

        $sku = trim((string) ($filters['sku'] ?? ''));
        if ($sku !== '') {
            // Match the parent product SKU or any variation SKU so variant
            // products can be found by the SKU printed on their variations.
            $query->where(function (Builder $q) use ($sku) {
                $q->where('sku', 'like', '%' . $sku . '%')
                    ->orWhereHas('variations', static fn (Builder $v) => $v->where('sku', 'like', '%' . $sku . '%'));
            });
        }

        $categoryId = $filters['category_id'] ?? null;
        if ($categoryId !== null && $categoryId !== '') {
            $query->inCategories([(int) $categoryId]);
        }

        $brandId = $filters['brand_id'] ?? null;
        if ($brandId !== null && $brandId !== '') {
            $query->where('brand_id', (int) $brandId);
        }

        $productType = trim((string) ($filters['product_type'] ?? ''));
        if ($productType !== '' && array_key_exists($productType, self::PRODUCT_TYPE_LIST)) {
            $query->where('product_type', $productType);
        }

        $status = $filters['status'] ?? null;
        if ($status !== null && $status !== '' && array_key_exists((int) $status, self::STATUS_LIST)) {
            $query->where('status', (int) $status);
        }

        return $query
            ->paginate(GlobalConstants::DEFAULT_PAGINATION)
            ->withQueryString();
    }

    final public function storeProduct(Request $request): Model
    {
        $productData = $this->prepareData($request);

        // Handle single image uploads
        if ($request->hasFile('primary_photo')) {
            $imgName  = generateUniqueImageName($request->input('slug'));
            $filename = (new ImageUploadManager())
                ->file($request->file('primary_photo'))
                ->name($imgName)
                ->path(self::PRIMARY_PHOTO_PATH)
                ->width(self::PRIMARY_PHOTO_WIDTH)
                ->height(self::PRIMARY_PHOTO_HEIGHT)
                ->upload();
            (new ImageUploadManager())
                ->file($request->file('primary_photo'))
                ->name($imgName)
                ->path(self::PRIMARY_PHOTO_THUMB_PATH)
                ->width(self::THUMB_WIDTH)
                ->height(self::THUMB_HEIGHT)
                ->upload();
            $productData['primary_photo'] = ltrim(self::PRIMARY_PHOTO_PATH, '/') . $filename;
        }

        if ($request->hasFile('og_image')) {
            $productData['og_image'] = ltrim(self::OG_IMAGE_PATH, '/') . (new ImageUploadManager())
                ->file($request->file('og_image'))
                ->name(generateUniqueImageName($request->input('slug') . '-og'))
                ->path(self::OG_IMAGE_PATH)
                ->width(self::OG_IMAGE_WIDTH)
                ->height(self::OG_IMAGE_HEIGHT)
                ->upload();
        }

        // Create the product first
        $product = self::query()->create($productData);

        $this->syncCategories($product, $request);

        // Handle gallery photos using ProductPhoto model
        if ($request->hasFile('gallery')) {
            $galleryFiles = $request->file('gallery');

            // Handle both single file and multiple files
            if (!is_array($galleryFiles)) {
                $galleryFiles = [$galleryFiles];
            }

            // Apply the order the admin dragged the previews into.
            $galleryFiles = $this->sortUploadedGallery(
                $galleryFiles,
                (array) $request->input('gallery_order', []),
                $request->boolean('gallery_managed')
            );

            Log::info('Gallery files detected: ' . count($galleryFiles));
            $sortOrder = 1;
            foreach ($galleryFiles as $fileIndex => $file) {
                if ($file && $file->isValid()) {
                    $imgName  = generateUniqueImageName($request->input('slug') . '-gallery');
                    $filename = (new ImageUploadManager())
                        ->file($file)
                        ->name($imgName)
                        ->path(self::GALLERY_PATH)
                        ->width(self::GALLERY_WIDTH)
                        ->height(self::GALLERY_HEIGHT)
                        ->upload();
                    (new ImageUploadManager())
                        ->file($file)
                        ->name($imgName)
                        ->path(self::GALLERY_THUMB_PATH)
                        ->width(self::THUMB_WIDTH)
                        ->height(self::THUMB_HEIGHT)
                        ->upload();
                    $photoPath = ltrim(self::GALLERY_PATH, '/') . $filename;
                    Log::info('Stored gallery photo: ' . $photoPath);

                    $photoRecord = $product->photos()->create([
                        'photo_path' => $photoPath,
                        'alt_text'   => $this->normalizeAltText($request->input('gallery_new_alts.' . $fileIndex)),
                        'sort_order' => $sortOrder,
                        'status'     => 1 // Use direct value instead of constant
                    ]);
                    Log::info('Created photo record with ID: ' . $photoRecord->id);
                    $sortOrder++;
                } else {
                    Log::error('Invalid gallery file detected');
                }
            }
        } else {
            Log::info('No gallery files detected in request');
        }

        // Save specifications
        if ($request->has('specifications')) {
            foreach ($request->specifications as $specification) {
                if (!empty($specification['specification_id']) && !empty($specification['value'])) {
                    $product->specifications()->create([
                        'specification_id' => $specification['specification_id'],
                        'value'            => $specification['value']
                    ]);
                }
            }
        }

        // Save Q&As
        if ($request->has('qas')) {
            foreach ($request->qas as $index => $qa) {
                if (!empty($qa['question'])) {
                    $product->qas()->create([
                        'question'   => $qa['question'],
                        'answer'     => $qa['answer'] ?? '',
                        'sort_order' => $index,
                    ]);
                }
            }
        }

        // Save variations for variant products
        if ($request->input('product_type') === self::PRODUCT_TYPE_VARIANT && $request->has('variants')) {
            $this->saveVariations($product, $request);
        }

        return $product;
    }

    final public function updateProduct(Request $request): bool
    {
        $productData = $this->prepareData($request);

        // Handle single image uploads
        if ($request->hasFile('primary_photo')) {
            $imgName  = generateUniqueImageName($request->input('slug'));
            $filename = (new ImageUploadManager())
                ->file($request->file('primary_photo'))
                ->name($imgName)
                ->path(self::PRIMARY_PHOTO_PATH)
                ->width(self::PRIMARY_PHOTO_WIDTH)
                ->height(self::PRIMARY_PHOTO_HEIGHT)
                ->upload();
            (new ImageUploadManager())
                ->file($request->file('primary_photo'))
                ->name($imgName)
                ->path(self::PRIMARY_PHOTO_THUMB_PATH)
                ->width(self::THUMB_WIDTH)
                ->height(self::THUMB_HEIGHT)
                ->upload();
            // Delete old full + thumb after successful upload
            if ($this->primary_photo) {
                ImageUploadManager::deletePhoto($this->primary_photo);
                ImageUploadManager::deletePhoto(self::toThumbPath($this->primary_photo));
            }
            $productData['primary_photo'] = ltrim(self::PRIMARY_PHOTO_PATH, '/') . $filename;
        }

        if ($request->hasFile('og_image')) {
            $newPath = ltrim(self::OG_IMAGE_PATH, '/') . (new ImageUploadManager())
                ->file($request->file('og_image'))
                ->name(generateUniqueImageName($request->input('slug') . '-og'))
                ->path(self::OG_IMAGE_PATH)
                ->width(self::OG_IMAGE_WIDTH)
                ->height(self::OG_IMAGE_HEIGHT)
                ->upload();
            // Delete old image only after successful upload
            if ($this->og_image) {
                ImageUploadManager::deletePhoto($this->og_image);
            }
            $productData['og_image'] = $newPath;
        }

        // -- Gallery photos: one ordered list of saved images + new uploads --
        $galleryOrder = array_values((array) $request->input('gallery_order', []));
        $managed      = $request->boolean('gallery_managed');

        // 1. Remove the images the admin deleted.
        $deletePhotoIds = array_values(array_filter(array_map('intval', (array) $request->input('delete_photos', []))));

        if ($deletePhotoIds !== []) {
            $this->photos()->whereIn('id', $deletePhotoIds)->get()->each(
                static function (ProductPhoto $photo): void {
                    ImageUploadManager::deletePhoto($photo->photo_path);
                    ImageUploadManager::deletePhoto(self::toThumbPath($photo->photo_path));
                    $photo->delete();
                }
            );
        }

        // 1b. Update alt text for saved gallery images.
        $galleryAlts = (array) $request->input('gallery_alts', []);

        foreach ($galleryAlts as $photoId => $altText) {
            if (ctype_digit((string) $photoId)) {
                $this->photos()->whereKey((int) $photoId)->update([
                    'alt_text' => $this->normalizeAltText($altText),
                ]);
            }
        }

        // 2. Upload the new files that survived the preview. Their index in the
        //    order list ("new:2") maps back to the file input position.
        $wantedIndexes = [];

        foreach ($galleryOrder as $token) {
            if (preg_match('/^new:(\d+)$/', (string) $token, $match)) {
                $wantedIndexes[(int) $match[1]] = true;
            }
        }

        $createdByIndex = [];

        if ($request->hasFile('gallery')) {
            $galleryFiles = $request->file('gallery');

            if (!is_array($galleryFiles)) {
                $galleryFiles = [$galleryFiles];
            }

            foreach ($galleryFiles as $index => $file) {
                // Managed mode: anything removed from the preview is not uploaded.
                if ($managed && ! isset($wantedIndexes[$index])) {
                    continue;
                }

                if (! $file || ! $file->isValid()) {
                    continue;
                }

                $imgName  = generateUniqueImageName($request->input('slug') . '-gallery');
                $filename = (new ImageUploadManager())
                    ->file($file)
                    ->name($imgName)
                    ->path(self::GALLERY_PATH)
                    ->width(self::GALLERY_WIDTH)
                    ->height(self::GALLERY_HEIGHT)
                    ->upload();
                (new ImageUploadManager())
                    ->file($file)
                    ->name($imgName)
                    ->path(self::GALLERY_THUMB_PATH)
                    ->width(self::THUMB_WIDTH)
                    ->height(self::THUMB_HEIGHT)
                    ->upload();
                $photo = $this->photos()->create([
                    'photo_path' => ltrim(self::GALLERY_PATH, '/') . $filename,
                    'alt_text'   => $this->normalizeAltText($request->input('gallery_new_alts.' . $index)),
                    'sort_order' => 9999,
                    'status'     => ProductPhoto::STATUS_ACTIVE,
                ]);
                $createdByIndex[$index] = (int) $photo->id;
            }
        }

        // 3. Persist the dragged order: "photo:12", "new:0" (and legacy plain ids).
        $orderedIds = [];

        foreach ($galleryOrder as $token) {
            $token   = (string) $token;
            $photoId = null;

            if (preg_match('/^photo:(\d+)$/', $token, $match)) {
                $photoId = (int) $match[1];
            } elseif (preg_match('/^new:(\d+)$/', $token, $match)) {
                $photoId = $createdByIndex[(int) $match[1]] ?? null;
            } elseif (ctype_digit($token)) {
                $photoId = (int) $token;
            }

            if ($photoId) {
                $orderedIds[] = $photoId;
            }
        }

        // Backwards compatibility: a stale form may still post photo_order[].
        if ($orderedIds === []) {
            foreach ((array) $request->input('photo_order', []) as $legacyId) {
                if (ctype_digit((string) $legacyId)) {
                    $orderedIds[] = (int) $legacyId;
                }
            }
        }

        $orderedIds = array_values(array_unique($orderedIds));

        if ($orderedIds !== []) {
            $ownIds   = $this->photos()->pluck('id')->map(static fn ($id) => (int) $id)->all();
            $position = 1;

            foreach ($orderedIds as $photoId) {
                if (in_array($photoId, $ownIds, true)) {
                    $this->photos()->whereKey($photoId)->update(['sort_order' => $position++]);
                }
            }

            // Any image missing from the payload (e.g. saved without JS) stays last.
            foreach (array_diff($ownIds, $orderedIds) as $photoId) {
                $this->photos()->whereKey($photoId)->update(['sort_order' => $position++]);
            }
        }

        // Update the product
        $updated = $this->update($productData);

        $this->syncCategories($this, $request);

        // Update specifications
        if ($request->has('specifications')) {
            // Delete existing specifications
            $this->specifications()->delete();

            // Add new specifications
            foreach ($request->specifications as $specification) {
                if (!empty($specification['specification_id']) && !empty($specification['value'])) {
                    $this->specifications()->create([
                        'specification_id' => $specification['specification_id'],
                        'value'            => $specification['value']
                    ]);
                }
            }
        }

        // Update Q&As
        $this->qas()->delete();
        if ($request->has('qas')) {
            foreach ($request->qas as $index => $qa) {
                if (!empty($qa['question'])) {
                    $this->qas()->create([
                        'question'   => $qa['question'],
                        'answer'     => $qa['answer'] ?? '',
                        'sort_order' => $index,
                    ]);
                }
            }
        }

        // Sync variations for variant products
        if ($request->input('product_type') === self::PRODUCT_TYPE_VARIANT && $request->has('variants')) {
            $this->syncVariations($this, $request);
        }

        return $updated;
    }

    /**
     * Save (create) variations from the request for a freshly created product.
     */
    private function saveVariations(self $product, Request $request): void
    {
        $variantInputs = $request->input('variants', []);
        $variantFiles  = $request->file('variants') ?? [];

        foreach ($variantInputs as $vIndex => $variant) {
            if (empty($variant['attribute_name_ids']) || empty($variant['price'])) {
                continue;
            }

            $variationData = [
                'sku'        => self::normalizeSku($variant['sku'] ?? null),
                'price'      => $variant['price'] ?? null,
                'sale_price' => !empty($variant['sale_price']) ? $variant['sale_price'] : null,
                'cost'       => !empty($variant['cost']) ? $variant['cost'] : null,
                'stock'      => isset($variant['stock']) ? (int) $variant['stock'] : 0,
                'image_alt'  => $this->normalizeAltText($variant['image_alt'] ?? null),
                'status'     => 1,
                'sort_order' => (int) $vIndex,
            ];

            // Handle per-variation image upload
            $imageFile = $variantFiles[$vIndex]['image'] ?? null;
            if ($imageFile && $imageFile->isValid()) {
                $imgName  = generateUniqueImageName('var-' . $product->slug . '-' . $vIndex);
                $filename = (new ImageUploadManager())
                    ->file($imageFile)
                    ->name($imgName)
                    ->path(ProductVariation::VARIATION_IMAGE_PATH)
                    ->width(ProductVariation::VARIATION_IMAGE_WIDTH)
                    ->height(ProductVariation::VARIATION_IMAGE_HEIGHT)
                    ->upload();
                (new ImageUploadManager())
                    ->file($imageFile)
                    ->name($imgName)
                    ->path(ProductVariation::VARIATION_IMAGE_THUMB_PATH)
                    ->width(self::THUMB_WIDTH)
                    ->height(self::THUMB_HEIGHT)
                    ->upload();
                $variationData['image'] = ltrim(ProductVariation::VARIATION_IMAGE_PATH, '/') . $filename;
            }

            $variation = $product->variations()->create($variationData);

            // Save attribute combos
            $nameIds  = $variant['attribute_name_ids']  ?? [];
            $valueIds = $variant['attribute_value_ids'] ?? [];
            foreach ($nameIds as $i => $nameId) {
                $valueId = $valueIds[$i] ?? null;
                if ($nameId && $valueId) {
                    $variation->variationAttributes()->create([
                        'attribute_name_id'  => $nameId,
                        'attribute_value_id' => $valueId,
                    ]);
                }
            }
        }
    }

    /**
     * Sync variations for an existing product:
     * – Keep variations that still exist (by ID), update them.
     * – Create new variations (no ID).
     * – Soft-delete variations whose IDs are no longer in the request.
     */
    private function syncVariations(self $product, Request $request): void
    {
        $variantInputs  = $request->input('variants', []);
        $variantFiles   = $request->file('variants') ?? [];
        $submittedIds   = [];

        foreach ($variantInputs as $vIndex => $variant) {
            if (empty($variant['attribute_name_ids']) || empty($variant['price'])) {
                continue;
            }

            $existingId = !empty($variant['id']) ? (int) $variant['id'] : null;

            $variationData = [
                'sku'        => self::normalizeSku($variant['sku'] ?? null),
                'price'      => $variant['price'] ?? null,
                'sale_price' => !empty($variant['sale_price']) ? $variant['sale_price'] : null,
                'cost'       => !empty($variant['cost']) ? $variant['cost'] : null,
                'stock'      => isset($variant['stock']) ? (int) $variant['stock'] : 0,
                'image_alt'  => $this->normalizeAltText($variant['image_alt'] ?? null),
                'status'     => 1,
                'sort_order' => (int) $vIndex,
            ];

            // Handle per-variation image upload
            $imageFile = $variantFiles[$vIndex]['image'] ?? null;
            if ($imageFile && $imageFile->isValid()) {
                $imgName  = generateUniqueImageName('var-' . $product->slug . '-' . $vIndex);
                $filename = (new ImageUploadManager())
                    ->file($imageFile)
                    ->name($imgName)
                    ->path(ProductVariation::VARIATION_IMAGE_PATH)
                    ->width(ProductVariation::VARIATION_IMAGE_WIDTH)
                    ->height(ProductVariation::VARIATION_IMAGE_HEIGHT)
                    ->upload();
                (new ImageUploadManager())
                    ->file($imageFile)
                    ->name($imgName)
                    ->path(ProductVariation::VARIATION_IMAGE_THUMB_PATH)
                    ->width(self::THUMB_WIDTH)
                    ->height(self::THUMB_HEIGHT)
                    ->upload();
                $variationData['image'] = ltrim(ProductVariation::VARIATION_IMAGE_PATH, '/') . $filename;
            }

            if ($existingId) {
                $variation = ProductVariation::find($existingId);
                if ($variation && $variation->product_id === $product->id) {
                    // Keep image if no new file uploaded
                    if (!isset($variationData['image'])) {
                        unset($variationData['image']);
                    }
                    $variation->update($variationData);
                    // Re-sync attributes
                    $variation->variationAttributes()->delete();
                } else {
                    $existingId = null; // treat as new
                }
            }

            if (!$existingId) {
                $variation = $product->variations()->create($variationData);
            }

            // Save attribute combos
            $nameIds  = $variant['attribute_name_ids']  ?? [];
            $valueIds = $variant['attribute_value_ids'] ?? [];
            foreach ($nameIds as $i => $nameId) {
                $valueId = $valueIds[$i] ?? null;
                if ($nameId && $valueId) {
                    $variation->variationAttributes()->create([
                        'attribute_name_id'  => $nameId,
                        'attribute_value_id' => $valueId,
                    ]);
                }
            }

            $submittedIds[] = $variation->id;
        }

        // Soft-delete variations no longer in payload
        $product->variations()
            ->whereNotIn('id', $submittedIds)
            ->each(fn ($v) => $v->delete());
    }

    /**
     * Order the freshly uploaded gallery files according to the preview order
     * the admin arranged in the form (gallery_order holds indexes of the file
     * input). Without JS the files keep their original order.
     *
     * @param  array<int, \Illuminate\Http\UploadedFile>  $files
     * @param  array<int, mixed>  $order
     * @return array<int, \Illuminate\Http\UploadedFile>
     */
    private function sortUploadedGallery(array $files, array $order, bool $managed): array
    {
        if (! $managed) {
            // No JS: the browser's selection order is the upload order.
            return $files;
        }

        if ($order === []) {
            // The preview list was emptied in the UI, so nothing should upload.
            return [];
        }

        $indexes = [];

        foreach ($order as $value) {
            $value = (string) $value;

            if (preg_match('/^new:(\d+)$/', $value, $match)) {
                $index = (int) $match[1];
            } elseif (ctype_digit($value)) {
                $index = (int) $value;
            } else {
                continue;
            }

            if (isset($files[$index])) {
                $indexes[$index] = $index;
            }
        }

        $sorted = [];
        foreach (array_keys($indexes) as $index) {
            // Keep the original file-input index so gallery_new_alts[<index>]
            // can be matched even after the previews are reordered.
            $sorted[$index] = $files[$index];
        }

        return $sorted;
    }

    private function normalizeAltText($value): ?string
    {
        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }

    private function prepareData(Request $request): array
    {
        $categoryIds = $this->resolveCategoryIds($request);

        return [
            'product_type'      => $request->input('product_type'),
            'category_id'       => $categoryIds[0] ?? $request->input('category_id'),
            'brand_id'          => $request->input('brand_id') ?: null,
            'sku'               => self::normalizeSku($request->input('sku')),
            'name'              => $request->input('name'),
            'slug'              => Str::slug($request->input('slug')),
            'short_description' => $request->input('short_description'),
            'description'       => $request->input('description'),
            'cost'              => $request->input('cost'),
            'price'             => $request->input('price'),
            'sale_price'        => $request->input('sale_price'),
            'stock'             => $request->input('stock'),
            'meta_title'        => $request->input('meta_title'),
            'meta_description'  => $request->input('meta_description'),
            'canonical_url'     => $request->input('canonical_url') ?: null,
            'status'            => $request->input('status'),
            'sort_order'        => $request->input('sort_order'),
            'stock_text'        => $request->input('stock_text'),
            'primary_photo_alt' => trim((string) $request->input('primary_photo_alt')) ?: null,
            'og_image_alt'      => trim((string) $request->input('og_image_alt')) ?: null,
            'key_benefits'      => array_values(array_filter($request->input('key_benefits', []))),
        ];
    }

    final public function getProductAssoc(): Collection
    {
        return self::query()
            ->where('status', self::STATUS_ACTIVE)
            ->orderBy('name', 'asc')
            ->pluck('name', 'id');
    }

    final public function getStatusText(): string
    {
        return self::STATUS_LIST[$this->status] ?? 'Unknown';
    }

    final public function getProductTypeText(): string
    {
        return self::PRODUCT_TYPE_LIST[$this->product_type] ?? 'Unknown';
    }

    final public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    final public function isSimpleProduct(): bool
    {
        return $this->product_type === self::PRODUCT_TYPE_SIMPLE;
    }

    final public function isVariantProduct(): bool
    {
        return $this->product_type === self::PRODUCT_TYPE_VARIANT;
    }

    /**
     * Returns ['min' => float, 'max' => float] from active variation prices,
     * or null if the product has no active variations.
     */
    public function getPriceRangeAttribute(): ?array
    {
        if (!$this->isVariantProduct()) {
            return null;
        }

        // Reuse already-loaded relation to avoid N+1 on listing pages.
        $variations = $this->relationLoaded('activeVariations')
            ? $this->activeVariations
            : $this->hasMany(ProductVariation::class)
                ->where('status', 1)
                ->get(['id', 'product_id', 'price', 'sale_price']);

        if ($variations->isEmpty()) {
            return null;
        }

        // A product-level discount (own sale price or a campaign applied by
        // applyStorePricing) must also be reflected in the variation range,
        // even when the variations themselves were not loaded.
        $base  = (float) $this->price;
        $sale  = $this->sale_price !== null ? (float) $this->sale_price : null;
        $ratio = ($sale !== null && $sale > 0 && $base > 0 && $sale < $base) ? $sale / $base : null;

        $prices = $variations
            ->map(function ($variation) use ($ratio) {
                $price = (float) ($variation->sale_price ?: $variation->price);

                if ($ratio !== null) {
                    $scaled = round((float) $variation->price * $ratio, 2);

                    if ($scaled > 0 && $scaled < $price) {
                        $price = $scaled;
                    }
                }

                return $price;
            })
            ->filter()
            ->sort()
            ->values();

        if ($prices->isEmpty()) {
            return null;
        }

        return ['min' => $prices->first(), 'max' => $prices->last()];
    }

    /**
     * Normalise the primary + additional category selection into one unique
     * list. The first id is stored as the legacy `category_id` (used for the
     * product card label); all ids are synced to the pivot table.
     *
     * @return array<int, int>
     */
    private function resolveCategoryIds(Request $request): array
    {
        $ids = [];

        if ($request->filled('category_id')) {
            $ids[] = (int) $request->input('category_id');
        }

        foreach ((array) $request->input('category_ids', []) as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    private function syncCategories(self $product, Request $request): void
    {
        $ids = $this->resolveCategoryIds($request);

        if ($ids === [] && $product->category_id) {
            $ids = [(int) $product->category_id];
        }

        $product->categories()->sync($ids);
    }

    /**
     * Products that belong to any of the supplied categories, either through
     * the legacy primary category column or the category_product pivot.
     *
     * @param  array<int, int>  $categoryIds
     */
    public function scopeInCategories(Builder $query, array $categoryIds): Builder
    {
        if ($categoryIds === []) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($categoryIds) {
            $q->whereIn('category_id', $categoryIds)
                ->orWhereHas('categories', static fn (Builder $c) => $c->whereIn('categories.id', $categoryIds));
        });
    }

    // Relationships
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_product')->withTimestamps();
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * Trim a SKU and turn blank input into null so the unique index is never
     * tripped by empty strings.
     */
    public static function normalizeSku(?string $sku): ?string
    {
        $sku = trim((string) $sku);

        return $sku === '' ? null : $sku;
    }

    public function specifications()
    {
        return $this->hasMany(ProductSpecification::class);
    }

    public function qas()
    {
        return $this->hasMany(ProductQa::class)->orderBy('sort_order');
    }

    public function photos()
    {
        return $this->hasMany(ProductPhoto::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function activePhotos()
    {
        return $this->hasMany(ProductPhoto::class)->where('status', 1)->orderBy('sort_order');
    }

    public function variations()
    {
        return $this->hasMany(ProductVariation::class)->orderBy('sort_order');
    }

    public function activeVariations()
    {
        return $this->hasMany(ProductVariation::class)
            ->where('status', 1)
            ->with(['variationAttributes.attributeName', 'variationAttributes.attributeValue'])
            ->orderBy('sort_order');
    }
}

