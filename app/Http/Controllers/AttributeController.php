<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Models\ProductAttributeDefinition;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AttributeController extends Controller
{
    use UsesTenantAccess;

    public function index(TenantContext $context): View
    {
        $this->authorizeAction($context, 'attributes.view');
        $businessId = (int) $context->businessId();

        return view('tenant.attributes.index', [
            'business' => $context->business(),
            'attributes' => ProductAttributeDefinition::query()
                ->withoutGlobalScope('business')
                ->where('business_id', $businessId)
                ->withCount('values')
                ->orderBy('name')
                ->get(),
            'shared' => ProductAttributeDefinition::query()
                ->withoutGlobalScope('business')
                ->whereNull('business_id')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(TenantContext $context): View
    {
        $this->authorizeAction($context, 'attributes.manage');

        return view('tenant.attributes.form', [
            'business' => $context->business(),
            'attribute' => null,
        ]);
    }

    public function store(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'attributes.manage');
        $business = $context->business();
        $data = $this->validated($request, (int) $business->id);

        $attribute = new ProductAttributeDefinition([
            'name' => $data['name'],
            'slug' => $this->uniqueSlug($data['name'], (int) $business->id),
            'input_type' => $data['input_type'],
            'options' => $this->parseOptions($data['options'] ?? null),
            'description' => $data['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);
        $attribute->business_id = $business->id;
        $attribute->save();

        return redirect()->route('attributes.index')->with('status', 'Attribute "'.$attribute->name.'" added.');
    }

    public function edit(TenantContext $context, ProductAttributeDefinition $attribute): View
    {
        $this->authorizeAction($context, 'attributes.manage');
        abort_unless($attribute->business_id === $context->businessId(), 404);

        return view('tenant.attributes.form', [
            'business' => $context->business(),
            'attribute' => $attribute,
        ]);
    }

    public function update(Request $request, TenantContext $context, ProductAttributeDefinition $attribute): RedirectResponse
    {
        $this->authorizeAction($context, 'attributes.manage');
        abort_unless($attribute->business_id === $context->businessId(), 404);
        $data = $this->validated($request, (int) $context->businessId(), $attribute->id);

        $attribute->name = $data['name'];
        $attribute->input_type = $data['input_type'];
        $attribute->options = $this->parseOptions($data['options'] ?? null);
        $attribute->description = $data['description'] ?? null;
        $attribute->is_active = $request->boolean('is_active');
        $attribute->save();

        return redirect()->route('attributes.index')->with('status', 'Attribute "'.$attribute->name.'" updated.');
    }

    public function destroy(TenantContext $context, ProductAttributeDefinition $attribute): RedirectResponse
    {
        $this->authorizeAction($context, 'attributes.manage');
        abort_unless($attribute->business_id === $context->businessId(), 404);

        if ($attribute->values()->withoutGlobalScope('business')->where('business_id', $context->businessId())->exists()) {
            throw ValidationException::withMessages([
                'attribute' => 'This attribute is used by products. Remove it from those products first.',
            ]);
        }

        $name = $attribute->name;
        $attribute->delete();

        return redirect()->route('attributes.index')->with('status', 'Attribute "'.$name.'" deleted.');
    }

    private function validated(Request $request, int $businessId, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('product_attribute_definitions', 'name')
                    ->where(fn ($q) => $q->where('business_id', $businessId))
                    ->ignore($ignoreId),
            ],
            'input_type' => ['required', 'string', Rule::in(ProductAttributeDefinition::INPUT_TYPES)],
            'options' => ['nullable', 'string', 'max:1000'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    private function parseOptions(?string $value): ?array
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return collect(explode(',', $value))
            ->map(fn ($item) => trim($item))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function uniqueSlug(string $name, int $businessId): string
    {
        $base = Str::slug($name) ?: 'attribute';
        $slug = $base;
        $counter = 2;

        while (ProductAttributeDefinition::query()
            ->withoutGlobalScope('business')
            ->where('business_id', $businessId)
            ->where('slug', $slug)
            ->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }
}
