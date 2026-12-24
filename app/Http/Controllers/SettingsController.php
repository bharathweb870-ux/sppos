<?php

namespace App\Http\Controllers;

use App\Models\BusinessSetting;
use App\Services\BusinessProvisioner;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(Request $request, TenantContext $context): View
    {
        $this->authorizeAction($context, 'settings.view');

        $business = $context->business();

        return view('tenant.settings.edit', [
            'business' => $business,
            'settings' => BusinessSetting::query()->where('business_id', $business->id)->firstOrFail(),
            'currencies' => ['USD', 'EUR', 'GBP', 'INR', 'NGN', 'KES', 'GHS', 'ZAR', 'AED', 'AUD', 'CAD', 'SAR', 'PKR', 'BDT', 'PHP', 'IDR', 'MYR', 'LKR'],
            'timezones' => [
                'UTC', 'Africa/Lagos', 'Africa/Nairobi', 'Africa/Johannesburg', 'Asia/Dubai', 'Asia/Karachi',
                'Asia/Kolkata', 'Asia/Dhaka', 'Asia/Manila', 'Asia/Jakarta', 'Asia/Kuala_Lumpur',
                'Europe/London', 'Europe/Berlin', 'America/New_York', 'America/Chicago', 'Australia/Sydney',
            ],
        ]);
    }

    public function updateProfile(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'settings.manage');

        $business = $context->business();
        $settings = BusinessSetting::query()->where('business_id', $business->id)->firstOrFail();

        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:150'],
            'mobile' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'timezone' => ['required', 'string', 'timezone:all'],
            'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $business->name = $data['business_name'];
        $business->mobile = $data['mobile'] ?? null;
        $business->address = $data['address'] ?? null;
        $business->currency = strtoupper($data['currency']);
        $business->timezone = $data['timezone'];

        if ($business->isDirty('name')) {
            $business->slug = app(BusinessProvisioner::class)->uniqueSlug($data['business_name'], $business->id);
        }

        $business->save();

        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            $extension = strtolower($file->extension() ?: 'png');
            $path = $file->storeAs(
                'businesses/'.$business->id,
                'logo_'.Str::random(16).'.'.$extension,
                'local'
            );

            if ($settings->logo_path) {
                Storage::disk('local')->delete($settings->logo_path);
            }

            $settings->logo_path = $path;
            $settings->save();
        }

        return redirect()->route('settings.edit')->with('status', 'Business profile saved.');
    }

    public function updateTax(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'settings.manage');

        $data = $request->validate([
            'tax_enabled' => ['nullable', 'boolean'],
            'default_tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'invoice_prefix' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9-]*$/'],
            'receipt_footer' => ['nullable', 'string', 'max:255'],
        ]);

        $settings = BusinessSetting::query()
            ->where('business_id', $context->businessId())
            ->firstOrFail();

        $settings->tax_enabled = $request->boolean('tax_enabled');
        $settings->default_tax_rate = $data['default_tax_rate'];
        $settings->invoice_prefix = ($data['invoice_prefix'] ?? '') !== '' ? strtoupper($data['invoice_prefix']) : 'INV';
        $settings->receipt_footer = $data['receipt_footer'] ?? null;
        $settings->save();

        return redirect()->route('settings.edit')->with('status', 'Tax and invoice settings saved.');
    }

    public function updateInventory(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeAction($context, 'settings.manage');

        $data = $request->validate([
            'allow_negative_stock' => ['nullable', 'boolean'],
            'stock_deduction_method' => ['required', 'string', 'in:fifo,fefo'],
            'allow_expired_sale' => ['nullable', 'boolean'],
            'require_transfer_approval' => ['nullable', 'boolean'],
            'recipe_deduction_timing' => ['required', 'string', 'in:at_sale,on_kitchen_complete'],
        ]);

        $settings = BusinessSetting::query()
            ->where('business_id', $context->businessId())
            ->firstOrFail();

        $settings->allow_negative_stock = $request->boolean('allow_negative_stock');
        $settings->stock_deduction_method = $data['stock_deduction_method'];
        $settings->allow_expired_sale = $request->boolean('allow_expired_sale');
        $settings->require_transfer_approval = $request->boolean('require_transfer_approval');
        $settings->recipe_deduction_timing = $data['recipe_deduction_timing'];
        $settings->save();

        return redirect()->route('settings.edit')->with('status', 'Inventory settings saved.');
    }

    private function authorizeAction(TenantContext $context, string $permission): void
    {
        abort_unless($context->isSet() && $context->hasPermission($permission), 403);
    }
}
