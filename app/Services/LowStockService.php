<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockBalance;
use Illuminate\Support\Collection;

class LowStockService
{
    /**
     * @param  array<int, int>  $branchIds
     * @return Collection<int, array{product: Product, branch: \App\Models\Branch, quantity: string, threshold: string}>
     */
    public function alerts(int $businessId, array $branchIds, ?int $branchId = null, string $search = ''): Collection
    {
        if ($branchIds === []) {
            return collect();
        }

        return StockBalance::query()
            ->where('stock_balances.business_id', $businessId)
            ->whereIn('stock_balances.branch_id', $branchIds)
            ->when($branchId !== null, fn ($q) => $q->where('stock_balances.branch_id', $branchId))
            ->join('products', function ($join) use ($businessId) {
                $join->on('products.id', '=', 'stock_balances.product_id')
                    ->where('products.business_id', '=', $businessId)
                    ->where('products.is_active', '=', true)
                    ->where('products.low_stock_threshold', '>', 0)
                    ->whereColumn('stock_balances.quantity', '<=', 'products.low_stock_threshold');
            })
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('products.name', 'like', $like)
                        ->orWhere('products.sku', 'like', $like)
                        ->orWhere('products.barcode', 'like', $like);
                });
            })
            ->select('stock_balances.*', 'products.low_stock_threshold as product_threshold')
            ->with(['product', 'branch'])
            ->orderBy('products.name')
            ->get()
            ->map(function (StockBalance $balance) {
                $product = $balance->product;
                return [
                    'product' => $product,
                    'branch' => $balance->branch,
                    'quantity' => (string) $balance->quantity,
                    'threshold' => (string) ($product?->low_stock_threshold ?? $balance->product_threshold ?? 0),
                ];
            })
            ->filter(fn ($row) => $row['product'] !== null && $row['branch'] !== null)
            ->values();
    }
}
