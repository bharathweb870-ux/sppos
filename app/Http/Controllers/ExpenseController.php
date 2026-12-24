<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Branch;
use App\Models\Expense;
use App\Services\FinanceService;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    use UsesTenantAccess;

    public function index(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'finance.view');

        $business = $context->business();
        $search = trim((string) $request->query('q', ''));
        $category = (string) $request->query('category', 'all');

        $expenses = Expense::query()
            ->where('business_id', $business->id)
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('branch_id', $context->branchIds() ?? []))
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where(function ($inner) use ($like) {
                    $inner->where('description', 'like', $like)
                        ->orWhere('reference', 'like', $like);
                });
            })
            ->when($category !== 'all' && $category !== '', fn ($query) => $query->where('category', $category))
            ->with(['branch', 'user'])
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('tenant.expenses.index', [
            'business' => $business,
            'expenses' => $expenses,
            'branches' => $this->accessibleBranches($context),
            'categories' => ['Rent', 'Utilities', 'Salaries', 'Transport', 'Marketing', 'Supplies', 'Other'],
            'filters' => ['q' => $search, 'category' => $category],
        ]);
    }

    public function create(TenantContext $context): View
    {
        $this->authorizeAction($context, 'finance.create');

        return view('tenant.expenses.form', [
            'business' => $context->business(),
            'expense' => null,
            'branches' => $this->accessibleBranches($context),
            'categories' => ['Rent', 'Utilities', 'Salaries', 'Transport', 'Marketing', 'Supplies', 'Other'],
        ]);
    }

    public function store(Request $request, TenantContext $context, FinanceService $service): RedirectResponse
    {
        $this->authorizeAction($context, 'finance.create');

        $business = $context->business();
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'category' => ['nullable', 'string', 'max:60'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'expense_date' => ['required', 'date'],
            'payment_method' => ['required', 'string', 'in:cash,card,bank,mobile'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        $branch = $this->findBranch($context, (int) $data['branch_id']);
        $this->authorizeBranch($context, $branch->id);

        $service->createExpense(
            $business->id,
            $branch->id,
            $request->user(),
            (string) ($data['category'] ?? ''),
            $data['description'],
            (float) $data['amount'],
            $data['expense_date'],
            $data['payment_method'],
            $data['reference'] ?? null
        );

        return redirect()->route('expenses.index')->with('status', 'Expense recorded.');
    }

    public function edit(TenantContext $context, Expense $expense): View
    {
        $this->authorizeAction($context, 'finance.edit');
        $this->authorizeRecord($context, $expense->business_id);

        return view('tenant.expenses.form', [
            'business' => $context->business(),
            'expense' => $expense,
            'branches' => $this->accessibleBranches($context),
            'categories' => ['Rent', 'Utilities', 'Salaries', 'Transport', 'Marketing', 'Supplies', 'Other'],
        ]);
    }

    public function update(Request $request, TenantContext $context, Expense $expense): RedirectResponse
    {
        $this->authorizeAction($context, 'finance.edit');
        $this->authorizeRecord($context, $expense->business_id);

        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
            'category' => ['nullable', 'string', 'max:60'],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999'],
            'expense_date' => ['required', 'date'],
            'payment_method' => ['required', 'string', 'in:cash,card,bank,mobile'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        $branch = $this->findBranch($context, (int) $data['branch_id']);
        $this->authorizeBranch($context, $branch->id);

        $expense->branch_id = $branch->id;
        $expense->category = $data['category'] ?? null;
        $expense->description = $data['description'];
        $expense->amount = $data['amount'];
        $expense->expense_date = $data['expense_date'];
        $expense->payment_method = $data['payment_method'];
        $expense->reference = $data['reference'] ?? null;
        $expense->save();

        return redirect()->route('expenses.index')->with('status', 'Expense updated.');
    }

    public function destroy(TenantContext $context, Expense $expense): RedirectResponse
    {
        $this->authorizeAction($context, 'finance.create');
        $this->authorizeRecord($context, $expense->business_id);

        $expense->delete();

        return redirect()->route('expenses.index')->with('status', 'Expense deleted.');
    }

    private function accessibleBranches(TenantContext $context)
    {
        return Branch::query()
            ->where('business_id', $context->businessId())
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('id', $context->branchIds() ?? []))
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }
}
