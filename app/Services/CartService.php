<?php

namespace App\Services;

use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\Product;
use Illuminate\Support\Str;

/**
 * Holds the POS cart in the server session.
 * Lines are keyed by a stable "{productId}:{variantId}" key so two variants
 * of the same product stay separate. Only product IDs, quantities and discounts
 * are stored. Prices and taxes are always read from the database.
 */
class CartService
{
    public const SESSION_KEY = 'pos_cart';

    public function __construct(private readonly PricingService $pricing)
    {
    }

    public function cart(): array
    {
        $cart = session(self::SESSION_KEY);

        if (! is_array($cart) || ! isset($cart['items']) || ! is_array($cart['items'])) {
            $cart = $this->freshCart();
            session([self::SESSION_KEY => $cart]);

            return $cart;
        }

        // A cart belongs to one business: drop it if the workspace changed.
        $currentBusinessId = $this->currentBusinessId();
        if ($currentBusinessId !== null && isset($cart['business_id']) && $cart['business_id'] !== null && (int) $cart['business_id'] !== $currentBusinessId) {
            $cart = $this->freshCart();
            session([self::SESSION_KEY => $cart]);

            return $cart;
        }
        if ($currentBusinessId !== null && ! isset($cart['business_id'])) {
            $cart['business_id'] = $currentBusinessId;
            session([self::SESSION_KEY => $cart]);
        }

        // Migrate carts stored under the old product_id-only keys.
        $normalized = $this->normalizeItems($cart['items']);
        if ($normalized !== $cart['items']) {
            $cart['items'] = $normalized;
            session([self::SESSION_KEY => $cart]);
        }

        return $cart;
    }

    public function save(array $cart): void
    {
        session([self::SESSION_KEY => $cart]);
    }

    /**
     * @return array<string, array{product_id: int, quantity: float, discount: float, variant_id: int|null, serial_ids: array<int, int>}>
     */
    public function items(): array
    {
        return $this->cart()['items'] ?? [];
    }

    public function lineKey(int $productId, ?int $variantId = null, array $modifiers = []): string
    {
        $base = $productId.':'.($variantId ?? 0);
        $ids = array_values(array_unique(array_map('intval', array_filter($modifiers, fn ($v) => $v !== null && $v !== ''))));
        sort($ids);

        return $ids === [] ? $base : $base.':'.substr(md5(implode(',', $ids)), 0, 10);
    }

    public function add(int $productId, float $quantity = 1.0, ?int $variantId = null, array $serialIds = [], array $modifiers = [], ?int $sellingUnitId = null): void
    {
        $cart = $this->cart();
        $quantity = round($quantity, 3);
        $modifierIds = array_values(array_unique(array_map('intval', array_filter($modifiers, fn ($v) => $v !== null && $v !== ''))));
        $key = $this->lineKey($productId, $variantId, $modifierIds);

        if (isset($cart['items'][$key])) {
            $cart['items'][$key]['quantity'] = round($cart['items'][$key]['quantity'] + $quantity, 3);
            if ($variantId !== null) {
                $cart['items'][$key]['variant_id'] = $variantId;
            }
            if ($serialIds !== []) {
                $cart['items'][$key]['serial_ids'] = array_values(array_unique(array_merge($cart['items'][$key]['serial_ids'] ?? [], $serialIds)));
            }
            if ($sellingUnitId !== null) {
                $cart['items'][$key]['selling_unit_id'] = $sellingUnitId;
            }
            if ($modifierIds !== []) {
                $cart['items'][$key]['modifiers'] = $modifierIds;
            } else {
                unset($cart['items'][$key]['modifiers']);
            }
        } else {
            $cart['items'][$key] = [
                'quantity' => $quantity,
                'discount' => 0.0,
                'variant_id' => $variantId,
                'serial_ids' => array_values(array_unique($serialIds)),
            ];
            if ($sellingUnitId !== null) {
                $cart['items'][$key]['selling_unit_id'] = $sellingUnitId;
            }
            if ($modifierIds !== []) {
                $cart['items'][$key]['modifiers'] = $modifierIds;
            }
        }

        $this->save($cart);
    }

    public function update(int|string $lineKey, float $quantity, float $discount = 0.0, ?int $variantId = null): void
    {
        $cart = $this->cart();
        $key = $this->resolveKey($cart['items'], $lineKey, $variantId);

        if ($key === null || ! isset($cart['items'][$key])) {
            return;
        }

        if ($quantity <= 0) {
            unset($cart['items'][$key]);
        } else {
            $existing = $cart['items'][$key];
            $cart['items'][$key] = [
                'quantity' => round($quantity, 3),
                'discount' => max(0.0, round($discount, 2)),
                'variant_id' => $existing['variant_id'] ?? $variantId,
                'serial_ids' => $existing['serial_ids'] ?? [],
            ];
            if (! empty($existing['modifiers'])) {
                $cart['items'][$key]['modifiers'] = $existing['modifiers'];
            }
        }

        $this->save($cart);
    }

    public function remove(int|string $lineKey, ?int $variantId = null): void
    {
        $cart = $this->cart();
        $key = $this->resolveKey($cart['items'], $lineKey, $variantId);

        if ($key !== null) {
            unset($cart['items'][$key]);
            $this->save($cart);
        }
    }

    public function clear(bool $keepCustomer = false): void
    {
        $cart = $this->freshCart();

        if ($keepCustomer) {
            $cart['customer_id'] = $this->cart()['customer_id'] ?? null;
        }

        $this->save($cart);
    }

    public function regenerateKey(): string
    {
        $cart = $this->cart();
        $cart['key'] = (string) Str::uuid();
        $this->save($cart);

        return $cart['key'];
    }

    public function key(): string
    {
        $cart = $this->cart();

        if (empty($cart['key'])) {
            $cart['key'] = (string) Str::uuid();
            $this->save($cart);
        }

        return $cart['key'];
    }

    public function customerId(): ?int
    {
        $id = $this->cart()['customer_id'] ?? null;

        return $id === null ? null : (int) $id;
    }

    public function customer(): ?Customer
    {
        $id = $this->customerId();

        return $id === null ? null : Customer::query()->find($id);
    }

    public function setCustomer(?int $customerId): void
    {
        $cart = $this->cart();
        $cart['customer_id'] = $customerId;
        $this->save($cart);
    }

    public function discountType(): ?string
    {
        $type = $this->cart()['discount_type'] ?? null;
        return $type === null ? null : (string) $type;
    }

    public function discountValue(): float
    {
        return (float) ($this->cart()['discount_value'] ?? 0);
    }

    public function setDiscount(?string $type, mixed $value): void
    {
        $cart = $this->cart();
        $cart['discount_type'] = $type === 'percent' ? 'percent' : ($type === 'amount' ? 'amount' : null);
        $cart['discount_value'] = max(0.0, round((float) $value, 2));
        $this->save($cart);
    }

    public function clearDiscount(): void
    {
        $cart = $this->cart();
        $cart['discount_type'] = null;
        $cart['discount_value'] = 0.0;
        $this->save($cart);
    }

    public function loadFromHeld(array $items, ?int $customerId, array $heldCart = []): void
    {
        $cart = $this->freshCart();

        foreach ($items as $key => $line) {
            if (! is_array($line)) {
                continue;
            }

            $productId = (int) ($line['product_id'] ?? $key);
            $variantId = isset($line['variant_id']) && $line['variant_id'] !== null ? (int) $line['variant_id'] : null;
            $modifiers = array_values(array_map('intval', array_filter((array) ($line['modifiers'] ?? []), fn ($v) => $v !== null && $v !== '')));
            $lineKey = $this->lineKey($productId, $variantId, $modifiers);

            $cart['items'][$lineKey] = [
                'quantity' => round((float) ($line['quantity'] ?? 0), 3),
                'discount' => max(0.0, round((float) ($line['discount'] ?? 0), 2)),
                'variant_id' => $variantId,
                'serial_ids' => $line['serial_ids'] ?? [],
            ];
            if (isset($line['selling_unit_id']) && $line['selling_unit_id'] !== null) {
                $cart['items'][$lineKey]['selling_unit_id'] = $line['selling_unit_id'];
            }
            if ($modifiers !== []) {
                $cart['items'][$lineKey]['modifiers'] = $modifiers;
            }
        }

        $cart['customer_id'] = $customerId;
        if (isset($heldCart['discount_type'])) {
            $cart['discount_type'] = $heldCart['discount_type'];
            $cart['discount_value'] = (float) ($heldCart['discount_value'] ?? 0);
        }
        $this->save($cart);
    }

    /**
     * @return array{lines: array<int, array<string, mixed>>, subtotal: float, discount_total: float, tax_total: float, total: float}
     */
    public function computed(): array
    {
        $items = $this->items();
        $empty = ['lines' => [], 'subtotal' => 0.0, 'discount_total' => 0.0, 'tax_total' => 0.0, 'total' => 0.0, 'cart_discount' => 0.0, 'cart_discount_type' => null, 'cart_discount_value' => 0.0];

        if ($items === []) {
            return $empty;
        }

        $businessId = $this->currentBusinessId();
        $productIds = array_values(array_unique(array_map(fn ($key) => (int) explode(':', (string) $key)[0], array_keys($items))));
        $productQuery = Product::query();
        if ($businessId !== null) {
            $productQuery->where('business_id', $businessId);
        } else {
            $productQuery->withoutGlobalScope('business');
        }
        $products = $productQuery->whereIn('id', $productIds)->get()->keyBy('id');
        $variantIds = array_values(array_unique(array_filter(array_map(fn ($item) => $item['variant_id'] !== null ? \App\Models\ProductVariant::canonicalId((int) $item['variant_id']) : null, $items))));
        $variantQuery = \App\Models\ProductVariant::query();
        if ($businessId !== null) {
            $variantQuery->where('business_id', $businessId);
        } else {
            $variantQuery->withoutGlobalScope('business');
        }
        $variants = $variantQuery->whereIn('id', $variantIds)->get()->keyBy('id');
        $settingsQuery = BusinessSetting::query();
        if ($businessId !== null) {
            $settingsQuery->where('business_id', $businessId);
        } else {
            $settingsQuery->withoutGlobalScope('business');
        }
        $settings = $settingsQuery->first();
        $taxEnabled = (bool) ($settings->tax_enabled ?? false);
        $customer = $this->customer();

        $lines = [];
        $subtotal = '0.00';
        $eligibleSubtotal = '0.00';
        $discountTotal = '0.00';
        $taxTotal = '0.00';
        $total = '0.00';

        foreach ($items as $lineKey => $item) {
            $productId = (int) explode(':', (string) $lineKey)[0];
            $product = $products->get($productId);

            if ($product === null) {
                continue;
            }

            $quantity = number_format((float) $item['quantity'], 3, '.', '');

            if (bccomp($quantity, '0', 3) <= 0) {
                continue;
            }

            $variant = null;
            if (! empty($item['variant_id'])) {
                $variant = $variants->get((int) \App\Models\ProductVariant::canonicalId((int) $item['variant_id']));
            }

            $price = $this->pricing->resolvePrice($product, $variant, $quantity, $customer);
            $modifierSnapshot = [];
            $modifierTotal = '0.00';
            $modifierIds = array_map('intval', (array) ($item['modifiers'] ?? []));
            if ($modifierIds !== []) {
                try {
                    $modifierSnapshot = app(ModifierService::class)->resolve($product, $modifierIds);
                    $modifierTotal = app(ModifierService::class)->total($modifierSnapshot);
                } catch (\Illuminate\Validation\ValidationException) {
                    $modifierSnapshot = [];
                    $modifierTotal = '0.00';
                }
            }
            $price = bcadd($price, $modifierTotal, 2);
            $lineSubtotal = $this->roundMoney(bcmul($price, $quantity, 6));
            $requestedDiscount = max(0.0, round((float) ($item['discount'] ?? 0), 2));
            $discount = number_format(min($requestedDiscount, (float) $lineSubtotal), 2, '.', '');
            $net = bcsub($lineSubtotal, $discount, 2);
            $taxRate = $taxEnabled ? (string) $product->tax_rate : '0.00';
            $tax = bccomp($taxRate, '0', 2) > 0
                ? $this->roundMoney(bcdiv(bcmul($net, $taxRate, 6), '100', 6))
                : '0.00';
            $lineTotal = bcadd($net, $tax, 2);

            $lines[] = [
                'line_key' => (string) $lineKey,
                'product_id' => $product->id,
                'variant_id' => $item['variant_id'] ?? null,
                'serial_ids' => $item['serial_ids'] ?? [],
                'name' => $product->name.($variant !== null ? ' ('.trim(($variant->size ?? '').' '.($variant->color ?? '')).')' : ''),
                'sku' => $variant?->sku ?: $product->sku,
                'unit' => $product->unit,
                'unit_id' => $product->unit_id,
                'selling_unit_id' => $item['selling_unit_id'] ?? null,
                'product_type' => $product->product_type,
                'track_stock' => (bool) $product->track_stock,
                'price' => $price,
                'quantity' => $quantity,
                'line_subtotal' => $lineSubtotal,
                'discount' => $discount,
                'discount_eligible' => (bool) $product->is_discount_eligible,
                'min_selling_price' => $product->min_selling_price,
                'net' => $net,
                'tax_rate' => $taxRate,
                'tax_amount' => $tax,
                'line_total' => $lineTotal,
                'is_active' => (bool) $product->is_active,
                'modifiers' => $modifierSnapshot,
                'modifier_total' => $modifierTotal,
            ];

            $subtotal = bcadd($subtotal, $lineSubtotal, 2);
            if ((bool) $product->is_discount_eligible) {
                $eligibleSubtotal = bcadd($eligibleSubtotal, $lineSubtotal, 2);
            }
            $discountTotal = bcadd($discountTotal, $discount, 2);
            $taxTotal = bcadd($taxTotal, $tax, 2);
            $total = bcadd($total, $lineTotal, 2);
        }

        // Cart-level discount (from the Discount button).
        $itemDiscountTotal = $discountTotal;
        $cartDiscount = '0.00';
        $type = $this->discountType();
        $value = $this->discountValue();
        if ($type !== null && $value > 0) {
            if ($type === 'percent') {
                $cartDiscount = bcdiv(bcmul($eligibleSubtotal, number_format($value, 2, '.', ''), 6), '100', 2);
            } else {
                $cartDiscount = number_format($value, 2, '.', '');
            }
            $maxCartDiscount = bcsub($eligibleSubtotal, $itemDiscountTotal, 2);
            if (bccomp($maxCartDiscount, '0', 2) < 0) {
                $maxCartDiscount = '0.00';
            }
            if (bccomp($cartDiscount, $maxCartDiscount, 2) > 0) {
                $cartDiscount = $maxCartDiscount;
            }
            if (bccomp($cartDiscount, '0', 2) < 0) {
                $cartDiscount = '0.00';
            }
            $discountTotal = bcadd($discountTotal, $cartDiscount, 2);
            $total = bcsub($total, $cartDiscount, 2);
            if (bccomp($total, '0', 2) < 0) {
                $total = '0.00';
            }
        }

        return [
            'lines' => $lines,
            'subtotal' => (float) $subtotal,
            'discount_total' => (float) $discountTotal,
            'tax_total' => (float) $taxTotal,
            'total' => (float) $total,
            'cart_discount' => (float) $cartDiscount,
            'cart_discount_type' => $type,
            'cart_discount_value' => $value,
        ];
    }

    private function roundMoney(string $value): string
    {
        $rounded = bccomp($value, '0', 6) >= 0
            ? bcadd($value, '0.005', 6)
            : bcsub($value, '0.005', 6);

        return bcadd($rounded, '0', 2);
    }

    private function freshCart(): array
    {
        return [
            'items' => [],
            'customer_id' => null,
            'key' => (string) Str::uuid(),
            'business_id' => $this->currentBusinessId(),
            'discount_type' => null,
            'discount_value' => 0.0,
        ];
    }

    private function currentBusinessId(): ?int
    {
        $id = session('current_business_id');

        if ($id === null) {
            try {
                $id = app(\App\Tenancy\TenantContext::class)->businessId();
            } catch (\Throwable $e) {
                $id = null;
            }
        }

        return $id === null ? null : (int) $id;
    }

    private function normalizeItems(array $items): array
    {
        $normalized = [];

        foreach ($items as $key => $item) {
            if (! is_array($item)) {
                continue;
            }

            $productId = (int) ($item['product_id'] ?? explode(':', (string) $key)[0]);
            if ($productId <= 0) {
                continue;
            }

            $variantId = isset($item['variant_id']) && $item['variant_id'] !== null ? (int) $item['variant_id'] : 0;
            $modifiers = array_values(array_map('intval', array_filter((array) ($item['modifiers'] ?? []), fn ($v) => $v !== null && $v !== '')));
            $lineKey = $this->lineKey($productId, $variantId === 0 ? null : $variantId, $modifiers);

            $normalized[$lineKey] = [
                'quantity' => round((float) ($item['quantity'] ?? 0), 3),
                'discount' => max(0.0, round((float) ($item['discount'] ?? 0), 2)),
                'variant_id' => $variantId === 0 ? null : $variantId,
                'serial_ids' => array_values(array_unique($item['serial_ids'] ?? [])),
            ];
            if (isset($item['selling_unit_id']) && $item['selling_unit_id'] !== null) {
                $normalized[$lineKey]['selling_unit_id'] = $item['selling_unit_id'];
            }
            if ($modifiers !== []) {
                $normalized[$lineKey]['modifiers'] = $modifiers;
            }
        }

        return $normalized;
    }

    private function resolveKey(array $items, int|string $lineKey, ?int $variantId = null): ?string
    {
        if (is_string($lineKey) && isset($items[$lineKey])) {
            return $lineKey;
        }

        if (is_int($lineKey) || ctype_digit((string) $lineKey)) {
            $productId = (int) $lineKey;
            if ($variantId !== null) {
                $key = $this->lineKey($productId, $variantId);
                return isset($items[$key]) ? $key : null;
            }

            // Prefer an exact product:0 key, otherwise the first matching product line.
            foreach (array_keys($items) as $key) {
                if ((int) explode(':', (string) $key)[0] === $productId) {
                    return (string) $key;
                }
            }
        }

        return null;
    }
}
