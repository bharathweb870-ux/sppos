<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\ProductVariant;

/**
 * Resolves the selling price for a product/variant at a given quantity.
 * Order: customer price list -> default price list -> wholesale price -> variant/product price.
 */
class PricingService
{
    public function resolvePrice(Product $product, ?ProductVariant $variant, string|float $quantity, ?Customer $customer = null): string
    {
        $qty = $this->normalize($quantity);
        $businessId = (int) $product->business_id;

        $lists = [];
        if ($customer !== null && $customer->price_list_id !== null) {
            $list = PriceList::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('id', $customer->price_list_id)
                ->first();
            if ($list !== null && $list->isEffective()) {
                $lists[] = $list;
            }
        }

        $defaults = PriceList::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('is_default', true)
            ->orderBy('id')
            ->get();

        foreach ($defaults as $list) {
            if ($list->isEffective()) {
                $lists[] = $list;
            }
        }

        foreach ($lists as $list) {
            $item = $this->matchingItem($businessId, (int) $list->id, $product, $variant, $qty);
            if ($item !== null) {
                return (string) $item->price;
            }
        }

        // Wholesale price for wholesale customer groups when no price list applies.
        if ($product->wholesale_price !== null && $customer !== null && $customer->customer_group === 'wholesale') {
            return (string) $product->wholesale_price;
        }

        if ($variant !== null) {
            if ($variant->selling_price !== null) {
                return (string) $variant->selling_price;
            }

            return bcadd((string) $product->selling_price, (string) $variant->price_adjustment, 2);
        }

        return (string) $product->selling_price;
    }

    public function belowMinimum(Product $product, string $price): bool
    {
        if ($product->min_selling_price === null || bccomp((string) $product->min_selling_price, '0', 2) <= 0) {
            return false;
        }

        return bccomp($price, (string) $product->min_selling_price, 2) < 0;
    }

    private function matchingItem(int $businessId, int $listId, Product $product, ?ProductVariant $variant, string $qty): ?PriceListItem
    {
        $items = PriceListItem::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('price_list_id', $listId)
            ->where('product_id', $product->id)
            ->when($variant === null, fn ($query) => $query->whereNull('variant_id'))
            ->when($variant !== null, function ($query) use ($variant) {
                $query->where(function ($inner) use ($variant) {
                    $inner->where('variant_id', $variant->id)->orWhereNull('variant_id');
                });
            })
            ->orderByRaw('CASE WHEN variant_id IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('min_quantity')
            ->get();

        foreach ($items as $item) {
            if (bccomp($qty, (string) $item->min_quantity, 3) < 0) {
                continue;
            }

            if ($item->max_quantity !== null && bccomp($qty, (string) $item->max_quantity, 3) > 0) {
                continue;
            }

            return $item;
        }

        return null;
    }

    private function normalize(string|float $value): string
    {
        return number_format((float) $value, 3, '.', '');
    }
}
