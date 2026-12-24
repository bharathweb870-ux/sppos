<?php

namespace App\Services;

use App\Models\BusinessSetting;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Validation\ValidationException;

/**
 * Single entry point for stock quantity changes.
 * Every change writes a stock movement row with the resulting balance.
 * Callers wrap this in a DB transaction.
 */
class StockService
{
    /**
     * @param  string  $delta  Signed quantity as a decimal string, for example "5.000" or "-2.000".
     * @param  array{user_id?: int|null, reference_type?: string|null, reference_id?: int|null, reason?: string|null, product_name?: string|null, unit?: string|null, product_variant_id?: int|null, product_batch_id?: int|null, product_serial_id?: int|null, warehouse_location_id?: int|null}  $meta
     */
    public function change(int $businessId, int $branchId, int $productId, string $delta, string $type, array $meta = []): StockMovement
    {
        $balance = StockBalance::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->lockForUpdate()
            ->first();

        if ($balance === null) {
            $balance = new StockBalance([
                'branch_id' => $branchId,
                'product_id' => $productId,
                'quantity' => '0.000',
                'reserved_quantity' => '0.000',
            ]);
            $balance->business_id = $businessId;
            $balance->save();

            $balance = StockBalance::query()
                ->withoutGlobalScope('business')
                ->whereKey($balance->id)
                ->lockForUpdate()
                ->firstOrFail();
        }

        $current = (string) $balance->quantity;
        $newQuantity = bcadd($current, $delta, 3);

        if (bccomp($newQuantity, '0', 3) < 0 && ! $this->negativeStockAllowed($businessId)) {
            $name = $meta['product_name'] ?? 'this product';
            $unit = $meta['unit'] ?? '';
            $available = rtrim(rtrim($current, '0'), '.');

            throw ValidationException::withMessages([
                'stock' => 'Not enough stock for '.$name.'. Available: '.$available.($unit !== '' ? ' '.$unit : '').'.',
            ]);
        }

        $balance->quantity = $newQuantity;
        $balance->save();

        $movement = new StockMovement([
            'branch_id' => $branchId,
            'product_id' => $productId,
            'product_variant_id' => $meta['product_variant_id'] ?? null,
            'user_id' => $meta['user_id'] ?? null,
            'type' => $type,
            'quantity_change' => $delta,
            'balance_after' => $newQuantity,
            'reference_type' => $meta['reference_type'] ?? null,
            'reference_id' => $meta['reference_id'] ?? null,
            'product_batch_id' => $meta['product_batch_id'] ?? null,
            'product_serial_id' => $meta['product_serial_id'] ?? null,
            'reason' => $meta['reason'] ?? null,
        ]);
        $movement->business_id = $businessId;
        $movement->save();

        return $movement;
    }

    /**
     * Change stock held in a warehouse and write the shared ledger.
     */
    public function changeWarehouse(int $businessId, int $warehouseId, int $productId, string $delta, string $type, array $meta = []): StockMovement
    {
        $warehouse = Warehouse::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->whereKey($warehouseId)
            ->first();

        if ($warehouse === null) {
            throw ValidationException::withMessages(['warehouse' => 'Select a valid warehouse for this business.']);
        }

        $stock = WarehouseStock::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->whereNull('product_variant_id')
            ->when(! empty($meta['warehouse_location_id']), fn ($query) => $query->where('warehouse_location_id', $meta['warehouse_location_id']))
            ->lockForUpdate()
            ->first();

        if ($stock === null) {
            $stock = new WarehouseStock([
                'warehouse_id' => $warehouseId,
                'warehouse_location_id' => $meta['warehouse_location_id'] ?? null,
                'product_id' => $productId,
                'product_variant_id' => null,
                'quantity' => '0.000',
                'reserved_quantity' => '0.000',
            ]);
            $stock->business_id = $businessId;
            $stock->save();

            $stock = WarehouseStock::query()
                ->withoutGlobalScope('business')
                ->whereKey($stock->id)
                ->lockForUpdate()
                ->firstOrFail();
        }

        $current = (string) $stock->quantity;
        $newQuantity = bcadd($current, $delta, 3);

        if (bccomp($newQuantity, '0', 3) < 0 && ! $this->negativeStockAllowed($businessId)) {
            $name = $meta['product_name'] ?? 'this product';
            $unit = $meta['unit'] ?? '';
            $available = rtrim(rtrim($current, '0'), '.');

            throw ValidationException::withMessages([
                'stock' => 'Not enough warehouse stock for '.$name.'. Available: '.$available.($unit !== '' ? ' '.$unit : '').'.',
            ]);
        }

        $stock->quantity = $newQuantity;
        $stock->save();

        $movement = new StockMovement([
            'branch_id' => $warehouse->branch_id,
            'warehouse_id' => $warehouseId,
            'warehouse_location_id' => $meta['warehouse_location_id'] ?? null,
            'product_id' => $productId,
            'product_variant_id' => $meta['product_variant_id'] ?? null,
            'user_id' => $meta['user_id'] ?? null,
            'type' => $type,
            'quantity_change' => $delta,
            'balance_after' => $newQuantity,
            'reference_type' => $meta['reference_type'] ?? null,
            'reference_id' => $meta['reference_id'] ?? null,
            'product_batch_id' => $meta['product_batch_id'] ?? null,
            'product_serial_id' => $meta['product_serial_id'] ?? null,
            'reason' => $meta['reason'] ?? null,
        ]);
        $movement->business_id = $businessId;
        $movement->save();

        return $movement;
    }

    public function reserve(int $businessId, int $branchId, int $productId, string $quantity, array $meta = []): void
    {
        $balance = StockBalance::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->lockForUpdate()
            ->first();

        if ($balance === null) {
            throw ValidationException::withMessages(['stock' => 'There is no stock to reserve for this product.']);
        }

        $available = bcsub((string) $balance->quantity, (string) $balance->reserved_quantity, 3);

        if (bccomp($available, $quantity, 3) < 0) {
            throw ValidationException::withMessages(['stock' => 'Not enough available stock to reserve.']);
        }

        $balance->reserved_quantity = bcadd((string) $balance->reserved_quantity, $quantity, 3);
        $balance->save();

        $movement = new StockMovement([
            'branch_id' => $branchId,
            'product_id' => $productId,
            'user_id' => $meta['user_id'] ?? null,
            'type' => 'reservation',
            'quantity_change' => '0.000',
            'balance_after' => (string) $balance->quantity,
            'reference_type' => $meta['reference_type'] ?? null,
            'reference_id' => $meta['reference_id'] ?? null,
            'reason' => $meta['reason'] ?? 'Stock reserved',
        ]);
        $movement->business_id = $businessId;
        $movement->save();
    }

    /**
     * Change stock held for a product variant in a branch and write the shared ledger.
     */
    public function changeVariant(int $businessId, int $branchId, int $productVariantId, string $delta, string $type, array $meta = []): void
    {
        $stock = \App\Models\ProductVariantStock::query()
            ->where('business_id', $businessId)
            ->where('branch_id', $branchId)
            ->where('product_variant_id', $productVariantId)
            ->lockForUpdate()
            ->first();

        if ($stock === null) {
            $stock = new \App\Models\ProductVariantStock([
                'business_id' => $businessId,
                'branch_id' => $branchId,
                'product_variant_id' => $productVariantId,
                'quantity' => '0.000',
            ]);
            $stock->save();

            $stock = \App\Models\ProductVariantStock::query()
                ->whereKey($stock->id)
                ->lockForUpdate()
                ->firstOrFail();
        }

        $current = (string) $stock->quantity;
        $newQuantity = bcadd($current, $delta, 3);

        if (bccomp($newQuantity, '0', 3) < 0 && ! $this->negativeStockAllowed($businessId)) {
            $name = $meta['product_name'] ?? 'this variant';
            $unit = $meta['unit'] ?? '';
            $available = rtrim(rtrim($current, '0'), '.');

            throw ValidationException::withMessages([
                'stock' => 'Not enough variant stock for '.$name.'. Available: '.$available.($unit !== '' ? ' '.$unit : '').'.',
            ]);
        }

        $stock->quantity = $newQuantity;
        $stock->save();

        $variant = \App\Models\ProductVariant::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->whereKey($productVariantId)
            ->first();

        if ($variant !== null) {
            $variant->stock_quantity = (string) \App\Models\ProductVariantStock::query()
                ->where('product_variant_id', $variant->id)
                ->sum('quantity');
            $variant->save();
        }

        $movement = new StockMovement([
            'branch_id' => $branchId,
            'product_id' => $meta['product_id'] ?? 0,
            'product_variant_id' => $productVariantId,
            'user_id' => $meta['user_id'] ?? null,
            'type' => $type,
            'quantity_change' => $delta,
            'balance_after' => $newQuantity,
            'reference_type' => $meta['reference_type'] ?? null,
            'reference_id' => $meta['reference_id'] ?? null,
            'reason' => $meta['reason'] ?? null,
        ]);
        $movement->business_id = $businessId;
        $movement->save();
    }

    public function quantity(int $businessId, int $branchId, int $productId): string
    {
        $value = StockBalance::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->value('quantity');

        return $value === null ? '0.000' : (string) $value;
    }

    public function availableQuantity(int $businessId, int $branchId, int $productId): string
    {
        $row = StockBalance::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->first();

        if ($row === null) {
            return '0.000';
        }

        return bcsub((string) $row->quantity, (string) $row->reserved_quantity, 3);
    }

    private function negativeStockAllowed(int $businessId): bool
    {
        $value = BusinessSetting::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->value('allow_negative_stock');

        return (bool) $value;
    }
}
