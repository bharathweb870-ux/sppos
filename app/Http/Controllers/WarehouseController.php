<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Branch;
use App\Models\Warehouse;
use App\Models\WarehouseLocation;
use App\Models\WarehouseStock;
use App\Models\WarehouseTransfer;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WarehouseController extends Controller
{
    use UsesTenantAccess;

    public function index(TenantContext $context): View
    {
        $this->authorizeAction($context, 'warehouses.view');
        $businessId = (int) $context->businessId();

        $warehouses = Warehouse::query()
            ->where('business_id', $businessId)
            ->when($context->hasBranchRestriction(), fn ($q) => $q->whereIn('branch_id', $context->branchIds() ?? []))
            ->with(['branch', 'locations'])
            ->withCount('stocks')
            ->orderBy('name')
            ->get();

        $stockTotals = WarehouseStock::query()
            ->where('business_id', $businessId)
            ->whereIn('warehouse_id', $warehouses->pluck('id'))
            ->selectRaw('warehouse_id, SUM(quantity) as total_quantity')
            ->groupBy('warehouse_id')
            ->pluck('total_quantity', 'warehouse_id');

        return view('tenant.warehouses.index', [
            'business' => $context->business(),
            'warehouses' => $warehouses,
            'stockTotals' => $stockTotals,
        ]);
    }

    public function create(TenantContext $context): View
    {
        $this->authorizeAction($context, 'warehouses.create');

        return $this->formView($context, null);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'warehouses.create');
        $businessId = (int) $context->businessId();
        $branch = $this->validatedBranch($context, $request);
        $data = $this->validated($request, $businessId);

        $warehouse = DB::transaction(function () use ($data, $branch, $businessId, $request) {
            $warehouse = new Warehouse([
                'branch_id' => $branch->id,
                'name' => $data['name'],
                'code' => strtoupper($data['code']),
                'address' => $data['address'] ?? null,
                'is_active' => $request->boolean('is_active', true),
            ]);
            $warehouse->business_id = $businessId;
            $warehouse->save();

            $this->saveLocations($warehouse, $request->input('locations', []));

            return $warehouse;
        });

        return redirect()->route('warehouses.index')->with('status', 'Warehouse "'.$warehouse->name.'" added.');
    }

    public function edit(TenantContext $context, Warehouse $warehouse): View
    {
        $this->authorizeAction($context, 'warehouses.edit');
        $this->authorizeRecord($context, $warehouse->business_id);

        return $this->formView($context, $warehouse);
    }

    public function update(Request $request, TenantContext $context, Warehouse $warehouse): RedirectResponse
    {
        $this->authorizeAction($context, 'warehouses.edit');
        $this->authorizeRecord($context, $warehouse->business_id);
        $businessId = (int) $context->businessId();
        $branch = $this->validatedBranch($context, $request);
        $data = $this->validated($request, $businessId, $warehouse->id);

        DB::transaction(function () use ($warehouse, $data, $branch, $request) {
            $warehouse->branch_id = $branch->id;
            $warehouse->name = $data['name'];
            $warehouse->code = strtoupper($data['code']);
            $warehouse->address = $data['address'] ?? null;
            $warehouse->is_active = $request->boolean('is_active');
            $warehouse->save();

            $this->saveLocations($warehouse, $request->input('locations', []));
        });

        return redirect()->route('warehouses.index')->with('status', 'Warehouse "'.$warehouse->name.'" updated.');
    }

    public function destroy(TenantContext $context, Warehouse $warehouse): RedirectResponse
    {
        $this->authorizeAction($context, 'warehouses.delete');
        $this->authorizeRecord($context, $warehouse->business_id);

        $hasStock = WarehouseStock::query()->where('business_id', $context->businessId())
            ->where('warehouse_id', $warehouse->id)
            ->where(function ($q) {
                $q->where('quantity', '!=', 0)->orWhere('reserved_quantity', '!=', 0);
            })->exists();

        $hasTransfers = WarehouseTransfer::query()->withoutGlobalScope('business')
            ->where('business_id', $context->businessId())
            ->where(function ($q) use ($warehouse) {
                $q->where('from_warehouse_id', $warehouse->id)->orWhere('to_warehouse_id', $warehouse->id);
            })->exists();

        if ($hasStock || $hasTransfers) {
            throw ValidationException::withMessages([
                'warehouse' => 'This warehouse has stock or transfer history. Set it inactive instead.',
            ]);
        }

        $name = $warehouse->name;
        WarehouseLocation::query()->withoutGlobalScope('business')->where('warehouse_id', $warehouse->id)->delete();
        $warehouse->delete();

        return redirect()->route('warehouses.index')->with('status', 'Warehouse "'.$name.'" deleted.');
    }

    private function formView(TenantContext $context, ?Warehouse $warehouse): View
    {
        return view('tenant.warehouses.form', [
            'business' => $context->business(),
            'warehouse' => $warehouse,
            'branches' => Branch::query()
                ->where('business_id', $context->businessId())
                ->where('is_active', true)
                ->when($context->hasBranchRestriction(), fn ($q) => $q->whereIn('id', $context->branchIds() ?? []))
                ->orderBy('name')
                ->get(),
            'locations' => $warehouse?->locations()->withoutGlobalScope('business')->orderBy('code')->get() ?? collect(),
        ]);
    }

    private function validatedBranch(TenantContext $context, Request $request): Branch
    {
        $data = $request->validate([
            'branch_id' => ['required', 'integer'],
        ]);

        $branch = $this->findBranch($context, (int) $data['branch_id']);
        $this->authorizeBranch($context, $branch->id);

        if (! $branch->is_active) {
            throw ValidationException::withMessages(['branch_id' => 'Select an active branch.']);
        }

        return $branch;
    }

    private function validated(Request $request, int $businessId, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => [
                'required', 'string', 'max:40', 'alpha_dash',
                Rule::unique('warehouses', 'code')->where(fn ($q) => $q->where('business_id', $businessId))->ignore($ignoreId),
            ],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
            'locations' => ['nullable', 'array'],
            'locations.*.code' => ['nullable', 'string', 'max:40', 'alpha_dash'],
            'locations.*.name' => ['nullable', 'string', 'max:120'],
        ]);
    }

    private function saveLocations(Warehouse $warehouse, array $rows): void
    {
        $seen = [];
        foreach ($rows as $row) {
            $code = strtoupper(trim((string) ($row['code'] ?? '')));
            $name = trim((string) ($row['name'] ?? ''));
            if ($code === '' || $name === '') {
                continue;
            }
            if (isset($seen[$code])) {
                throw ValidationException::withMessages(['locations' => 'Location codes must be unique inside a warehouse.']);
            }
            $seen[$code] = true;

            WarehouseLocation::query()->updateOrCreate(
                ['warehouse_id' => $warehouse->id, 'code' => $code],
                [
                    'business_id' => $warehouse->business_id,
                    'name' => $name,
                    'is_active' => true,
                ]
            );
        }
    }
}
