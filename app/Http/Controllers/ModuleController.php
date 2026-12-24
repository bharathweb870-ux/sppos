<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UsesTenantAccess;
use App\Services\ModuleManager;
use App\Services\ModuleRegistry;
use App\Services\PlanEntitlements;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ModuleController extends Controller
{
    use UsesTenantAccess;

    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly ModuleManager $manager,
        private readonly PlanEntitlements $entitlements,
    ) {}

    public function index(TenantContext $context): View
    {
        $this->authorizeAction($context, 'modules.view');

        $business = $context->business();
        $enabled = $this->manager->enabledFor($business->id);

        $modules = [];
        foreach ($this->registry->all() as $key => $info) {
            $modules[] = [
                'key' => $key,
                'label' => $info['label'],
                'description' => $info['description'],
                'enabled' => in_array($key, $enabled, true),
                'settings' => $this->manager->settings($business->id, $key),
            ];
        }

        return view('tenant.modules.index', [
            'business' => $business,
            'modules' => $modules,
        ]);
    }

    public function toggle(Request $request, TenantContext $context, string $module): RedirectResponse
    {
        $this->authorizeAction($context, 'modules.manage');

        if ($this->registry->get($module) === null) {
            abort(404);
        }

        $business = $context->business();
        $enable = $request->boolean('enable');

        if ($enable && ! in_array($module, $this->manager->keysForBusinessType($business->type?->slug), true)) {
            abort(403);
        }

        if ($enable && ! $this->entitlements->hasFeature($business, 'industry_modules')) {
            return redirect()->route('subscription.upgrade', ['feature' => 'industry_modules']);
        }

        if ($enable) {
            $this->manager->enable($business->id, $module);
        } else {
            $this->manager->disable($business->id, $module);
        }

        return redirect()->route('modules.index')->with('status', ($enable ? 'Enabled' : 'Disabled').' module: '.$this->registry->get($module)['label'].'.');
    }
}
