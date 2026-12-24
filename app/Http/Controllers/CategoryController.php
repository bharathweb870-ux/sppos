<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\Category;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CategoryController extends Controller
{
    use UsesTenantAccess;

    public function index(TenantContext $context): View
    {
        $this->authorizeAction($context, 'products.view');

        $business = $context->business();

        return view('tenant.categories.index', [
            'business' => $business,
            'categories' => Category::query()
                ->where('business_id', $business->id)
                ->withCount('products')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(TenantContext $context): View
    {
        $this->authorizeAction($context, 'products.create');

        return view('tenant.categories.form', [
            'business' => $context->business(),
            'category' => null,
            'parents' => Category::query()->where('business_id', $context->businessId())->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'products.create');

        $business = $context->business();

        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('categories', 'name')->where(fn ($query) => $query->where('business_id', $business->id)),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'parent_id' => [
                'nullable', 'integer',
                Rule::exists('categories', 'id')->where(fn ($query) => $query->where('business_id', $business->id)),
            ],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $base = Str::slug($data['name']) ?: 'category';
        $slug = $base;
        $counter = 2;

        while (Category::query()->where('business_id', $business->id)->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        $category = new Category([
            'name' => $data['name'],
            'slug' => $slug,
            'description' => $data['description'] ?? null,
            'parent_id' => $data['parent_id'] ?? null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active', true),
        ]);
        $category->business_id = $business->id;
        $category->save();

        if ($request->hasFile('image')) {
            $category->image_path = $request->file('image')->store('categories/'.$business->id, 'local');
            $category->save();
        }

        return redirect()->route('categories.index')->with('status', 'Category "'.$category->name.'" added.');
    }

    public function edit(TenantContext $context, Category $category): View
    {
        $this->authorizeAction($context, 'products.edit');
        $this->authorizeRecord($context, $category->business_id);

        return view('tenant.categories.form', [
            'business' => $context->business(),
            'category' => $category,
            'parents' => Category::query()
                ->where('business_id', $context->businessId())
                ->where('id', '!=', $category->id)
                ->orderBy('name')
                ->get()
                ->reject(fn (Category $candidate) => $this->isDescendant($category, $candidate->id))
                ->values(),
        ]);
    }

    public function update(Request $request, TenantContext $context, Category $category): RedirectResponse
    {
        $this->authorizeAction($context, 'products.edit');
        $this->authorizeRecord($context, $category->business_id);

        $business = $context->business();

        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('categories', 'name')
                    ->where(fn ($query) => $query->where('business_id', $business->id))
                    ->ignore($category->id),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'parent_id' => [
                'nullable', 'integer',
                Rule::exists('categories', 'id')->where(fn ($query) => $query->where('business_id', $business->id)),
            ],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;
        if ($parentId !== null && ($parentId === (int) $category->id || $this->isDescendant($category, $parentId))) {
            throw ValidationException::withMessages([
                'parent_id' => 'A category cannot be placed under itself or its own child.',
            ]);
        }

        $category->name = $data['name'];
        $category->description = $data['description'] ?? null;
        $category->parent_id = $parentId;
        $category->sort_order = $data['sort_order'] ?? $category->sort_order;
        $category->is_active = $request->boolean('is_active');

        if ($request->hasFile('image')) {
            $category->image_path = $request->file('image')->store('categories/'.$business->id, 'local');
        }

        $category->save();

        return redirect()->route('categories.index')->with('status', 'Category "'.$category->name.'" updated.');
    }

    public function destroy(TenantContext $context, Category $category): RedirectResponse
    {
        $this->authorizeAction($context, 'products.delete');
        $this->authorizeRecord($context, $category->business_id);

        if ($category->products()->withoutGlobalScope('business')->where('business_id', $context->businessId())->exists()) {
            throw ValidationException::withMessages([
                'category' => 'Move or delete the products in this category first.',
            ]);
        }

        if (Category::query()->where('business_id', $context->businessId())->where('parent_id', $category->id)->exists()) {
            throw ValidationException::withMessages([
                'category' => 'Move or delete the child categories first.',
            ]);
        }

        $name = $category->name;
        $category->delete();

        return redirect()->route('categories.index')->with('status', 'Category "'.$name.'" deleted.');
    }

    private function isDescendant(Category $category, int $candidateId): bool
    {
        $current = Category::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $category->business_id)
            ->whereKey($candidateId)
            ->first();

        $seen = [];
        while ($current !== null && $current->parent_id !== null && ! isset($seen[$current->id])) {
            $seen[$current->id] = true;
            if ((int) $current->parent_id === (int) $category->id) {
                return true;
            }
            $current = Category::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $category->business_id)
                ->whereKey($current->parent_id)
                ->first();
        }

        return false;
    }
}
