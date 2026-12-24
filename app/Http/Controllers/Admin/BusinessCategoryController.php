<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BusinessCategoryController extends Controller
{
    public function index(): View
    {
        return view('admin.business-categories.index', [
            'categories' => BusinessCategory::query()
                ->withCount('types')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.business-categories.form', [
            'category' => new BusinessCategory(['sort_order' => 0, 'is_active' => true]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $category = new BusinessCategory();
        $this->fill($category, $data, $request);
        $category->save();

        return redirect()->route('admin.business-categories.index')
            ->with('status', 'Business category "'.$category->name.'" created.');
    }

    public function edit(BusinessCategory $businessCategory): View
    {
        return view('admin.business-categories.form', ['category' => $businessCategory]);
    }

    public function update(Request $request, BusinessCategory $businessCategory): RedirectResponse
    {
        $data = $this->validated($request, $businessCategory);
        $this->fill($businessCategory, $data, $request);
        $businessCategory->save();

        return redirect()->route('admin.business-categories.index')
            ->with('status', 'Business category "'.$businessCategory->name.'" updated.');
    }

    public function toggle(BusinessCategory $businessCategory): RedirectResponse
    {
        $businessCategory->is_active = ! $businessCategory->is_active;
        $businessCategory->save();

        return back()->with('status', 'Business category "'.$businessCategory->name.'" is now '
            .($businessCategory->is_active ? 'active.' : 'inactive.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?BusinessCategory $category = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => [
                'required', 'string', 'max:100', 'alpha_dash',
                Rule::unique('business_categories', 'slug')->ignore($category?->id),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fill(BusinessCategory $category, array $data, Request $request): void
    {
        $category->fill([
            'name' => $data['name'],
            'slug' => $data['slug'],
            'description' => $data['description'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);
        $category->is_active = $request->boolean('is_active');
    }
}
