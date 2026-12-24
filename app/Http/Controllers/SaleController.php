<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Branch;
use App\Models\BusinessSetting;
use App\Models\Customer;
use App\Models\ReturnItem;
use App\Models\Sale;
use App\Models\User;
use App\Services\PosTemplateResolver;
use App\Services\RefundService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SaleController extends Controller
{
    use UsesTenantAccess;

    /**
     * Admin Sales Management: sales list with management filters.
     */
    public function index(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'sales.view');

        $business = $context->business();
        [$sales, $filters, $branches, $cashiers] = $this->listSales($request, $context, $business->id);

        return view('tenant.sales.index', [
            'business' => $business,
            'sales' => $sales,
            'branches' => $branches,
            'cashiers' => $cashiers,
            'methods' => Sale::PAYMENT_METHODS,
            'filters' => $filters,
        ]);
    }

    /**
     * Cashier POS Sales History: operational sales list in the POS layout.
     */
    public function posIndex(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'sales.view');

        $request->session()->put('pos_mode', true);

        $business = $context->business();
        [$sales, $filters, $branches, $cashiers] = $this->listSales($request, $context, $business->id);

        return view('tenant.pos.sales', [
            'business' => $business,
            'sales' => $sales,
            'branches' => $branches,
            'cashiers' => $cashiers,
            'methods' => Sale::PAYMENT_METHODS,
            'filters' => $filters,
        ]);
    }

    /**
     * @return array{0: \Illuminate\Contracts\Pagination\LengthAwarePaginator, 1: array<string, mixed>, 2: \Illuminate\Support\Collection, 3: \Illuminate\Support\Collection}
     */
    private function listSales(Request $request, TenantContext $context, int $businessId): array
    {
        $search = trim((string) $request->query('q', ''));
        $branchId = $request->query('branch_id');
        $cashierId = $request->query('cashier_id');
        $method = $request->query('method');
        $status = $request->query('status');
        $payment = $request->query('payment');
        $from = $request->query('from');
        $to = $request->query('to');

        $branches = Branch::query()
            ->where('business_id', $businessId)
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('id', $context->branchIds() ?? []))
            ->orderBy('name')
            ->get();

        $saleUserIds = Sale::query()
            ->where('business_id', $businessId)
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('branch_id', $context->branchIds() ?? []))
            ->distinct()
            ->pluck('user_id')
            ->filter()
            ->all();

        $cashiers = User::query()->whereIn('id', $saleUserIds)->orderBy('name')->get();

        $sales = Sale::query()
            ->where('business_id', $businessId)
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('branch_id', $context->branchIds() ?? []))
            ->when(is_string($branchId) && $branchId !== '', fn ($query) => $query->where('branch_id', (int) $branchId))
            ->when(is_string($cashierId) && $cashierId !== '', fn ($query) => $query->where('user_id', (int) $cashierId))
            ->when(is_string($method) && isset(Sale::PAYMENT_METHODS[$method]), fn ($query) => $query->whereHas('payments', fn ($payments) => $payments->where('method', $method)))
            ->when(is_string($status) && in_array($status, [Sale::STATUS_COMPLETED, Sale::STATUS_PARTIALLY_REFUNDED, Sale::STATUS_REFUNDED], true), fn ($query) => $query->where('status', $status))
            ->when($payment === 'paid', fn ($query) => $query->where('due_total', '<=', 0))
            ->when($payment === 'due', fn ($query) => $query->where('due_total', '>', 0))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('invoice_number', 'like', $like)
                        ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', $like));
                });
            })
            ->when(is_string($from) && $from !== '', fn ($query) => $query->whereDate('sold_at', '>=', $from))
            ->when(is_string($to) && $to !== '', fn ($query) => $query->whereDate('sold_at', '<=', $to))
            ->with(['customer', 'user', 'branch', 'payments'])
            ->orderByDesc('sold_at')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return [
            $sales,
            [
                'q' => $search,
                'branch_id' => $branchId,
                'cashier_id' => $cashierId,
                'method' => $method,
                'status' => $status,
                'payment' => $payment,
                'from' => $from,
                'to' => $to,
            ],
            $branches,
            $cashiers,
        ];
    }

    public function show(TenantContext $context, Sale $sale): View
    {
        $this->authorizeAction($context, 'sales.view');
        $this->authorizeSale($context, $sale);

        $sale->load(['items', 'payments', 'customer', 'user', 'branch', 'returns.items', 'refunds']);

        $returnedQty = ReturnItem::query()
            ->where('business_id', $context->businessId())
            ->whereIn('sale_item_id', $sale->items->pluck('id'))
            ->selectRaw('sale_item_id, SUM(quantity) as total_qty')
            ->groupBy('sale_item_id')
            ->pluck('total_qty', 'sale_item_id');

        return view('tenant.sales.show', [
            'business' => $context->business(),
            'sale' => $sale,
            'returnedQty' => $returnedQty,
            'methods' => Sale::PAYMENT_METHODS,
            'layout' => ($context->isPosInterface() || session('pos_mode', false)) ? 'layouts.pos' : 'layouts.app',
        ]);
    }

    public function receipt(TenantContext $context, Sale $sale): View
    {
        $this->authorizeAction($context, 'sales.view');
        $this->authorizeSale($context, $sale);

        $sale->load(['items', 'payments', 'customer', 'user', 'branch']);

        $posTemplate = app(PosTemplateResolver::class)->forBusiness($context->business());

        return view('tenant.sales.receipt', [
            'business' => $context->business(),
            'sale' => $sale,
            'settings' => BusinessSetting::query()->where('business_id', $context->businessId())->first(),
            'posTemplate' => $posTemplate,
        ]);
    }

    public function refund(Request $request, TenantContext $context, Sale $sale, RefundService $refunds): RedirectResponse
    {
        $this->authorizeAction($context, 'sales.refund');
        $this->authorizeSale($context, $sale);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'method' => ['required', 'string', Rule::in(array_keys(Sale::PAYMENT_METHODS))],
            'restock' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $quantities = [];

        foreach ($data['items'] as $saleItemId => $quantity) {
            $quantities[(int) $saleItemId] = $quantity;
        }

        $return = $refunds->refund(
            $sale,
            $request->user(),
            $quantities,
            $data['method'],
            $request->boolean('restock'),
            $data['reason'] ?? null
        );

        return redirect()->route('sales.show', $sale)
            ->with('status', 'Return '.$return->return_number.' recorded.');
    }

    private function authorizeSale(TenantContext $context, Sale $sale): void
    {
        $this->authorizeRecord($context, $sale->business_id);
        $this->authorizeBranch($context, (int) $sale->branch_id);
    }
}
