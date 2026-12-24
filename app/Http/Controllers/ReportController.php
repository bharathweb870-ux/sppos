<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Branch;
use App\Services\LowStockService;
use App\Services\ReportService;
use App\Tenancy\TenantContext;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\View\View;

class ReportController extends Controller
{
    use UsesTenantAccess;

    public function __construct(
        private readonly ReportService $reports,
    ) {}

    public function index(Request $request, TenantContext $context, LowStockService $lowStock): View
    {
        $this->authorizeAction($context, 'reports.view');

        $business = $context->business();
        $branches = $this->accessibleBranches($context);
        $filters = $this->filters($request, $context, $branches);
        $branchIds = $branches->pluck('id')->all();

        $sales = $this->reports->salesMetrics((int) $business->id, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']);
        $inventory = $this->reports->inventoryRows((int) $business->id, $branchIds, $filters['branch_id']);
        $purchases = $this->reports->purchasesSummary((int) $business->id, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']);
        $finance = $this->reports->financeSummary((int) $business->id, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']);
        $daily = $this->reports->dailySales((int) $business->id, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']);
        $topProducts = $this->reports->topProducts((int) $business->id, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']);
        $payments = $this->reports->paymentBreakdown((int) $business->id, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']);
        $outstanding = $this->reports->outstandingCustomers((int) $business->id);
        $lowStockAlerts = $lowStock->alerts(
            (int) $business->id,
            $filters['branch_id'] !== null ? [$filters['branch_id']] : $branchIds
        );

        return view('tenant.reports.index', [
            'business' => $business,
            'branches' => $branches,
            'filters' => $filters,
            'sales' => $sales,
            'inventoryTotals' => $inventory['totals'],
            'purchases' => $purchases,
            'finance' => $finance,
            'daily' => $daily,
            'topProducts' => $topProducts,
            'payments' => $payments,
            'outstanding' => $outstanding,
            'lowStockCount' => $lowStockAlerts->count(),
            'canExport' => $context->hasPermission('reports.export'),
            'currency' => $business->currency,
        ]);
    }

    public function sales(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'reports.view');

        $business = $context->business();
        $branches = $this->accessibleBranches($context);
        $filters = $this->filters($request, $context, $branches);
        $branchIds = $branches->pluck('id')->all();

        return view('tenant.reports.sales', [
            'business' => $business,
            'branches' => $branches,
            'filters' => $filters,
            'sales' => $this->reports->salesRows((int) $business->id, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']),
            'metrics' => $this->reports->salesMetrics((int) $business->id, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']),
            'daily' => $this->reports->dailySales((int) $business->id, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']),
            'topProducts' => $this->reports->topProducts((int) $business->id, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']),
            'payments' => $this->reports->paymentBreakdown((int) $business->id, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']),
            'byBranch' => $this->reports->salesByBranch((int) $business->id, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']),
            'taxes' => $this->reports->taxSummary((int) $business->id, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']),
            'canExport' => $context->hasPermission('reports.export'),
            'currency' => $business->currency,
        ]);
    }

    public function inventory(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'reports.view');

        $business = $context->business();
        $branches = $this->accessibleBranches($context);
        $filters = $this->filters($request, $context, $branches);
        $branchIds = $branches->pluck('id')->all();
        $inventory = $this->reports->inventoryRows((int) $business->id, $branchIds, $filters['branch_id']);

        return view('tenant.reports.inventory', [
            'business' => $business,
            'branches' => $branches,
            'filters' => $filters,
            'rows' => $inventory['rows'],
            'totals' => $inventory['totals'],
            'canExport' => $context->hasPermission('reports.export'),
            'currency' => $business->currency,
        ]);
    }

    public function purchases(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'reports.view');

        $business = $context->business();
        $branches = $this->accessibleBranches($context);
        $filters = $this->filters($request, $context, $branches);
        $branchIds = $branches->pluck('id')->all();

        return view('tenant.reports.purchases', [
            'business' => $business,
            'branches' => $branches,
            'filters' => $filters,
            'summary' => $this->reports->purchasesSummary((int) $business->id, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']),
            'rows' => $this->reports->purchaseRows((int) $business->id, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']),
            'canExport' => $context->hasPermission('reports.export'),
            'currency' => $business->currency,
        ]);
    }

    public function finance(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'reports.view');

        $business = $context->business();
        $branches = $this->accessibleBranches($context);
        $filters = $this->filters($request, $context, $branches);
        $branchIds = $branches->pluck('id')->all();

        return view('tenant.reports.finance', [
            'business' => $business,
            'branches' => $branches,
            'filters' => $filters,
            'summary' => $this->reports->financeSummary((int) $business->id, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']),
            'taxes' => $this->reports->taxSummary((int) $business->id, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']),
            'canExport' => $context->hasPermission('reports.export'),
            'currency' => $business->currency,
        ]);
    }

    public function export(Request $request, TenantContext $context): StreamedResponse
    {
        $this->authorizeAction($context, 'reports.export');

        $business = $context->business();
        $branches = $this->accessibleBranches($context);
        $filters = $this->filters($request, $context, $branches);
        $branchIds = $branches->pluck('id')->all();
        $report = (string) $request->query('report', 'sales');
        $businessId = (int) $business->id;

        $filename = $report.'-report-'.$filters['from'].'-to-'.$filters['to'].'.csv';

        $rows = match ($report) {
            'inventory' => $this->inventoryExportRows($businessId, $branchIds, $filters['branch_id']),
            'purchases' => $this->purchaseExportRows($businessId, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']),
            'finance' => $this->financeExportRows($businessId, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']),
            'tax' => $this->taxExportRows($businessId, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']),
            'top_products' => $this->topProductExportRows($businessId, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']),
            default => $this->salesExportRows($businessId, $branchIds, $filters['branch_id'], $filters['from'], $filters['to']),
        };

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * @return array<int, array<int, string|int|float>>
     */
    private function salesExportRows(int $businessId, array $branchIds, ?int $branchId, string $from, string $to): array
    {
        $rows = [['Invoice', 'Date', 'Branch', 'Customer', 'Cashier', 'Status', 'Subtotal', 'Discount', 'Tax', 'Total', 'Paid', 'Due', 'Refunded']];

        foreach ($this->reports->salesRows($businessId, $branchIds, $branchId, $from, $to) as $sale) {
            $rows[] = [
                (string) $sale->invoice_number,
                $sale->sold_at?->format('Y-m-d H:i'),
                (string) ($sale->branch?->name ?? ''),
                (string) ($sale->customer?->name ?? 'Walk-in'),
                (string) ($sale->user?->name ?? ''),
                (string) $sale->status,
                (float) $sale->subtotal,
                (float) $sale->discount_total,
                (float) $sale->tax_total,
                (float) $sale->total,
                (float) $sale->paid_total,
                (float) $sale->due_total,
                (float) $sale->refunded_total,
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<int, string|int|float>>
     */
    private function inventoryExportRows(int $businessId, array $branchIds, ?int $branchId): array
    {
        $rows = [['Branch', 'Product', 'SKU', 'Quantity', 'Unit', 'Cost price', 'Selling price', 'Stock value at cost', 'Stock value at retail']];

        foreach ($this->reports->inventoryRows($businessId, $branchIds, $branchId)['rows'] as $item) {
            $rows[] = [
                $item['branch_name'], $item['product_name'], $item['sku'], $item['quantity'], $item['unit'],
                $item['cost_price'], $item['selling_price'], $item['cost_value'], $item['retail_value'],
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<int, string|int|float>>
     */
    private function purchaseExportRows(int $businessId, array $branchIds, ?int $branchId, string $from, string $to): array
    {
        $rows = [['PO number', 'Date', 'Branch', 'Supplier', 'Status', 'Total', 'Paid', 'Balance', 'Received at']];

        foreach ($this->reports->purchaseRows($businessId, $branchIds, $branchId, $from, $to) as $order) {
            $rows[] = [
                (string) $order->po_number,
                $order->created_at?->format('Y-m-d H:i'),
                (string) ($order->branch?->name ?? ''),
                (string) ($order->supplier?->name ?? ''),
                (string) $order->status,
                (float) $order->total,
                (float) $order->paid_amount,
                (float) $order->total - (float) $order->paid_amount,
                $order->received_at?->format('Y-m-d H:i'),
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, array<int, string|int|float>>
     */
    private function financeExportRows(int $businessId, array $branchIds, ?int $branchId, string $from, string $to): array
    {
        $summary = $this->reports->financeSummary($businessId, $branchIds, $branchId, $from, $to);

        return [
            ['Metric', 'Value'],
            ['Gross sales', $summary['gross_sales']],
            ['Refunds', $summary['refunds']],
            ['Net sales', $summary['net_sales']],
            ['Cost of goods sold', $summary['cogs']],
            ['Gross profit', $summary['gross_profit']],
            ['Expenses', $summary['expenses']],
            ['Net profit', $summary['net_profit']],
            ['Customer payments received', $summary['customer_payments']],
            ['Supplier payments made', $summary['supplier_payments']],
            ['Sales count', $summary['sale_count']],
            ['Average sale', $summary['average_sale']],
        ];
    }

    /**
     * @return array<int, array<int, string|int|float>>
     */
    private function taxExportRows(int $businessId, array $branchIds, ?int $branchId, string $from, string $to): array
    {
        $rows = [['Tax rate', 'Taxable amount', 'Tax collected']];

        foreach ($this->reports->taxSummary($businessId, $branchIds, $branchId, $from, $to) as $tax) {
            $rows[] = [$tax['rate'].'%', $tax['taxable'], $tax['tax']];
        }

        return $rows;
    }

    /**
     * @return array<int, array<int, string|int|float>>
     */
    private function topProductExportRows(int $businessId, array $branchIds, ?int $branchId, string $from, string $to): array
    {
        $rows = [['Product', 'SKU', 'Quantity sold', 'Revenue']];

        foreach ($this->reports->topProducts($businessId, $branchIds, $branchId, $from, $to, 50) as $item) {
            $rows[] = [$item['product_name'], $item['sku'], $item['quantity'], $item['revenue']];
        }

        return $rows;
    }

    public function legacyRefunds(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, "reports.view");

        $business = $context->business();

        return view("tenant.reports.legacy-refunds", [
            "business" => $business,
            "refunds" => $this->reports->legacyRefundIds((int) $business->id),
        ]);
    }

    private function accessibleBranches(TenantContext $context): Collection
    {
        return Branch::query()
            ->where('business_id', $context->businessId())
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('id', $context->branchIds() ?? []))
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }

    /**
     * @return array{from: string, to: string, branch_id: int|null}
     */
    private function filters(Request $request, TenantContext $context, Collection $branches): array
    {
        $from = $this->validDate((string) $request->query('from', now()->startOfMonth()->toDateString()), now()->startOfMonth()->toDateString());
        $to = $this->validDate((string) $request->query('to', now()->toDateString()), now()->toDateString());

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $branchQuery = $request->query('branch_id');
        $branchId = null;

        if (is_string($branchQuery) && $branchQuery !== '') {
            $candidate = (int) $branchQuery;
            if ($branches->contains('id', $candidate)) {
                $branchId = $candidate;
            }
        }

        return ['from' => $from, 'to' => $to, 'branch_id' => $branchId];
    }

    private function validDate(string $value, string $fallback): string
    {
        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
