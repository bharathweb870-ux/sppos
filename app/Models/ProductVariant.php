<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductVariant extends Model
{
    use BelongsToBusiness;
    use SoftDeletes;

    protected $fillable = [
        'product_id', 'size', 'color', 'merged_into_variant_id', 'attributes', 'combination_key',
        'sku', 'barcode', 'price_adjustment', 'selling_price', 'cost_price', 'stock_quantity',
        'reorder_level', 'is_active',
    ];

    public function setSizeAttribute($value): void
    {
        $this->attributes['size'] = $value === null ? '' : (string) $value;
    }

    public function setColorAttribute($value): void
    {
        $this->attributes['color'] = $value === null ? '' : (string) $value;
    }

    protected function casts(): array
    {
        return [
            'attributes' => 'array',
            'price_adjustment' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'stock_quantity' => 'decimal:3',
            'reorder_level' => 'decimal:3',
            'is_active' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function mergedIntoVariant(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_variant_id');
    }

    public static function combinationKeyFor(array $attributes, ?string $size = null, ?string $color = null): string
    {
        $normalized = [];
        ksort($attributes);
        foreach ($attributes as $key => $value) {
            $normalized[strtolower(trim((string) $key))] = strtolower(trim((string) $value));
        }

        if ($normalized === []) {
            $normalized['size'] = strtolower(trim((string) $size));
            $normalized['color'] = strtolower(trim((string) $color));
        }

        return hash('sha256', json_encode($normalized));
    }

    public static function canonicalId(?int $variantId): ?int
    {
        if ($variantId === null || $variantId <= 0) {
            return $variantId;
        }

        $variant = static::withTrashed()->find($variantId);

        if ($variant === null) {
            return $variantId;
        }

        $seen = [];

        while (
            $variant->merged_into_variant_id !== null
            && ! isset($seen[$variant->id])
        ) {
            $seen[$variant->id] = true;
            $next = static::withTrashed()->find($variant->merged_into_variant_id);

            if ($next === null) {
                break;
            }

            $variant = $next;
        }

        return (int) $variant->id;
    }

    public static function resolveCanonicalId(?int $variantId): ?int
    {
        return static::canonicalId($variantId);
    }

    public static function canonicalVariantId(?int $variantId): ?int
    {
        return static::canonicalId($variantId);
    }

    public static function resolveToCanonicalId(?int $variantId): ?int
    {
        return static::canonicalId($variantId);
    }

    public function displayName(): string
    {
        $parts = [];
        foreach (($this->attributes ?? []) as $key => $value) {
            $parts[] = $key.': '.$value;
        }
        if ($parts === []) {
            $parts = array_filter([$this->size, $this->color]);
        }

        return implode(', ', $parts);
    }
}
