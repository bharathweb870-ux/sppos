<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Product extends Model
{
    use BelongsToBusiness;

    public const TYPES = [
        'standard' => 'Standard product',
        'variable' => 'Variable product',
        'service' => 'Service',
        'bundle' => 'Bundle / composite product',
        'manufactured' => 'Manufactured product',
        'raw_material' => 'Raw material',
        'ingredient' => 'Ingredient',
        'rental' => 'Rental product',
        'prepared_food' => 'Prepared Food',
    ];

    protected $fillable = [
        'category_id', 'brand_id', 'business_type_id', 'supplier_id', 'name', 'sku', 'barcode',
        'description', 'unit', 'unit_id', 'purchase_unit_id', 'selling_unit_id', 'product_type',
        'image_path', 'cost_price', 'selling_price', 'wholesale_price', 'min_selling_price', 'min_order_quantity',
        'tax_rate', 'is_discount_eligible', 'is_tax_exempt', 'track_stock', 'low_stock_threshold',
        'max_stock', 'warranty_months', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'wholesale_price' => 'decimal:2',
            'min_selling_price' => 'decimal:2',
            'min_order_quantity' => 'decimal:3',
            'tax_rate' => 'decimal:2',
            'low_stock_threshold' => 'decimal:3',
            'max_stock' => 'decimal:3',
            'is_discount_eligible' => 'boolean',
            'is_tax_exempt' => 'boolean',
            'track_stock' => 'boolean',
            'is_active' => 'boolean',
            'warranty_months' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function businessType(): BelongsTo
    {
        return $this->belongsTo(BusinessType::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function purchaseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'purchase_unit_id');
    }

    public function sellingUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'selling_unit_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function serials(): HasMany
    {
        return $this->hasMany(ProductSerial::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(ProductBatch::class);
    }

    public function stockBalances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function productUnits(): HasMany
    {
        return $this->hasMany(ProductUnit::class);
    }

    public function attributeValues(): HasMany
    {
        return $this->hasMany(ProductAttributeValue::class);
    }

    public function priceListItems(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }

    public function recipe(): HasOne
    {
        return $this->hasOne(ProductRecipe::class);
    }

    public function modifierGroups(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(ModifierGroup::class, 'product_modifier_group', 'product_id', 'modifier_group_id')
            ->withTimestamps();
    }

    public function bundleComponents(): HasMany
    {
        return $this->hasMany(ProductBundle::class, 'bundle_product_id');
    }

    public function isService(): bool
    {
        return $this->product_type === 'service' || ! $this->track_stock;
    }

    public function marginAmount(): string
    {
        return bcsub((string) $this->selling_price, (string) $this->cost_price, 2);
    }

    public function marginPercentage(): ?string
    {
        if (bccomp((string) $this->selling_price, '0', 2) <= 0) {
            return null;
        }

        return bcmul(bcdiv($this->marginAmount(), (string) $this->selling_price, 6), '100', 2);
    }
}
