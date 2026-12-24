<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantStock;
use Illuminate\Validation\ValidationException;

class VariantGenerator
{
    public function generate(Product $product, array $attributes, array $defaults = []): array
    {
        $combinations = $this->combinations($attributes);

        if ($combinations === []) {
            throw ValidationException::withMessages([
                'attributes_json' => 'Enter at least one attribute with at least one value.',
            ]);
        }

        $created = [];

        foreach ($combinations as $index => $combination) {
            $combinationKey = ProductVariant::combinationKeyFor($combination);

            [$size, $color] = $this->deriveSizeAndColor($combination, $combinationKey);

            $variant = ProductVariant::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $product->business_id)
                ->where('product_id', $product->id)
                ->where(function ($query) use ($combinationKey, $size, $color) {
                    $query->where('combination_key', $combinationKey)
                        ->orWhere(function ($inner) use ($size, $color) {
                            $inner->where('size', $size)->where('color', $color);
                        });
                })
                ->first();

            $isNew = $variant === null;

            if ($isNew) {
                $variant = new ProductVariant([
                    'product_id' => $product->id,
                    'attributes' => $combination,
                    'combination_key' => $combinationKey,
                    'size' => $size,
                    'color' => $color,
                    'sku' => $this->uniqueSku($product, $index + 1),
                    'price_adjustment' => $defaults['price_adjustment'] ?? 0,
                    'selling_price' => $defaults['selling_price'] ?? null,
                    'cost_price' => $defaults['cost_price'] ?? null,
                    'stock_quantity' => $defaults['stock_quantity'] ?? 0,
                    'reorder_level' => $defaults['reorder_level'] ?? null,
                    'is_active' => true,
                ]);
                $variant->business_id = $product->business_id;
            } else {
                $variant->attributes = $combination;
                $variant->combination_key = $combinationKey;
                $variant->size = $size;
                $variant->color = $color;
                $variant->price_adjustment = $defaults['price_adjustment'] ?? $variant->price_adjustment;
                $variant->selling_price = $defaults['selling_price'] ?? $variant->selling_price;
                $variant->cost_price = $defaults['cost_price'] ?? $variant->cost_price;
                $variant->reorder_level = $defaults['reorder_level'] ?? $variant->reorder_level;
            }

            $variant->save();

            if ($isNew) {
                $branch = Branch::query()
                    ->withoutGlobalScope('business')
                    ->where('business_id', $product->business_id)
                    ->orderByDesc('is_default')
                    ->orderBy('id')
                    ->first();

                if ($branch !== null) {
                    ProductVariantStock::query()->updateOrCreate(
                        [
                            'branch_id' => $branch->id,
                            'product_variant_id' => $variant->id,
                        ],
                        [
                            'business_id' => $product->business_id,
                            'quantity' => $defaults['stock_quantity'] ?? 0,
                        ]
                    );
                }
            }

            $created[] = $variant;
        }

        return $created;
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function deriveSizeAndColor(array $combination, string $combinationKey): array
    {
        $sizeKeys = ['Size', 'size', 'Shoe size', 'shoe_size', 'Storage', 'storage', 'Storage capacity'];
        $colorKeys = ['Color', 'color', 'Colour', 'colour'];

        $size = null;
        $color = null;
        $used = [];

        foreach ($sizeKeys as $key) {
            if (isset($combination[$key]) && $combination[$key] !== '') {
                $size = (string) $combination[$key];
                $used[$key] = true;
                break;
            }
        }

        foreach ($colorKeys as $key) {
            if (isset($combination[$key]) && $combination[$key] !== '') {
                $color = (string) $combination[$key];
                $used[$key] = true;
                break;
            }
        }

        $hasExtra = false;
        foreach ($combination as $key => $value) {
            if (! isset($used[$key])) {
                $hasExtra = true;
                break;
            }
        }

        if ($size === null) {
            $size = 'C-'.substr($combinationKey, 0, 12);
        }

        $color = $color ?? '';

        if ($hasExtra) {
            $color = trim(substr(($color !== '' ? $color.' ' : '').'#'.substr($combinationKey, 0, 6)));
        }

        return [substr($size, 0, 40), substr($color, 0, 40)];
    }

    private function combinations(array $attributes): array
    {
        $result = [[]];

        foreach ($attributes as $name => $values) {
            $values = array_values(array_filter($values, fn ($value) => $value !== null && $value !== ''));

            if ($values === []) {
                continue;
            }

            $next = [];

            foreach ($result as $combination) {
                foreach ($values as $value) {
                    $next[] = array_merge($combination, [(string) $name => (string) $value]);
                }
            }

            $result = $next;
        }

        return $result === [[]] ? [] : $result;
    }

    private function uniqueSku(Product $product, int $number): string
    {
        $base = $product->sku ?: 'SKU';

        do {
            $sku = $base.'-V'.str_pad((string) $number, 3, '0', STR_PAD_LEFT);
            $exists = ProductVariant::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $product->business_id)
                ->where('sku', $sku)
                ->exists();
            $number++;
        } while ($exists);

        return $sku;
    }
}
