<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Brand;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BrandController extends Controller
{
    use UsesTenantAccess;

    public function index(TenantContext $context): View
    {
        $this->authorizeAction($context, 'brands.view');
        $business = $context->business();

        return view('tenant.brands.index', [
            'business' => $business,
            'brands' => Brand::query()
                ->where('business_id', $business->id)
                ->withCount('products')
                ->orderBy('name')
                ->paginate(20),
        ]);
    }

    public function create(TenantContext $context): View
    {
        $this->authorizeAction($context, 'brands.create');

        return view('tenant.brands.form', [
            'business' => $context->business(),
            'brand' => null,
        ]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'brands.create');
        $business = $context->business();
        $data = $this->validated($request, $business->id);

        $brand = new Brand([
            'name' => $data['name'],
            'slug' => $this->uniqueSlug($data['name'], $business->id),
            'description' => $data['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);
        $brand->business_id = $business->id;
        $brand->save();

        if ($request->hasFile('logo')) {
            $brand->logo_path = $request->file('logo')->store('brands/'.$business->id, 'local');
            $brand->save();
        }

        return redirect()->route('brands.index')->with('status', 'Brand "'.$brand->name.'" added.');
    }

    public function edit(TenantContext $context, Brand $brand): View
    {
        $this->authorizeAction($context, 'brands.edit');
        $this->authorizeRecord($context, $brand->business_id);

        return view('tenant.brands.form', [
            'business' => $context->business(),
            'brand' => $brand,
        ]);
    }

    public function update(Request $request, TenantContext $context, Brand $brand): RedirectResponse
    {
        $this->authorizeAction($context, 'brands.edit');
        $this->authorizeRecord($context, $brand->business_id);
        $data = $this->validated($request, (int) $context->businessId(), $brand->id);

        $brand->name = $data['name'];
        $brand->description = $data['description'] ?? null;
        $brand->is_active = $request->boolean('is_active');

        if ($request->hasFile('logo')) {
            if ($brand->logo_path) {
                Storage::disk('local')->delete($brand->logo_path);
            }
            $brand->logo_path = $request->file('logo')->store('brands/'.$context->businessId(), 'local');
        }

        $brand->save();

        return redirect()->route('brands.index')->with('status', 'Brand "'.$brand->name.'" updated.');
    }

    public function destroy(TenantContext $context, Brand $brand): RedirectResponse
    {
        $this->authorizeAction($context, 'brands.delete');
        $this->authorizeRecord($context, $brand->business_id);

        if ($brand->products()->withoutGlobalScope('business')->where('business_id', $context->businessId())->exists()) {
            throw ValidationException::withMessages([
                'brand' => 'Move or delete the products of this brand first.',
            ]);
        }

        $name = $brand->name;
        if ($brand->logo_path) {
            Storage::disk('local')->delete($brand->logo_path);
        }
        $brand->delete();

        return redirect()->route('brands.index')->with('status', 'Brand "'.$name.'" deleted.');
    }

    private function validated(Request $request, int $businessId, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('brands', 'name')->where(fn ($q) => $q->where('business_id', $businessId))->ignore($ignoreId),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    private function uniqueSlug(string $name, int $businessId): string
    {
        $base = Str::slug($name) ?: 'brand';
        $slug = $base;
        $counter = 2;

        while (Brand::query()->withoutGlobalScope('business')->where('business_id', $businessId)->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }
}
