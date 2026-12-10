<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    protected $table = 'order_items';
    protected $guarded = [];
    public $timestamps = true;

    // No relations to products enforced (per requirement)
    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function variation()
    {
        return $this->belongsTo(ProductVariation::class, 'variation_id');
    }

    /**
     * Name to print on documents: the snapshot taken at order time, then the
     * live product name, then a readable fallback (custom lines have no product).
     */
    public function getDisplayNameAttribute(): string
    {
        $name = trim((string) $this->product_name);

        if ($name !== '') {
            return $name;
        }

        $productName = trim((string) optional($this->product)->name);

        if ($productName !== '') {
            return $productName;
        }

        return $this->product_id ? 'Product #' . $this->product_id : 'Custom item';
    }
}

