<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Unit;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UnitController extends Controller
{
    use UsesTenantAccess;

    public function index(TenantContext $context): View
    {
        $this->authorizeAction($context, 'units.view');
        $businessId = (int) $context->businessId();

        return view('tenant.units.index', [
            'business' => $context->business(),
            'units' => Unit::query()
                ->withoutGlobalScope('business')
                ->where(function ($q) use ($businessId) {
                    $q->where('business_id', $businessId)->orWhereNull('business_id');
                })
                ->orderByRaw('CASE WHEN business_id IS NULL THEN 1 ELSE 0 END')
                ->orderBy('category')
                ->orderBy('name')
                ->get(),
            'canManage' => $context->hasPermission('units.manage'),
        ]);
    }

    public function create(TenantContext $context): View
    {
        $this->authorizeAction($context, 'units.manage');

        return view('tenant.units.form', [
            'business' => $context->business(),
            'unit' => null,
        ]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'units.manage');
        $business = $context->business();
        $data = $this->validated($request, (int) $business->id);

        $unit = new Unit([
            'name' => $data['name'],
            'abbreviation' => strtolower($data['abbreviation']),
            'category' => $data['category'],
            'is_base' => $request->boolean('is_base'),
            'conversion_factor' => $data['conversion_factor'],
            'allows_decimal' => $request->boolean('allows_decimal', true),
            'is_active' => $request->boolean('is_active', true),
        ]);
        $unit->business_id = $business->id;
        $unit->save();

        return redirect()->route('units.index')->with('status', 'Unit "'.$unit->name.'" added.');
    }

    public function edit(TenantContext $context, Unit $unit): View
    {
        $this->authorizeAction($context, 'units.manage');
        abort_unless($unit->business_id === $context->businessId(), 404);

        return view('tenant.units.form', [
            'business' => $context->business(),
            'unit' => $unit,
        ]);
    }

    public function update(Request $request, TenantContext $context, Unit $unit): RedirectResponse
    {
        $this->authorizeAction($context, 'units.manage');
        abort_unless($unit->business_id === $context->businessId(), 404);
        $data = $this->validated($request, (int) $context->businessId(), $unit->id);

        $unit->name = $data['name'];
        $unit->abbreviation = strtolower($data['abbreviation']);
        $unit->category = $data['category'];
        $unit->is_base = $request->boolean('is_base');
        $unit->conversion_factor = $data['conversion_factor'];
        $unit->allows_decimal = $request->boolean('allows_decimal');
        $unit->is_active = $request->boolean('is_active');
        $unit->save();

        return redirect()->route('units.index')->with('status', 'Unit "'.$unit->name.'" updated.');
    }

    public function destroy(TenantContext $context, Unit $unit): RedirectResponse
    {
        $this->authorizeAction($context, 'units.manage');
        abort_unless($unit->business_id === $context->businessId(), 404);

        $used = ProductUnit::query()->withoutGlobalScope('business')->where('unit_id', $unit->id)->exists()
            || Product::query()->withoutGlobalScope('business')
                ->where('business_id', $context->businessId())
                ->where(function ($q) use ($unit) {
                    $q->where('unit_id', $unit->id)->orWhere('purchase_unit_id', $unit->id)->orWhere('selling_unit_id', $unit->id);
                })->exists();

        if ($used) {
            throw ValidationException::withMessages(['unit' => 'This unit is used by products and cannot be deleted.']);
        }

        $name = $unit->name;
        $unit->delete();

        return redirect()->route('units.index')->with('status', 'Unit "'.$name.'" deleted.');
    }

    private function validated(Request $request, int $businessId, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'abbreviation' => ['required', 'string', 'max:20', 'alpha_dash'],
            'category' => ['required', 'string', Rule::in(Unit::CATEGORIES)],
            'is_base' => ['nullable', 'boolean'],
            'conversion_factor' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'allows_decimal' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }
}
