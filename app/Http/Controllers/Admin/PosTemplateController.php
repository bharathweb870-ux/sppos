<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PosTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PosTemplateController extends Controller
{
    public function index(): View
    {
        return view('admin.pos-templates.index', [
            'templates' => PosTemplate::query()->withCount('businessTypes')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.pos-templates.form', [
            'template' => new PosTemplate([
                'layout_key' => 'standard_grid',
                'receipt_format' => '80mm',
                'inventory_mode' => 'standard',
                'is_active' => true,
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $template = new PosTemplate();
        $this->fill($template, $data, $request);
        $template->save();

        return redirect()->route('admin.pos-templates.index')
            ->with('status', 'POS template "'.$template->name.'" created.');
    }

    public function edit(PosTemplate $posTemplate): View
    {
        return view('admin.pos-templates.form', ['template' => $posTemplate]);
    }

    public function update(Request $request, PosTemplate $posTemplate): RedirectResponse
    {
        $data = $this->validated($request, $posTemplate);
        $this->fill($posTemplate, $data, $request);
        $posTemplate->save();

        return redirect()->route('admin.pos-templates.index')
            ->with('status', 'POS template "'.$posTemplate->name.'" updated.');
    }

    public function toggle(PosTemplate $posTemplate): RedirectResponse
    {
        $posTemplate->is_active = ! $posTemplate->is_active;
        $posTemplate->save();

        return back()->with('status', 'POS template "'.$posTemplate->name.'" is now '
            .($posTemplate->is_active ? 'active.' : 'inactive.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?PosTemplate $template = null): array
    {
        return $request->validate([
            'key' => [
                'required', 'string', 'max:80', 'alpha_dash',
                Rule::unique('pos_templates', 'key')->ignore($template?->id),
            ],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'layout_key' => ['required', 'string', 'max:80', 'alpha_dash'],
            'default_modules' => ['nullable', 'string', 'max:500'],
            'default_attributes' => ['nullable', 'string', 'max:1000'],
            'default_units' => ['nullable', 'string', 'max:500'],
            'receipt_format' => ['required', 'string', Rule::in(['58mm', '80mm', 'a4'])],
            'inventory_mode' => [
                'required', 'string',
                Rule::in(['standard', 'batch_expiry', 'variant', 'serial', 'unit_conversion', 'rental', 'non_stock']),
            ],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fill(PosTemplate $template, array $data, Request $request): void
    {
        $template->fill([
            'key' => $data['key'],
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'layout_key' => $data['layout_key'],
            'default_modules' => $this->csv($data['default_modules'] ?? ''),
            'default_attributes' => $this->csv($data['default_attributes'] ?? ''),
            'default_units' => $this->csv($data['default_units'] ?? ''),
            'receipt_format' => $data['receipt_format'],
            'inventory_mode' => $data['inventory_mode'],
        ]);
        $template->is_active = $request->boolean('is_active');
    }

    /**
     * @return array<int, string>|null
     */
    private function csv(string $value): ?array
    {
        $items = collect(explode(',', $value))
            ->map(fn (string $item) => trim($item))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $items === [] ? null : $items;
    }
}
