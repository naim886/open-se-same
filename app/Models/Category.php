<?php

namespace App\Models;

use App\Manager\Constant\GlobalConstants;
use App\Manager\Image\ImageUploadManager;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    public const STATUS_ACTIVE = 1;
    public const STATUS_INACTIVE = 2;

    public const STATUS_LIST = [
        self::STATUS_ACTIVE   => 'Active',
        self::STATUS_INACTIVE => 'Inactive',
    ];

    public const ICON_PATH = '/uploads/category/icon/';
    public const ICON_WIDTH = 275;
    public const ICON_HEIGHT = 275;

    public const BANNER_PATH = '/uploads/category/banner/';
    public const BANNER_WIDTH = 1920;
    public const BANNER_HEIGHT = 480;

    public const MOBILE_BANNER_WIDTH = 770;
    public const MOBILE_BANNER_HEIGHT = 430;


    public function getCategories(?Request $request = null)
    {
        $search = trim((string) ($request?->input('search', '') ?? ''));

        return self::query()
            ->with('parent:id,name')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%");
                });
            })
            ->when($request && $request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->orderBy('sort_order', 'asc')
            ->paginate(GlobalConstants::DEFAULT_PAGINATION)
            ->withQueryString();
    }

    final public function storeCategory(Request $request): Model
    {
        return self::query()->create($this->prepareData($request));
    }

    private function prepareData(Request $request): array
    {
        $data = [
            'name'              => $request->input('name'),
            'slug'              => Str::slug($request->input('slug')),
            'short_description' => $request->input('short_description'),
            'description'       => $request->input('description'),
            'meta_title'        => $request->input('meta_title'),
            'meta_description'  => $request->input('meta_description'),
            'canonical_url'     => $request->input('canonical_url') ?: null,
            'status'            => $request->input('status'),
            'sort_order'        => $request->input('sort_order'),
            'discount_percent'  => $request->filled('discount_percent') ? min(100, max(0, (float) $request->input('discount_percent'))) : null,
            'category_id'       => $this->resolveParentId($request),
            'icon_alt'          => trim((string) $request->input('icon_alt')) ?: null,
            'banner_alt'        => trim((string) $request->input('banner_alt')) ?: null,
            'mobile_banner_alt' => trim((string) $request->input('mobile_banner_alt')) ?: null,
        ];

        if ($request->hasFile('icon')) {
            $data['icon'] = (new ImageUploadManager())
                ->file($request->file('icon'))
                ->name(generateUniqueImageName($request->input('slug')))
                ->path(self::ICON_PATH)
                ->width(self::ICON_WIDTH)
                ->height(self::ICON_HEIGHT)
                ->upload();
        }

        if ($request->hasFile('banner')) {
            $data['banner'] = (new ImageUploadManager())
                ->file($request->file('banner'))
                ->name(generateUniqueImageName($request->input('slug')))
                ->path(self::BANNER_PATH)
                ->width(self::BANNER_WIDTH)
                ->height(self::BANNER_HEIGHT)
                ->upload();
        }

        if ($request->hasFile('mobile_banner')) {
            $data['mobile_banner'] = (new ImageUploadManager())
                ->file($request->file('mobile_banner'))
                ->name(generateUniqueImageName($request->input('slug') . '-mobile-banner'))
                ->path(self::BANNER_PATH)
                ->width(self::MOBILE_BANNER_WIDTH)
                ->height(self::MOBILE_BANNER_HEIGHT)
                ->upload();
        }
        return $data;
    }

    /**
     * @return Collection
     */
    final public function getCategoryAssoc(): Collection
    {
        return self::query()
            ->with('parent:id,name')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(static fn (Category $category) => [
                $category->id => $category->parent
                    ? $category->parent->name . ' › ' . $category->name
                    : $category->name,
            ]);
    }

    final public function updateCategory(Request $request): bool
    {
        $data = $this->prepareDataForUpdate($request);
        return $this->update($data);
    }

    private function prepareDataForUpdate(Request $request): array
    {
        $data = [
            'name'              => $request->input('name'),
            'slug'              => Str::slug($request->input('slug')),
            'short_description' => $request->input('short_description'),
            'description'       => $request->input('description'),
            'meta_title'        => $request->input('meta_title'),
            'meta_description'  => $request->input('meta_description'),
            'canonical_url'     => $request->input('canonical_url') ?: null,
            'status'            => $request->input('status'),
            'sort_order'        => $request->input('sort_order'),
            'discount_percent'  => $request->filled('discount_percent') ? min(100, max(0, (float) $request->input('discount_percent'))) : null,
            'category_id'       => $this->resolveParentId($request),
            'icon_alt'          => trim((string) $request->input('icon_alt')) ?: null,
            'banner_alt'        => trim((string) $request->input('banner_alt')) ?: null,
            'mobile_banner_alt' => trim((string) $request->input('mobile_banner_alt')) ?: null,
        ];

        // Handle icon upload and delete old icon if new one is uploaded
        if ($request->hasFile('icon')) {
            // Delete old icon if exists
            if ($this->icon) {
                $oldIconPath = str_replace(asset('storage'), '', $this->getRawOriginal('icon'));
                \Storage::disk('public')->delete($oldIconPath);
            }

            $data['icon'] = (new ImageUploadManager())
                ->file($request->file('icon'))
                ->name(generateUniqueImageName($request->input('slug') . '-icon'))
                ->path(self::ICON_PATH)
                ->width(self::ICON_WIDTH)
                ->height(self::ICON_HEIGHT)
                ->upload();
        }

        // Handle banner upload and delete old banner if new one is uploaded
        if ($request->hasFile('banner')) {
            // Delete old banner if exists
            if ($this->banner) {
                $oldBannerPath = str_replace(asset('storage'), '', $this->getRawOriginal('banner'));
                \Storage::disk('public')->delete($oldBannerPath);
            }

            $data['banner'] = (new ImageUploadManager())
                ->file($request->file('banner'))
                ->name(generateUniqueImageName($request->input('slug') . '-banner'))
                ->path(self::BANNER_PATH)
                ->width(self::BANNER_WIDTH)
                ->height(self::BANNER_HEIGHT)
                ->upload();
        }

        // Handle mobile banner upload and delete old mobile banner if new one is uploaded
        if ($request->hasFile('mobile_banner')) {
            if ($this->mobile_banner) {
                $oldMobileBannerPath = str_replace(asset('storage'), '', $this->getRawOriginal('mobile_banner'));
                \Storage::disk('public')->delete($oldMobileBannerPath);
            }

            $data['mobile_banner'] = (new ImageUploadManager())
                ->file($request->file('mobile_banner'))
                ->name(generateUniqueImageName($request->input('slug') . '-mobile-banner'))
                ->path(self::BANNER_PATH)
                ->width(self::MOBILE_BANNER_WIDTH)
                ->height(self::MOBILE_BANNER_HEIGHT)
                ->upload();
        }

        return $data;
    }

    final public function getStatusText(): string
    {
        return self::STATUS_LIST[$this->status] ?? 'Unknown';
    }

    final public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    // Nested category tree. The parent is stored in the self-referencing
    // `category_id` column, exposed to forms/requests as `parent_id`.
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'category_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'category_id');
    }

    public function getParentIdAttribute(): ?int
    {
        return $this->category_id ? (int) $this->category_id : null;
    }

    /**
     * Ids of every category below this one, excluding itself.
     *
     * @return array<int>
     */
    final public function descendantIds(): array
    {
        $ids = [];
        $queue = [$this->id];

        while ($queue !== []) {
            $children = self::query()->whereIn('category_id', $queue)->pluck('id')->all();
            $queue = array_values(array_diff($children, $ids));
            $ids = array_values(array_unique(array_merge($ids, $queue)));
        }

        return $ids;
    }

    /**
     * Category options usable as a parent, excluding the given category and its
     * descendants so the tree can never contain a cycle.
     */
    final public function getParentOptions(?int $excludeId = null): Collection
    {
        $query = self::query()->orderBy('name');

        if ($excludeId !== null) {
            $excluded = [$excludeId];
            $category = self::query()->find($excludeId);
            if ($category) {
                $excluded = array_merge($excluded, $category->descendantIds());
            }
            $query->whereNotIn('id', $excluded);
        }

        return $query->pluck('name', 'id');
    }

    private function resolveParentId(Request $request): ?int
    {
        $parentId = $request->input('parent_id');

        if (!$parentId) {
            return null;
        }

        $parentId = (int) $parentId;

        if ($this->exists && ($parentId === $this->id || in_array($parentId, $this->descendantIds(), true))) {
            return null;
        }

        return $parentId;
    }

    // Relationship with products (many-to-many category assignments)
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'category_product')->withTimestamps();
    }

    // Scope for active categories
    public function scopeActive($query)
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    // Scope for ordered categories
    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order', 'asc')->orderBy('created_at', 'desc');
    }

    // Accessor for icon URL
    public function getIconAttribute($value)
    {
        if (!$value) return null;

        // If value already contains a path, use it as is
        if (str_contains($value, '/')) {
            return asset('storage' . $value);
        }

        // Otherwise, construct the path using the constant
        return asset('storage' . self::ICON_PATH . $value);
    }

    // Accessor for banner URL
    public function getBannerAttribute($value)
    {
        if (!$value) return null;

        // If value already contains a path, use it as is
        if (str_contains($value, '/')) {
            return asset('storage' . $value);
        }

        // Otherwise, construct the path using the constant
        return asset('storage' . self::BANNER_PATH . $value);
    }

    // Get icon URL (reliable method)
    public function getIconUrlAttribute()
    {
        $value = $this->getRawOriginal('icon');
        if (!$value) return null;

        // If value already contains a path, use it as is
        if (str_contains($value, '/')) {
            return asset('storage' . $value);
        }

        // Otherwise, construct the path using the constant
        return asset('storage' . self::ICON_PATH . $value);
    }

    // Get banner URL (reliable method)
    public function getBannerUrlAttribute()
    {
        $value = $this->getRawOriginal('banner');
        if (!$value) return null;

        // If value already contains a path, use it as is
        if (str_contains($value, '/')) {
            return asset('storage' . $value);
        }

        // Otherwise, construct the path using the constant
        return asset('storage' . self::BANNER_PATH . $value);
    }

    // Get mobile banner URL
    public function getMobileBannerUrlAttribute()
    {
        $value = $this->getRawOriginal('mobile_banner');
        if (!$value) return null;

        if (str_contains($value, '/')) {
            return asset('storage' . $value);
        }

        return asset('storage' . self::BANNER_PATH . $value);
    }

    /**
     * Category id => parent id, cached for the whole request.
     *
     * @return array<int, int|null>
     */
    public static function parentMap(): array
    {
        if (! app()->bound('category.parent-map')) {
            app()->scoped('category.parent-map', static fn (): array => self::query()
                ->get(['id', 'category_id'])
                ->mapWithKeys(static fn ($category) => [
                    (int) $category->id => $category->category_id ? (int) $category->category_id : null,
                ])
                ->all());
        }

        return app()->make('category.parent-map');
    }

    /**
     * Effective category discount in percent for every category.
     *
     * A discount set on a parent also applies to all of its children; the
     * nearest ancestor with a discount wins, and a child can override it.
     *
     * @return array<int, float>
     */
    public static function discountMap(): array
    {
        if (! app()->bound('category.discount-map')) {
            app()->scoped('category.discount-map', static function (): array {
                $own      = self::query()->pluck('discount_percent', 'id')->all();
                $parents  = self::parentMap();
                $resolved = [];

                $resolve = static function (int $id, int $depth = 0) use (&$resolve, &$resolved, $own, $parents): float {
                    if (isset($resolved[$id])) {
                        return $resolved[$id];
                    }

                    $value = isset($own[$id]) && $own[$id] !== null ? (float) $own[$id] : null;

                    if ($value === null && $depth < 12 && ! empty($parents[$id])) {
                        $value = $resolve((int) $parents[$id], $depth + 1);
                    }

                    $resolved[$id] = $value === null ? 0.0 : min(100, max(0, $value));

                    return $resolved[$id];
                };

                foreach (array_keys($parents) as $id) {
                    $resolve((int) $id);
                }

                return $resolved;
            });
        }

        return app()->make('category.discount-map');
    }
}
