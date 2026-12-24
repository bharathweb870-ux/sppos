<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class GlobalUnitController extends Controller
{
    public function index(): View
    {
        return view('admin.global-units.index', [
            'units' => Unit::query()
                ->withoutGlobalScope('business')
                ->whereNull('business_id')
                ->orderBy('category')
                ->orderBy('name')
                ->get(),
            'categories' => Unit::CATEGORIES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'abbreviation' => [
                'required', 'string', 'max:20', 'alpha_dash',
                Rule::unique('units', 'abbreviation')->where(fn ($q) => $q->whereNull('business_id')),
            ],
            'category' => ['required', 'string', Rule::in(Unit::CATEGORIES)],
            'is_base' => ['nullable', 'boolean'],
            'conversion_factor' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'allows_decimal' => ['nullable', 'boolean'],
        ]);

        \Illuminate\Support\Facades\DB::table('units')->insert([
            'business_id' => null,
            'name' => $data['name'],
            'abbreviation' => strtolower($data['abbreviation']),
            'category' => $data['category'],
            'is_base' => $request->boolean('is_base'),
            'conversion_factor' => $data['conversion_factor'],
            'allows_decimal' => $request->boolean('allows_decimal', true),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('admin.global-units.index')->with('status', 'Global unit added.');
    }

    public function update(Request $request, Unit $unit): RedirectResponse
    {
        abort_unless($unit->business_id === null, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'category' => ['required', 'string', Rule::in(Unit::CATEGORIES)],
            'is_base' => ['nullable', 'boolean'],
            'conversion_factor' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'allows_decimal' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $unit->name = $data['name'];
        $unit->category = $data['category'];
        $unit->is_base = $request->boolean('is_base');
        $unit->conversion_factor = $data['conversion_factor'];
        $unit->allows_decimal = $request->boolean('allows_decimal');
        $unit->is_active = $request->boolean('is_active');
        $unit->save();

        return redirect()->route('admin.global-units.index')->with('status', 'Global unit updated.');
    }

    public function destroy(Unit $unit): RedirectResponse
    {
        abort_unless($unit->business_id === null, 404);

        $used = \App\Models\ProductUnit::query()->withoutGlobalScope('business')->where('unit_id', $unit->id)->exists()
            || \App\Models\Product::query()->withoutGlobalScope('business')
                ->where(fn ($q) => $q->where('unit_id', $unit->id)->orWhere('purchase_unit_id', $unit->id)->orWhere('selling_unit_id', $unit->id))
                ->exists();

        if ($used) {
            $unit->is_active = false;
            $unit->save();

            return redirect()->route('admin.global-units.index')->with('status', 'Unit is used by products, so it was set inactive instead of deleted.');
        }

        $name = $unit->name;
        $unit->delete();

        return redirect()->route('admin.global-units.index')->with('status', 'Global unit "'.$name.'" deleted.');
    }
}
