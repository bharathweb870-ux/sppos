<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductAttributeDefinition;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SharedAttributeController extends Controller
{
    public function index(): View
    {
        return view('admin.shared-attributes.index', [
            'attributes' => ProductAttributeDefinition::query()
                ->withoutGlobalScope('business')
                ->whereNull('business_id')
                ->withCount(['values' => fn ($q) => $q->withoutGlobalScope('business')])
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('product_attribute_definitions', 'name')
                    ->where(fn ($q) => $q->whereNull('business_id')),
            ],
            'input_type' => ['required', 'string', Rule::in(ProductAttributeDefinition::INPUT_TYPES)],
            'options' => ['nullable', 'string', 'max:1000'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $options = null;
        if (! empty($data['options'])) {
            $options = collect(explode(',', $data['options']))
                ->map(fn ($item) => trim($item))
                ->filter()
                ->unique()
                ->values()
                ->all();
        }

        $base = Str::slug($data['name']) ?: 'attribute';
        $slug = $base;
        $counter = 2;
        while (ProductAttributeDefinition::query()->withoutGlobalScope('business')
            ->whereNull('business_id')->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter++;
        }

        \Illuminate\Support\Facades\DB::table('product_attribute_definitions')->insert([
            'business_id' => null,
            'name' => $data['name'],
            'slug' => $slug,
            'input_type' => $data['input_type'],
            'options' => $options !== null ? json_encode($options) : null,
            'description' => $data['description'] ?? null,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('admin.shared-attributes.index')->with('status', 'Shared attribute added.');
    }

    public function destroy(ProductAttributeDefinition $attribute): RedirectResponse
    {
        abort_unless($attribute->business_id === null, 404);

        $inUse = $attribute->values()->withoutGlobalScope('business')->exists();
        if ($inUse) {
            return redirect()->route('admin.shared-attributes.index')
                ->withErrors(['attribute' => 'This shared attribute is used by tenant products and cannot be deleted. Set it inactive instead.']);
        }

        $name = $attribute->name;
        $attribute->delete();

        return redirect()->route('admin.shared-attributes.index')->with('status', 'Shared attribute "'.$name.'" deleted.');
    }
}
