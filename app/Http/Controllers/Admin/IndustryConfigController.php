<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessType;
use App\Models\ModuleCompatibility;
use App\Services\IndustryProfileService;
use App\Services\ModuleManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IndustryConfigController extends Controller
{
    public function __construct(
        private readonly ModuleManager $modules,
        private readonly IndustryProfileService $profiles,
    ) {}

    public function index(): View
    {
        $types = BusinessType::query()->orderBy('business_category_id')->orderBy('name')->get();
        $moduleMap = [];

        foreach ($types as $type) {
            $moduleMap[$type->id] = $this->modules->keysForBusinessType($type->slug);
        }

        return view('admin.industry-config.index', [
            'types' => $types,
            'profiles' => $this->profiles,
            'moduleMap' => $moduleMap,
            'compatCount' => ModuleCompatibility::query()->count(),
        ]);
    }

    public function edit(BusinessType $businessType): View
    {
        $allModules = array_keys(config('modules.modules', []));
        $overrides = ModuleCompatibility::query()->where('business_type_id', $businessType->id)->get()->keyBy('module_key');
        $configKeys = [];
        foreach (config('modules.modules', []) as $key => $definition) {
            if (in_array($businessType->slug, $definition['business_types'] ?? [], true)) {
                $configKeys[] = $key;
            }
        }

        return view('admin.industry-config.edit', [
            'businessType' => $businessType,
            'allModules' => $allModules,
            'overrides' => $overrides,
            'configKeys' => $configKeys,
            'profile' => $this->profiles->forType($businessType),
            'moduleDefinitions' => config('modules.modules', []),
        ]);
    }

    public function update(Request $request, BusinessType $businessType): RedirectResponse
    {
        $data = $request->validate([
            'modules' => ['nullable', 'array'],
            'modules.*' => ['string'],
        ]);

        $allowed = array_keys(config('modules.modules', []));
        $selected = array_values(array_intersect($allowed, (array) ($data['modules'] ?? [])));

        ModuleCompatibility::query()->where('business_type_id', $businessType->id)->delete();
        foreach ($selected as $moduleKey) {
            ModuleCompatibility::query()->create([
                'business_type_id' => $businessType->id,
                'module_key' => $moduleKey,
                'is_compatible' => true,
            ]);
        }

        $this->modules->setCompatibility((int) $businessType->id, $selected);

        return redirect()->route('admin.industry-config.edit', $businessType)
            ->with('status', 'Module compatibility saved for '.$businessType->name.'.');
    }
}
