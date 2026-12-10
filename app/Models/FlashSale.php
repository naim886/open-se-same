<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class FlashSale extends Model
{
    protected $guarded = [];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at'   => 'datetime',
    ];

    public const STATUS_ACTIVE   = 1;
    public const STATUS_INACTIVE = 0;

    public const STATUS_LIST = [
        self::STATUS_ACTIVE   => 'Active',
        self::STATUS_INACTIVE => 'Inactive',
    ];

    // ── Relationships ─────────────────────────────────────────────
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'flash_sale_products')
                    ->withPivot('sale_price')
                    ->withTimestamps();
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'flash_sale_categories')
                    ->withPivot('discount_amount')
                    ->withTimestamps();
    }

    // ── Scopes ────────────────────────────────────────────────────
    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function scopeRunning($query)
    {
        $now = now();
        return $query->where('status', self::STATUS_ACTIVE)
                     ->where('starts_at', '<=', $now)
                     ->where('ends_at', '>=', $now);
    }

    // ── Helpers ───────────────────────────────────────────────────
    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isRunning(): bool
    {
        $now = now();
        return $this->isActive()
            && $this->starts_at <= $now
            && $this->ends_at   >= $now;
    }

    public function statusLabel(): string
    {
        if (!$this->isActive()) return 'Inactive';
        $now = now();
        if ($this->starts_at > $now) return 'Scheduled';
        if ($this->ends_at   < $now) return 'Expired';
        return 'Live';
    }

    // ── Pricing (cached per request) ─────────────────────────────────────
    /**
     * The running flash sale, loaded once per request with the products and
     * category discounts it needs.
     */
    public static function runningSale(): ?self
    {
        if (! app()->bound('flash-sale.running')) {
            app()->scoped('flash-sale.running', static fn (): ?self => static::running()
                ->with(['products', 'categories'])
                ->first());
        }

        return app()->make('flash-sale.running');
    }

    public function discountType(): string
    {
        return $this->discount_type === 'fixed' ? 'fixed' : 'percent';
    }

    /**
     * Flash price for one product: an explicit product price or the discount
     * of the nearest configured category (parent categories cover children).
     */
    public function priceForProduct(Product $product): ?float
    {
        $base = (float) $product->price;

        if ($base <= 0) {
            return null;
        }

        $candidates = [];

        // Explicit product price (product picker in the admin form).
        if ($this->relationLoaded('products')) {
            $pivot = $this->products->firstWhere('id', $product->id)?->pivot?->sale_price ?? null;

            if ($pivot !== null && $pivot !== '') {
                $candidates[] = (float) $pivot;
            }
        }

        // Category discount: nearest configured category in the product's
        // ancestor chain wins, so a parent category discount covers children.
        if ($this->relationLoaded('categories') && $this->categories->isNotEmpty()) {
            $configured = $this->categories->mapWithKeys(
                static fn ($category) => [(int) $category->id => (float) $category->pivot->discount_amount]
            );

            $parents = Category::parentMap();
            $id      = (int) $product->category_id;
            $depth   = 0;

            while ($id && $depth < 12) {
                if ($configured->has($id)) {
                    $amount = (float) $configured->get($id);

                    if ($amount > 0) {
                        $candidates[] = $this->discountType() === 'fixed'
                            ? round($base - $amount, 2)
                            : round($base * (1 - min(100, $amount) / 100), 2);
                    }

                    break;
                }

                $id = (int) ($parents[$id] ?? 0);
                $depth++;
            }
        }

        $candidates = array_filter($candidates, static fn ($price) => $price > 0);

        return $candidates === [] ? null : min($candidates);
    }

    /**
     * Kept for backwards compatibility: price for a product id from the
     * running sale's explicit product list.
     */
    public static function getFlashPriceForProduct(int $productId): ?float
    {
        $product = static::runningSale()?->products->firstWhere('id', $productId);

        if (! $product) {
            return null;
        }

        $pivotPrice = $product->pivot->sale_price;

        return $pivotPrice !== null && $pivotPrice !== '' ? (float) $pivotPrice : null;
    }

    /**
     * Apply the running flash sale to a product (mutates sale_price).
     * Category discounts configured on the sale are included.
     */
    public static function applyFlashPrice(Product $product): void
    {
        $sale = static::runningSale();

        if (! $sale) {
            return;
        }

        $flashPrice = $sale->priceForProduct($product);

        if ($flashPrice === null) {
            return;
        }

        // A campaign may lower a price but never raise it: if the product already
        // sells for less than the campaign price, keep the cheaper price.
        $currentPrice = (float) ($product->sale_price ?? $product->price ?? 0);

        if ($currentPrice > 0 && $flashPrice >= $currentPrice) {
            return;
        }

        $product->sale_price = $flashPrice;
    }
}
