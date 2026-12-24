<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessCategory;
use App\Models\BusinessType;
use App\Models\PosTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BusinessTypeAdminController extends Controller
{
    public function index(Request $request): View
    {
        $categoryId = $request->integer('category');

        $types = BusinessType::query()
            ->with(['category', 'posTemplate'])
            ->withCount('businesses')
            ->when($categoryId > 0, fn ($query) => $query->where('business_category_id', $categoryId))
            ->orderBy('business_category_id')
            ->orderBy('name')
            ->get();

        return view('admin.business-types.index', [
            'types' => $types,
            'categories' => BusinessCategory::query()->orderBy('sort_order')->orderBy('name')->get(),
            'filters' => ['category' => $categoryId],
        ]);
    }

    public function create(): View
    {
        return view('admin.business-types.form', [
            'type' => new BusinessType(['is_active' => true]),
            'categories' => BusinessCategory::query()->orderBy('sort_order')->orderBy('name')->get(),
            'templates' => PosTemplate::query()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $type = new BusinessType();
        $this->fill($type, $data, $request);
        $type->save();

        return redirect()->route('admin.business-types.index')
            ->with('status', 'Business type "'.$type->name.'" created.');
    }

    public function edit(BusinessType $businessType): View
    {
        return view('admin.business-types.form', [
            'type' => $businessType,
            'categories' => BusinessCategory::query()->orderBy('sort_order')->orderBy('name')->get(),
            'templates' => PosTemplate::query()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, BusinessType $businessType): RedirectResponse
    {
        $data = $this->validated($request, $businessType);
        $this->fill($businessType, $data, $request);
        $businessType->save();

        return redirect()->route('admin.business-types.index')
            ->with('status', 'Business type "'.$businessType->name.'" updated.');
    }

    public function toggle(BusinessType $businessType): RedirectResponse
    {
        $businessType->is_active = ! $businessType->is_active;
        $businessType->save();

        return back()->with('status', 'Business type "'.$businessType->name.'" is now '
            .($businessType->is_active ? 'active.' : 'inactive.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?BusinessType $type = null): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'business_category_id' => ['required', 'integer', 'exists:business_categories,id'],
            'pos_template_id' => ['required', 'integer', 'exists:pos_templates,id'],
            'is_active' => ['nullable', 'boolean'],
        ];

        if ($type === null) {
            $rules['slug'] = ['required', 'string', 'max:100', 'alpha_dash', 'unique:business_types,slug'];
        }

        return $request->validate($rules);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fill(BusinessType $type, array $data, Request $request): void
    {
        $type->fill([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'business_category_id' => (int) $data['business_category_id'],
            'pos_template_id' => (int) $data['pos_template_id'],
        ]);

        // Existing slugs are kept stable. New types choose a slug once on create.
        if (! $type->exists) {
            $type->slug = $data['slug'];
        }

        $type->is_active = $request->boolean('is_active');
    }
}
