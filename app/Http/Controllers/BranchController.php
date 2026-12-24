<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\BranchUserAccess;
use App\Models\CashRegisterSession;
use App\Models\PurchaseOrder;
use App\Models\Sale;
use App\Models\StockBalance;
use App\Models\StockTransfer;
use App\Services\PlanEntitlements;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BranchController extends Controller
{
    public function __construct(private readonly PlanEntitlements $entitlements)
    {
    }

    public function index(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'branches.view');

        $business = $context->business();

        $branches = Branch::query()
            ->where('business_id', $business->id)
            ->when($context->hasBranchRestriction(), fn ($query) => $query->whereIn('id', $context->branchIds() ?? []))
            ->withCount('employees')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return view('tenant.branches.index', [
            'business' => $business,
            'branches' => $branches,
            'entitlements' => $this->entitlements,
        ]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'branches.create');

        $business = $context->business();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => [
                'required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('branches', 'code')->where(fn ($query) => $query->where('business_id', $business->id)),
            ],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        if (! $this->entitlements->canAddBranch($business)) {
            throw ValidationException::withMessages([
                'name' => 'Your current plan does not allow more branches. Upgrade your plan to add more.',
            ]);
        }

        $branch = new Branch([
            'name' => $data['name'],
            'code' => strtoupper($data['code']),
            'address' => $data['address'] ?? null,
            'phone' => $data['phone'] ?? null,
            'is_default' => false,
            'is_active' => true,
        ]);
        $branch->business_id = $business->id;
        $branch->save();

        return redirect()->route('branches.index')->with('status', 'Branch "'.$branch->name.'" added.');
    }

    public function edit(Request $request, TenantContext $context, Branch $branch): View
    {
        $this->authorizeBranch($context, $branch, 'branches.edit');

        return view('tenant.branches.edit', [
            'business' => $context->business(),
            'branch' => $branch,
        ]);
    }

    public function update(Request $request, TenantContext $context, Branch $branch): RedirectResponse
    {
        $this->authorizeBranch($context, $branch, 'branches.edit');

        $business = $context->business();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => [
                'required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('branches', 'code')
                    ->where(fn ($query) => $query->where('business_id', $business->id))
                    ->ignore($branch->id),
            ],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $branch->name = $data['name'];
        $branch->code = strtoupper($data['code']);
        $branch->address = $data['address'] ?? null;
        $branch->phone = $data['phone'] ?? null;

        // The default branch must stay active. Other branches can be paused.
        $isActive = $request->boolean('is_active');
        $branch->is_active = $branch->is_default ? true : $isActive;

        $branch->save();

        return redirect()->route('branches.index')->with('status', 'Branch "'.$branch->name.'" updated.');
    }

    public function destroy(Request $request, TenantContext $context, Branch $branch): RedirectResponse
    {
        $this->authorizeBranch($context, $branch, 'branches.delete');

        if ($branch->is_default) {
            throw ValidationException::withMessages([
                'branch' => 'The default branch cannot be deleted.',
            ]);
        }

        if ($branch->employees()->exists()) {
            throw ValidationException::withMessages([
                'branch' => 'Move the employees of this branch to another branch before you delete it.',
            ]);
        }

        $businessId = $context->businessId();

        $hasHistory = StockBalance::query()->withoutGlobalScope('business')
            ->where('business_id', $businessId)->where('branch_id', $branch->id)->exists()
            || Sale::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)->where('branch_id', $branch->id)->exists()
            || CashRegisterSession::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)->where('branch_id', $branch->id)->exists()
            || PurchaseOrder::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)->where('branch_id', $branch->id)->exists()
            || StockTransfer::query()->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->where(fn ($query) => $query->where('from_branch_id', $branch->id)->orWhere('to_branch_id', $branch->id))
                ->exists();

        if ($hasHistory) {
            throw ValidationException::withMessages([
                'branch' => 'This branch has stock, sales, purchase, transfer or register history and cannot be deleted.',
            ]);
        }

        BranchUserAccess::query()
            ->where('business_id', $context->businessId())
            ->where('branch_id', $branch->id)
            ->delete();

        $name = $branch->name;
        $branch->delete();

        return redirect()->route('branches.index')->with('status', 'Branch "'.$name.'" deleted.');
    }

    private function authorizeAction(TenantContext $context, string $permission): void
    {
        abort_unless($context->isSet() && $context->hasPermission($permission), 403);
    }

    private function authorizeBranch(TenantContext $context, Branch $branch, string $permission): void
    {
        $this->authorizeAction($context, $permission);

        abort_unless($branch->business_id === $context->businessId(), 404);
        abort_unless($context->canAccessBranch($branch->id), 403);
    }
}
