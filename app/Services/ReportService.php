<?php

namespace App\Services;

use App\Models\CustomerPayment;
use App\Models\Expense;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Refund;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\StockBalance;
use App\Models\SupplierPayment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Runs the tenant-scoped queries used by the reports and analytics screens.
 * Every query is limited to one business and to the branches the user can access.
 */
class ReportService
{
    /**
     * @param  array<int, int>  $allowedBranchIds
     */
    public function salesMetrics(int $businessId, array $allowedBranchIds, ?int $branchId, string $from, string $to): array
    {
        $query = $this->salesQuery($businessId, $allowedBranchIds, $branchId, $from, $to);

        $row = (clone $query)
            ->selectRaw('COUNT(*) as sale_count, COALESCE(SUM(subtotal), 0) as subtotal, COALESCE(SUM(discount_total), 0) as discounts, COALESCE(SUM(tax_total), 0) as tax, COALESCE(SUM(total), 0) as total, COALESCE(SUM(paid_total), 0) as paid, COALESCE(SUM(due_total), 0) as due, COALESCE(SUM(refunded_total), 0) as refunded, COALESCE(SUM(change_amount), 0) as change_total')
            ->first();

        $count = (int) ($row->sale_count ?? 0);
        $total = (float) ($row->total ?? 0);

        return [
            'count' => $count,
            'subtotal' => (float) ($row->subtotal ?? 0),
            'discounts' => (float) ($row->discounts ?? 0),
            'tax' => (float) ($row->tax ?? 0),
            'total' => $total,
            'paid' => (float) ($row->paid ?? 0),
            'due' => (float) ($row->due ?? 0),
            'refunded' => (float) ($row->refunded ?? 0),
            'change' => (float) ($row->change_total ?? 0),
            'average' => $count > 0 ? $total / $count : 0.0,
            'net_sales' => round($total - (float) ($row->refunded ?? 0), 2),
            'net_paid' => round((float) ($row->paid ?? 0) - (float) ($row->refunded ?? 0), 2),
        ];
    }

    /**
     * @param  array<int, int>  $allowedBranchIds
     */
    public function salesRows(int $businessId, array $allowedBranchIds, ?int $branchId, string $from, string $to): Collection
    {
        return $this->salesQuery($businessId, $allowedBranchIds, $branchId, $from, $to)
            ->with(['customer', 'branch', 'user'])
            ->orderByDesc('sold_at')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @param  array<int, int>  $allowedBranchIds
     */
    public function dailySales(int $businessId, array $allowedBranchIds, ?int $branchId, string $from, string $to): Collection
    {
        $tz = $this->timezone($businessId);

        return $this->salesQuery($businessId, $allowedBranchIds, $branchId, $from, $to)
            ->get()
            ->groupBy(fn ($sale) => $sale->sold_at->copy()->timezone($tz)->toDateString())
            ->map(fn ($rows, $day) => [
                'day' => (string) $day,
                'count' => $rows->count(),
                'total' => (float) $rows->sum('total'),
            ])
            ->sortBy('day')
            ->values();
    }

    /**
     * @param  array<int, int>  $allowedBranchIds
     */
    public function topProducts(int $businessId, array $allowedBranchIds, ?int $branchId, string $from, string $to, int $limit = 10): Collection
    {
        $query = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.business_id', $businessId)
            ->whereBetween('sales.sold_at', $this->utcRange($businessId, $from, $to))
            ->when($allowedBranchIds === [], fn ($inner) => $inner->whereRaw('1 = 0'))
            ->when($allowedBranchIds !== [], fn ($inner) => $inner->whereIn('sales.branch_id', $allowedBranchIds))
            ->when($branchId !== null, fn ($inner) => $inner->where('sales.branch_id', $branchId));

        return $query
            ->selectRaw('sale_items.product_name, sale_items.sku, SUM(sale_items.quantity) as quantity, SUM(sale_items.line_total) as revenue')
            ->groupBy('sale_items.product_name', 'sale_items.sku')
            ->orderByDesc('revenue')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'product_name' => (string) $row->product_name,
                'sku' => (string) ($row->sku ?? ''),
                'quantity' => (float) $row->quantity,
                'revenue' => (float) $row->revenue,
            ]);
    }

    /**
     * @param  array<int, int>  $allowedBranchIds
     */
    public function paymentBreakdown(int $businessId, array $allowedBranchIds, ?int $branchId, string $from, string $to): Collection
    {
        return SalePayment::query()
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->where('sales.business_id', $businessId)
            ->whereBetween('sales.sold_at', $this->utcRange($businessId, $from, $to))
            ->when($allowedBranchIds === [], fn ($inner) => $inner->whereRaw('1 = 0'))
            ->when($allowedBranchIds !== [], fn ($inner) => $inner->whereIn('sales.branch_id', $allowedBranchIds))
            ->when($branchId !== null, fn ($inner) => $inner->where('sales.branch_id', $branchId))
            ->selectRaw('sale_payments.method, COUNT(*) as payment_count, COALESCE(SUM(sale_payments.amount), 0) as amount')
            ->groupBy('sale_payments.method')
            ->orderByDesc('amount')
            ->get()
            ->map(fn ($row) => [
                'method' => (string) $row->method,
                'label' => Sale::PAYMENT_METHODS[$row->method] ?? ucfirst(str_replace('_', ' ', (string) $row->method)),
                'count' => (int) $row->payment_count,
                'amount' => (float) $row->amount,
            ]);
    }

    /**
     * @param  array<int, int>  $allowedBranchIds
     */
    public function salesByBranch(int $businessId, array $allowedBranchIds, ?int $branchId, string $from, string $to): Collection
    {
        return $this->salesQuery($businessId, $allowedBranchIds, $branchId, $from, $to)
            ->join('branches', 'branches.id', '=', 'sales.branch_id')
            ->selectRaw('sales.branch_id, branches.name as branch_name, COUNT(*) as sale_count, COALESCE(SUM(sales.total), 0) as total')
            ->groupBy('sales.branch_id', 'branches.name')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'branch_name' => (string) $row->branch_name,
                'count' => (int) $row->sale_count,
                'total' => (float) $row->total,
            ]);
    }

    /**
     * @param  array<int, int>  $allowedBranchIds
     */
    public function taxSummary(int $businessId, array $allowedBranchIds, ?int $branchId, string $from, string $to): Collection
    {
        return SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.business_id', $businessId)
            ->whereBetween('sales.sold_at', $this->utcRange($businessId, $from, $to))
            ->when($allowedBranchIds === [], fn ($inner) => $inner->whereRaw('1 = 0'))
            ->when($allowedBranchIds !== [], fn ($inner) => $inner->whereIn('sales.branch_id', $allowedBranchIds))
            ->when($branchId !== null, fn ($inner) => $inner->where('sales.branch_id', $branchId))
            ->selectRaw('sale_items.tax_rate, COALESCE(SUM(sale_items.line_subtotal), 0) as taxable, COALESCE(SUM(sale_items.tax_amount), 0) as tax')
            ->groupBy('sale_items.tax_rate')
            ->orderBy('sale_items.tax_rate')
            ->get()
            ->map(fn ($row) => [
                'rate' => (float) $row->tax_rate,
                'taxable' => (float) $row->taxable,
                'tax' => (float) $row->tax,
            ]);
    }

    /**
     * @param  array<int, int>  $allowedBranchIds
     * @return array{rows: Collection<int, array<string, mixed>>, totals: array{cost: float, retail: float, quantity: float}}
     */
    public function inventoryRows(int $businessId, array $allowedBranchIds, ?int $branchId): array
    {
        $rows = StockBalance::query()
            ->where('business_id', $businessId)
            ->when($allowedBranchIds === [], fn ($inner) => $inner->whereRaw('1 = 0'))
            ->when($allowedBranchIds !== [], fn ($inner) => $inner->whereIn('branch_id', $allowedBranchIds))
            ->when($branchId !== null, fn ($inner) => $inner->where('branch_id', $branchId))
            ->with(['product', 'branch'])
            ->orderBy('branch_id')
            ->orderBy('product_id')
            ->get()
            ->map(function (StockBalance $balance) {
                $quantity = (float) $balance->quantity;
                $cost = (float) ($balance->product?->cost_price ?? 0);
                $retail = (float) ($balance->product?->selling_price ?? 0);

                return [
                    'branch_name' => (string) ($balance->branch?->name ?? ''),
                    'product_name' => (string) ($balance->product?->name ?? 'Deleted product'),
                    'sku' => (string) ($balance->product?->sku ?? ''),
                    'quantity' => $quantity,
                    'unit' => (string) ($balance->product?->unit ?? ''),
                    'cost_price' => $cost,
                    'selling_price' => $retail,
                    'cost_value' => $quantity * $cost,
                    'retail_value' => $quantity * $retail,
                    'low_stock_threshold' => (float) ($balance->product?->low_stock_threshold ?? 0),
                ];
            });

        $totals = [
            'quantity' => (float) $rows->sum('quantity'),
            'cost' => (float) $rows->sum('cost_value'),
            'retail' => (float) $rows->sum('retail_value'),
        ];

        return ['rows' => $rows, 'totals' => $totals];
    }

    /**
     * @param  array<int, int>  $allowedBranchIds
     */
    public function purchasesSummary(int $businessId, array $allowedBranchIds, ?int $branchId, string $from, string $to): array
    {
        $query = PurchaseOrder::query()
            ->where('business_id', $businessId)
            ->whereBetween('created_at', $this->utcRange($businessId, $from, $to))
            ->when($allowedBranchIds === [], fn ($inner) => $inner->whereRaw('1 = 0'))
            ->when($allowedBranchIds !== [], fn ($inner) => $inner->whereIn('branch_id', $allowedBranchIds))
            ->when($branchId !== null, fn ($inner) => $inner->where('branch_id', $branchId));

        $row = (clone $query)
            ->selectRaw('COUNT(*) as order_count, COALESCE(SUM(total), 0) as total, COALESCE(SUM(paid_amount), 0) as paid')
            ->first();

        $total = (float) ($row->total ?? 0);
        $paid = (float) ($row->paid ?? 0);

        $status = (clone $query)
            ->selectRaw('status, COUNT(*) as order_count, COALESCE(SUM(total), 0) as total')
            ->groupBy('status')
            ->get()
            ->mapWithKeys(fn ($item) => [
                (string) $item->status => [
                    'count' => (int) $item->order_count,
                    'total' => (float) $item->total,
                ],
            ]);

        return [
            'count' => (int) ($row->order_count ?? 0),
            'total' => $total,
            'paid' => $paid,
            'due' => $total - $paid,
            'status' => $status,
        ];
    }

    /**
     * @param  array<int, int>  $allowedBranchIds
     */
    public function purchaseRows(int $businessId, array $allowedBranchIds, ?int $branchId, string $from, string $to): Collection
    {
        return PurchaseOrder::query()
            ->where('business_id', $businessId)
            ->whereBetween('created_at', $this->utcRange($businessId, $from, $to))
            ->when($allowedBranchIds === [], fn ($inner) => $inner->whereRaw('1 = 0'))
            ->when($allowedBranchIds !== [], fn ($inner) => $inner->whereIn('branch_id', $allowedBranchIds))
            ->when($branchId !== null, fn ($inner) => $inner->where('branch_id', $branchId))
            ->with(['supplier', 'branch'])
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * @param  array<int, int>  $allowedBranchIds
     */
    public function financeSummary(int $businessId, array $allowedBranchIds, ?int $branchId, string $from, string $to): array
    {
        $sales = $this->salesMetrics($businessId, $allowedBranchIds, $branchId, $from, $to);
        $netSales = $sales['total'] - $sales['refunded'];

        $cogs = (float) DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', function ($join) use ($businessId) {
                $join->on('products.id', '=', 'sale_items.product_id')
                    ->where('products.business_id', '=', $businessId);
            })
            ->where('sales.business_id', $businessId)
            ->whereBetween('sales.sold_at', $this->utcRange($businessId, $from, $to))
            ->when($allowedBranchIds === [], fn ($inner) => $inner->whereRaw('1 = 0'))
            ->when($allowedBranchIds !== [], fn ($inner) => $inner->whereIn('sales.branch_id', $allowedBranchIds))
            ->when($branchId !== null, fn ($inner) => $inner->where('sales.branch_id', $branchId))
            ->selectRaw('COALESCE(SUM(sale_items.quantity * products.cost_price), 0) as total')
            ->value('total');

        $expenses = (float) Expense::query()
            ->where('business_id', $businessId)
            ->whereBetween('expense_date', [$this->utcRange($businessId, $from, $to)[0]->toDateString(), $this->utcRange($businessId, $from, $to)[1]->toDateString()])
            ->when($allowedBranchIds === [], fn ($inner) => $inner->whereRaw('1 = 0'))
            ->when($allowedBranchIds !== [], fn ($inner) => $inner->whereIn('branch_id', $allowedBranchIds))
            ->when($branchId !== null, fn ($inner) => $inner->where('branch_id', $branchId))
            ->sum('amount');

        $customerPayments = (float) CustomerPayment::query()
            ->where('business_id', $businessId)
            ->whereBetween('paid_at', $this->utcRange($businessId, $from, $to))
            ->when($allowedBranchIds === [], fn ($inner) => $inner->whereRaw('1 = 0'))
            ->when($allowedBranchIds !== [], fn ($inner) => $inner->whereIn('branch_id', $allowedBranchIds))
            ->when($branchId !== null, fn ($inner) => $inner->where('branch_id', $branchId))
            ->sum('amount');

        $supplierPayments = (float) SupplierPayment::query()
            ->where('business_id', $businessId)
            ->whereBetween('paid_at', $this->utcRange($businessId, $from, $to))
            ->when($allowedBranchIds === [], fn ($inner) => $inner->whereRaw('1 = 0'))
            ->when($allowedBranchIds !== [], fn ($inner) => $inner->whereIn('branch_id', $allowedBranchIds))
            ->when($branchId !== null, fn ($inner) => $inner->where('branch_id', $branchId))
            ->sum('amount');

        return [
            'gross_sales' => $sales['total'],
            'refunds' => $sales['refunded'],
            'net_sales' => $netSales,
            'cogs' => $cogs,
            'gross_profit' => $netSales - $cogs,
            'expenses' => $expenses,
            'net_profit' => $netSales - $cogs - $expenses,
            'customer_payments' => $customerPayments,
            'supplier_payments' => $supplierPayments,
            'average_sale' => $sales['average'],
            'sale_count' => $sales['count'],
        ];
    }

    public function outstandingCustomers(int $businessId): Collection
    {
        return \App\Models\Customer::query()
            ->where('business_id', $businessId)
            ->where('outstanding_balance', '>', 0)
            ->orderByDesc('outstanding_balance')
            ->limit(20)
            ->get();
    }

    /**
     * @param  array<int, int>  $allowedBranchIds
     */
    private function salesQuery(int $businessId, array $allowedBranchIds, ?int $branchId, string $from, string $to)
    {
        return Sale::query()
            ->where('sales.business_id', $businessId)
            ->whereBetween('sales.sold_at', $this->utcRange($businessId, $from, $to))
            ->when($allowedBranchIds === [], fn ($inner) => $inner->whereRaw('1 = 0'))
            ->when($allowedBranchIds !== [], fn ($inner) => $inner->whereIn('sales.branch_id', $allowedBranchIds))
            ->when($branchId !== null, fn ($inner) => $inner->where('sales.branch_id', $branchId));
    }

    private function timezone(int $businessId): string
    {
        return (string) (\App\Models\Business::query()
            ->withoutGlobalScope('business')
            ->where('id', $businessId)
            ->value('timezone') ?: 'UTC');
    }

    private function utcRange(int $businessId, string $from, string $to): array
    {
        $tz = $this->timezone($businessId);

        return [
            \Carbon\Carbon::parse($from, $tz)->startOfDay()->utc(),
            \Carbon\Carbon::parse($to, $tz)->endOfDay()->utc(),
        ];
    }

    public function legacyRefundCount(int $businessId): int
    {
        $batchProductIds = ProductBatch::query()
            ->where("business_id", $businessId)
            ->pluck("product_id")
            ->all();

        return Refund::query()
            ->where("business_id", $businessId)
            ->whereHas("sale.items", function ($query) use ($batchProductIds) {
                $query->whereDoesntHave("batchAllocations")
                    ->whereIn("product_id", $batchProductIds);
            })
            ->count();
    }

    public function unreviewedLegacyRefundCount(int $businessId): int
    {
        return $this->legacyRefundCount($businessId);
    }

    public function countLegacyRefunds(int $businessId): int
    {
        return $this->legacyRefundCount($businessId);
    }

    public function legacyRefundsCount(int $businessId): int
    {
        return $this->legacyRefundCount($businessId);
    }

    public function legacyRefunds(int $businessId): int
    {
        return $this->legacyRefundCount($businessId);
    }

    public function legacyRefundIds(int $businessId): \Illuminate\Support\Collection
    {
        $batchProductIds = \App\Models\ProductBatch::query()
            ->where('business_id', $businessId)
            ->pluck('product_id')
            ->all();

        return \App\Models\Refund::query()
            ->where('business_id', $businessId)
            ->whereHas('sale.items', function ($query) use ($batchProductIds) {
                $query->whereDoesntHave('batchAllocations')
                    ->whereIn('product_id', $batchProductIds);
            })
            ->orderByDesc('id')
            ->get(['id', 'refunded_at', 'sale_id']);
    }

    public function legacyRefundsList(int $businessId): \Illuminate\Support\Collection
    {
        return $this->legacyRefundIds($businessId);
    }

}
