<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\CustomerPayment;
use App\Models\Expense;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\SupplierPayment;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FinanceController extends Controller
{
    use UsesTenantAccess;

    public function ledger(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'finance.view');

        $business = $context->business();

        $expenses = Expense::query()
            ->where('business_id', $business->id)
            ->orderByDesc('expense_date')
            ->limit(20)
            ->get();

        $customerPayments = CustomerPayment::query()
            ->where('business_id', $business->id)
            ->with('customer')
            ->orderByDesc('paid_at')
            ->limit(20)
            ->get();

        $supplierPayments = SupplierPayment::query()
            ->where('business_id', $business->id)
            ->with('supplier')
            ->orderByDesc('paid_at')
            ->limit(20)
            ->get();

        $recentSales = Sale::query()
            ->where('business_id', $business->id)
            ->orderByDesc('sold_at')
            ->limit(20)
            ->get();

        return view('tenant.finance.ledger', [
            'business' => $business,
            'expenses' => $expenses,
            'customerPayments' => $customerPayments,
            'supplierPayments' => $supplierPayments,
            'recentSales' => $recentSales,
        ]);
    }

    public function reports(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'reports.view');

        $business = $context->business();
        $from = $request->query('from', now()->startOfMonth()->toDateString());
        $to = $request->query('to', now()->toDateString());

        $salesTotal = (float) Sale::query()
            ->where('business_id', $business->id)
            ->whereBetween('sold_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->sum('total');

        $expensesTotal = (float) Expense::query()
            ->where('business_id', $business->id)
            ->whereBetween('expense_date', [$from, $to])
            ->sum('amount');

        $customerPaymentsTotal = (float) CustomerPayment::query()
            ->where('business_id', $business->id)
            ->whereBetween('paid_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->sum('amount');

        $supplierPaymentsTotal = (float) SupplierPayment::query()
            ->where('business_id', $business->id)
            ->whereBetween('paid_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->sum('amount');

        $outstandingCustomers = (float) \App\Models\Customer::query()
            ->where('business_id', $business->id)
            ->sum('outstanding_balance');

        return view('tenant.finance.reports', [
            'business' => $business,
            'from' => $from,
            'to' => $to,
            'salesTotal' => $salesTotal,
            'expensesTotal' => $expensesTotal,
            'customerPaymentsTotal' => $customerPaymentsTotal,
            'supplierPaymentsTotal' => $supplierPaymentsTotal,
            'profit' => $salesTotal - $expensesTotal,
            'outstandingCustomers' => $outstandingCustomers,
        ]);
    }
}
