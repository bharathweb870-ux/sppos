<?php

namespace App\Services;

use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Validates and prices product modifiers on the server.
 * The browser only sends option IDs; names and prices are read from the database.
 */
class ModifierService
{
    /**
     * @return Collection<int, ModifierGroup>
     */
    public function groupsForProduct(Product $product): Collection
    {
        return ModifierGroup::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $product->business_id)
            ->where('is_active', true)
            ->whereHas('products', fn ($query) => $query->where('products.id', $product->id))
            ->with(['options' => fn ($query) => $query
                ->withoutGlobalScope('business')
                ->where('business_id', $product->business_id)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<int, mixed>  $optionIds
     * @return array<int, array{option_id: int, group_name: string, option_name: string, price_adjustment: string}>
     */
    public function resolve(Product $product, array $optionIds): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($optionIds, fn ($v) => $v !== null && $v !== ''))));
        $groups = $this->groupsForProduct($product);

        if ($groups->isEmpty()) {
            if ($ids !== []) {
                throw ValidationException::withMessages(['modifiers' => 'This product has no modifiers.']);
            }

            return [];
        }

        $allowedOptions = [];
        foreach ($groups as $group) {
            foreach ($group->options as $option) {
                $allowedOptions[(int) $option->id] = ['group' => $group, 'option' => $option];
            }
        }

        $selectedByGroup = [];
        foreach ($ids as $id) {
            if (! isset($allowedOptions[$id])) {
                throw ValidationException::withMessages(['modifiers' => 'Select valid modifiers for this product.']);
            }
            $groupId = (int) $allowedOptions[$id]['group']->id;
            $selectedByGroup[$groupId][] = $id;
        }

        $snapshot = [];
        foreach ($groups as $group) {
            $selected = $selectedByGroup[(int) $group->id] ?? [];
            $min = max((int) $group->min_selections, $group->is_required ? 1 : 0);
            $max = $group->max_selections !== null ? (int) $group->max_selections : null;

            if (count($selected) < $min) {
                throw ValidationException::withMessages([
                    'modifiers' => $group->name.' requires at least '.$min.' selection(s).',
                ]);
            }

            if ($max !== null && count($selected) > $max) {
                throw ValidationException::withMessages([
                    'modifiers' => $group->name.' allows at most '.$max.' selection(s).',
                ]);
            }

            foreach ($selected as $optionId) {
                $entry = $allowedOptions[$optionId];
                $snapshot[] = [
                    'option_id' => (int) $entry['option']->id,
                    'group_name' => (string) $entry['group']->name,
                    'option_name' => (string) $entry['option']->name,
                    'price_adjustment' => number_format((float) $entry['option']->price_adjustment, 2, '.', ''),
                ];
            }
        }

        return $snapshot;
    }

    /**
     * @param  array<int, array<string, mixed>>  $snapshot
     */
    public function total(array $snapshot): string
    {
        $total = '0.00';
        foreach ($snapshot as $modifier) {
            $total = bcadd($total, (string) ($modifier['price_adjustment'] ?? '0'), 2);
        }

        return $total;
    }

    /**
     * Data for POS dialogs. Prices are display values; the server resolves them again.
     *
     * @return array<int, array<string, mixed>>
     */
    public function dialogData(int $businessId): array
    {
        return ModifierGroup::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('is_active', true)
            ->with(['options' => fn ($query) => $query
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id'), 'products' => fn ($query) => $query->withoutGlobalScope('business')->where('business_id', $businessId)])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (ModifierGroup $group) => [
                'id' => (int) $group->id,
                'name' => $group->name,
                'is_required' => (bool) $group->is_required,
                'min_selections' => (int) $group->min_selections,
                'max_selections' => $group->max_selections !== null ? (int) $group->max_selections : null,
                'product_ids' => $group->products->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                'options' => $group->options->map(fn (ModifierOption $option) => [
                    'id' => (int) $option->id,
                    'name' => $option->name,
                    'price_adjustment' => number_format((float) $option->price_adjustment, 2, '.', ''),
                    'is_default' => (bool) $option->is_default,
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }
}
