<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Business;
use App\Models\BusinessSetting;
use App\Models\Product;
use App\Models\ProductRecipe;
use App\Models\Sale;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Recipe costing and ingredient stock consumption for restaurant/bakery products.
 */
class RecipeService
{
    public function __construct(
        private readonly UnitConversionService $units,
        private readonly StockService $stock,
    ) {
    }

    public function cost(ProductRecipe $recipe): string
    {
        $total = '0';

        foreach ($recipe->items as $item) {
            $ingredient = $item->ingredient;
            if ($ingredient === null) {
                continue;
            }

            $unit = $item->unit_id !== null
                ? Unit::query()->withoutGlobalScope('business')->find($item->unit_id)
                : null;

            $baseQty = $this->units->convertToProductBase((string) $item->quantity, $unit, $ingredient);
            $lineCost = bcmul($baseQty, (string) $ingredient->cost_price, 4);
            $total = bcadd($total, $lineCost, 4);
        }

        $yield = (string) ($recipe->yield_quantity ?? '1');
        if (bccomp($yield, '0', 3) <= 0) {
            return number_format((float) $total, 2, '.', '');
        }

        return number_format((float) bcdiv($total, $yield, 4), 2, '.', '');
    }

    /**
     * @return array<int, array{ingredient_id: int, quantity: string, product: Product}>
     */
    public function requirementsFor(Product $product, string $saleQuantity): array
    {
        $recipe = ProductRecipe::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $product->business_id)
            ->where('product_id', $product->id)
            ->where('is_active', true)
            ->with(['items.ingredient'])
            ->first();

        if ($recipe === null) {
            return [];
        }

        $yield = (string) $recipe->yield_quantity;
        if (bccomp($yield, '0', 3) <= 0) {
            return [];
        }

        $multiplier = bcdiv($saleQuantity, $yield, 6);
        $requirements = [];

        foreach ($recipe->items as $item) {
            $ingredient = $item->ingredient;
            if ($ingredient === null) {
                continue;
            }

            $unit = $item->unit_id !== null
                ? Unit::query()->withoutGlobalScope('business')->find($item->unit_id)
                : null;

            $basePerUnit = $this->units->convertToProductBase((string) $item->quantity, $unit, $ingredient);
            $required = bcmul($basePerUnit, $multiplier, 3);

            if (! isset($requirements[$ingredient->id])) {
                $requirements[$ingredient->id] = [
                    'ingredient_id' => $ingredient->id,
                    'quantity' => '0',
                    'product' => $ingredient,
                ];
            }

            $requirements[$ingredient->id]['quantity'] = bcadd($requirements[$ingredient->id]['quantity'], $required, 3);
        }

        return array_values($requirements);
    }

    public function deductForSale(Business $business, Branch $branch, Sale $sale, User $user): int
    {
        $settings = BusinessSetting::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->first();

        if (($settings?->recipe_deduction_timing ?? 'at_sale') !== 'at_sale') {
            return 0;
        }

        // Never deduct ingredients twice for the same sale.
        $alreadyDeducted = StockMovement::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->where('type', 'recipe_consumption')
            ->where('reference_type', 'sale')
            ->where('reference_id', $sale->id)
            ->exists();

        if ($alreadyDeducted) {
            return 0;
        }

        $items = $sale->items()->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->get();

        $required = [];

        foreach ($items as $item) {
            $product = Product::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)
                ->whereKey($item->product_id)
                ->first();

            if ($product === null) {
                continue;
            }

            foreach ($this->requirementsFor($product, (string) $item->quantity) as $req) {
                if (! isset($required[$req['ingredient_id']])) {
                    $required[$req['ingredient_id']] = [
                        'ingredient_id' => $req['ingredient_id'],
                        'quantity' => '0',
                        'product' => $req['product'],
                        'reason' => 'Recipe ingredients for '.$product->name,
                    ];
                }
                $required[$req['ingredient_id']]['quantity'] = bcadd($required[$req['ingredient_id']]['quantity'], $req['quantity'], 3);
            }
        }

        if ($required === []) {
            return 0;
        }

        if (! $settings?->allow_negative_stock) {
            foreach ($required as $entry) {
                $balance = StockBalance::query()
                    ->withoutGlobalScope('business')
                    ->where('business_id', $business->id)
                    ->where('branch_id', $branch->id)
                    ->where('product_id', $entry['ingredient_id'])
                    ->lockForUpdate()
                    ->first();

                $available = $balance === null ? '0' : (string) $balance->quantity;

                if (bccomp($available, $entry['quantity'], 3) < 0) {
                    $name = $entry['product']->name;
                    $unit = $entry['product']->unit;

                    throw ValidationException::withMessages([
                        'stock' => 'Not enough ingredient stock for '.$name.'. Required '.$this->format($entry['quantity']).' '.$unit.', available '.$this->format($available).' '.$unit.'.',
                    ]);
                }
            }
        }

        $count = 0;
        foreach ($required as $entry) {
            $this->stock->change(
                (int) $business->id,
                (int) $branch->id,
                (int) $entry['ingredient_id'],
                '-'.$entry['quantity'],
                'recipe_consumption',
                [
                    'user_id' => $user->id,
                    'reference_type' => 'sale',
                    'reference_id' => $sale->id,
                    'reason' => $entry['reason'],
                    'product_name' => $entry['product']->name,
                    'unit' => $entry['product']->unit,
                ]
            );
            $count++;
        }

        return $count;
    }

    /**
     * Deduct ingredients when the kitchen completes/serves an order, when the
     * business setting is on_kitchen_complete. Never deducts twice for the
     * same order or sale.
     */
    public function deductForKitchenOrder(\App\Models\KitchenOrder $order, User $user): int
    {
        return DB::transaction(function () use ($order, $user) {
            $businessId = (int) $order->business_id;
            $settings = BusinessSetting::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->first();

            if (($settings?->recipe_deduction_timing ?? 'at_sale') !== 'on_kitchen_complete') {
                return 0;
            }

            $already = StockMovement::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('type', 'recipe_consumption')
                ->where(function ($query) use ($order) {
                    $query->where(function ($inner) use ($order) {
                        $inner->where('reference_type', 'kitchen_order')->where('reference_id', $order->id);
                    });
                    if ($order->sale_id !== null) {
                        $query->orWhere(function ($inner) use ($order) {
                            $inner->where('reference_type', 'sale')->where('reference_id', $order->sale_id);
                        });
                    }
                })
                ->exists();

            if ($already) {
                return 0;
            }

            $items = \App\Models\KitchenOrderItem::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('kitchen_order_id', $order->id)
                ->where('kitchen_status', '!=', 'cancelled')
                ->get();

            $lines = [];
            if ($items->isNotEmpty()) {
                foreach ($items as $item) {
                    if ($item->product_id !== null) {
                        $lines[] = ['product_id' => (int) $item->product_id, 'quantity' => (string) $item->quantity];
                    }
                }
            } else {
                foreach ((array) ($order->items ?? []) as $item) {
                    if (is_array($item) && ! empty($item['product_id']) && ! empty($item['quantity'])) {
                        $lines[] = ['product_id' => (int) $item['product_id'], 'quantity' => (string) $item['quantity']];
                    }
                }
            }

            $required = [];
            foreach ($lines as $line) {
                $product = Product::query()->withoutGlobalScope('business')
                    ->where('business_id', $businessId)
                    ->whereKey($line['product_id'])
                    ->first();
                if ($product === null) {
                    continue;
                }
                foreach ($this->requirementsFor($product, $line['quantity']) as $req) {
                    if (! isset($required[$req['ingredient_id']])) {
                        $required[$req['ingredient_id']] = [
                            'ingredient_id' => $req['ingredient_id'],
                            'quantity' => '0',
                            'product' => $req['product'],
                            'reason' => 'Recipe ingredients for order '.($order->order_number ?: '#'.$order->id),
                        ];
                    }
                    $required[$req['ingredient_id']]['quantity'] = bcadd($required[$req['ingredient_id']]['quantity'], $req['quantity'], 3);
                }
            }

            if ($required === []) {
                return 0;
            }

            if (! $settings?->allow_negative_stock) {
                foreach ($required as $entry) {
                    $balance = StockBalance::query()
                        ->withoutGlobalScope('business')
                        ->where('business_id', $businessId)
                        ->where('branch_id', $order->branch_id)
                        ->where('product_id', $entry['ingredient_id'])
                        ->lockForUpdate()
                        ->first();
                    $available = $balance === null ? '0' : (string) $balance->quantity;
                    if (bccomp($available, $entry['quantity'], 3) < 0) {
                        $name = $entry['product']->name;
                        $unit = $entry['product']->unit;
                        throw ValidationException::withMessages([
                            'stock' => 'Not enough ingredient stock for '.$name.'. Required '.$this->format($entry['quantity']).' '.$unit.', available '.$this->format($available).' '.$unit.'.',
                        ]);
                    }
                }
            }

            $count = 0;
            foreach ($required as $entry) {
                $this->stock->change(
                    $businessId,
                    (int) $order->branch_id,
                    (int) $entry['ingredient_id'],
                    '-'.$entry['quantity'],
                    'recipe_consumption',
                    [
                        'user_id' => $user->id,
                        'reference_type' => 'kitchen_order',
                        'reference_id' => $order->id,
                        'reason' => $entry['reason'],
                        'product_name' => $entry['product']->name,
                        'unit' => $entry['product']->unit,
                    ]
                );
                $count++;
            }

            return $count;
        });
    }

    public function validateItem(Product $ingredient, string $quantity, ?Unit $unit): void
    {
        if (bccomp($quantity, '0', 3) <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'Ingredient quantity must be more than zero.',
            ]);
        }

        // Throws a validation error when units are incompatible.
        $this->units->convertToProductBase($quantity, $unit, $ingredient);
    }

    private function format(string $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
    }
}
