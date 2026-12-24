<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Business;
use App\Models\BusinessMembership;
use App\Models\BusinessSetting;
use App\Models\Category;
use App\Models\Employee;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\BusinessProvisioner;
use App\Services\EmployeeInviter;
use App\Services\PlanEntitlements;
use App\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    public function __construct(
        private readonly PlanEntitlements $entitlements,
        private readonly EmployeeInviter $inviter,
    ) {
    }

    public function show(Request $request, TenantContext $context): View
    {
        $this->authorizeWizard($context);

        $business = $context->business();
        $settings = BusinessSetting::query()->firstOrFail();

        return view('onboarding', [
            'business' => $business,
            'settings' => $settings,
            'state' => (array) ($settings->onboarding_state ?? []),
            'branches' => Branch::query()->orderByDesc('is_default')->orderBy('name')->get(),
            'roles' => Role::query()->where('slug', '!=', 'owner')->orderBy('name')->get(),
            'categories' => Category::query()->withCount('products')->orderBy('name')->get(),
            'products' => Product::query()->with('category')->latest('id')->limit(20)->get(),
            'employees' => Employee::query()->with(['user', 'branch'])->orderBy('id')->get(),
            'entitlements' => $this->entitlements,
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
        $this->authorizeWizard($context);

        $business = $context->business();
        $settings = BusinessSetting::query()->firstOrFail();

        $data = $request->validate([
            'business_name' => ['required', 'string', 'max:150'],
            'mobile' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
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
        }

        $this->markStep($settings, 'profile');

        return redirect()->route('onboarding')->with('status', 'Business profile saved.');
    }

    public function updateTax(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeWizard($context);

        $data = $request->validate([
            'tax_enabled' => ['nullable', 'boolean'],
            'default_tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'invoice_prefix' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9-]*$/'],
        ]);

        $settings = BusinessSetting::query()->firstOrFail();
        $settings->tax_enabled = $request->boolean('tax_enabled');
        $settings->default_tax_rate = $data['default_tax_rate'];
        $settings->invoice_prefix = ($data['invoice_prefix'] ?? '') !== '' ? strtoupper($data['invoice_prefix']) : 'INV';

        $this->markStep($settings, 'tax');

        return redirect()->route('onboarding')->with('status', 'Tax settings saved.');
    }

    public function storeBranch(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeWizard($context);

        $business = $context->business();

        $data = $request->validate([
            'branch_name' => ['required', 'string', 'max:120'],
            'branch_code' => [
                'required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('branches', 'code')->where(fn ($query) => $query->where('business_id', $business->id)),
            ],
            'branch_address' => ['nullable', 'string', 'max:255'],
            'branch_phone' => ['nullable', 'string', 'max:30'],
        ]);

        if (! $this->entitlements->canAddBranch($business)) {
            throw ValidationException::withMessages([
                'branch_name' => 'Your current plan does not allow more branches. Upgrade your plan to add more.',
            ]);
        }

        $branch = new Branch([
            'name' => $data['branch_name'],
            'code' => strtoupper($data['branch_code']),
            'address' => $data['branch_address'] ?? null,
            'phone' => $data['branch_phone'] ?? null,
            'is_default' => false,
            'is_active' => true,
        ]);
        $branch->business_id = $business->id;
        $branch->save();

        $this->markStep(BusinessSetting::query()->firstOrFail(), 'branch');

        return redirect()->route('onboarding')->with('status', 'Branch "'.$branch->name.'" added.');
    }

    public function storeEmployee(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeWizard($context);

        $business = $context->business();

        $data = $request->validate([
            'employee_name' => ['required', 'string', 'max:120'],
            'employee_email' => ['required', 'string', 'email', 'max:255'],
            'employee_role' => [
                'required', 'string',
                Rule::exists('roles', 'slug')
                    ->where(fn ($query) => $query->where('business_id', $business->id)->where('slug', '!=', 'owner')),
            ],
            'employee_branch_id' => [
                'required', 'integer',
                Rule::exists('branches', 'id')->where(fn ($query) => $query->where('business_id', $business->id)),
            ],
            'employee_password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        $branchId = (int) $data['employee_branch_id'];

        abort_unless($context->canAccessBranch($branchId), 403, 'You cannot add staff to this branch.');

        if (! $this->entitlements->canAddEmployee($business)) {
            throw ValidationException::withMessages([
                'employee_name' => 'Your current plan does not allow more employees. Upgrade your plan to add more.',
            ]);
        }

        $existingUser = User::query()->where('email', $data['employee_email'])->first();

        if ($existingUser !== null) {
            $alreadyMember = BusinessMembership::query()
                ->where('business_id', $business->id)
                ->where('user_id', $existingUser->id)
                ->exists();

            if ($alreadyMember) {
                throw ValidationException::withMessages([
                    'employee_email' => 'This user is already a member of this business.',
                ]);
            }
        }

        $role = Role::query()
            ->where('business_id', $business->id)
            ->where('slug', $data['employee_role'])
            ->firstOrFail();

        [$employee, $isNewUser] = $this->inviter->invite($business, $request->user(), [
            'name' => $data['employee_name'],
            'email' => $data['employee_email'],
            'role_id' => $role->id,
            'branch_id' => $branchId,
            'password' => $data['employee_password'] ?? null,
        ]);

        $this->markStep(BusinessSetting::query()->firstOrFail(), 'team');

        $message = $isNewUser
            ? (empty($data['employee_password'])
                ? 'Invitation ready. A link to set the password was sent to '.$data['employee_email'].'.'
                : 'Employee added. They can sign in with the password you set.')
            : 'Employee added to this workspace.';

        return redirect()->route('onboarding')->with('status', $message);
    }

    public function storeCategory(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeWizard($context);

        $data = $request->validate([
            'category_name' => ['required', 'string', 'max:100'],
            'category_description' => ['nullable', 'string', 'max:255'],
        ]);

        $base = Str::slug($data['category_name']) ?: 'category';
        $slug = $base;
        $counter = 2;

        while (Category::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        $category = new Category([
            'name' => $data['category_name'],
            'slug' => $slug,
            'description' => $data['category_description'] ?? null,
            'is_active' => true,
        ]);
        $category->business_id = $context->businessId();
        $category->save();

        $this->markStep(BusinessSetting::query()->firstOrFail(), 'catalog');

        return redirect()->route('onboarding')->with('status', 'Category "'.$category->name.'" added.');
    }

    public function storeProduct(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeWizard($context);

        $business = $context->business();
        $settings = BusinessSetting::query()->firstOrFail();

        $data = $request->validate([
            'product_name' => ['required', 'string', 'max:150'],
            'product_sku' => [
                'nullable', 'string', 'max:64',
                Rule::unique('products', 'sku')->where(fn ($query) => $query->where('business_id', $business->id)),
            ],
            'product_barcode' => ['nullable', 'string', 'max:64'],
            'product_category_id' => [
                'nullable', 'integer',
                Rule::exists('categories', 'id')->where(fn ($query) => $query->where('business_id', $business->id)),
            ],
            'product_selling_price' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'product_cost_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'product_unit' => ['nullable', 'string', 'max:20'],
            'product_tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        if (! $this->entitlements->canAddProduct($business)) {
            throw ValidationException::withMessages([
                'product_name' => 'Your current plan does not allow more products. Upgrade your plan to add more.',
            ]);
        }

        $product = new Product([
            'category_id' => $data['product_category_id'] ?? null,
            'business_type_id' => $business->business_type_id,
            'name' => $data['product_name'],
            'sku' => ($data['product_sku'] ?? null) ?: $this->nextSku($business),
            'barcode' => ($data['product_barcode'] ?? null) ?: null,
            'unit' => ($data['product_unit'] ?? null) ?: 'pcs',
            'cost_price' => $data['product_cost_price'] ?? 0,
            'selling_price' => $data['product_selling_price'],
            'tax_rate' => $data['product_tax_rate'] ?? $settings->default_tax_rate,
            'is_active' => true,
        ]);
        $product->business_id = $business->id;
        $product->save();

        $this->markStep($settings, 'catalog');

        return redirect()->route('onboarding')->with('status', 'Product "'.$product->name.'" added.');
    }

    public function complete(Request $request, TenantContext $context): RedirectResponse
    {
        $this->authorizeWizard($context);

        $settings = BusinessSetting::query()->firstOrFail();
        $settings->onboarding_completed_at = now();
        $settings->save();

        return redirect()->route('dashboard')->with('status', 'Setup complete. Your workspace is ready.');
    }

    private function authorizeWizard(TenantContext $context): void
    {
        abort_unless(
            $context->isSet() && ($context->isOwner() || $context->hasPermission('settings.manage')),
            403
        );
    }

    private function markStep(BusinessSetting $settings, string $step): void
    {
        $state = (array) ($settings->onboarding_state ?? []);
        $state[$step] = true;
        $settings->onboarding_state = $state;
        $settings->save();
    }

    private function nextSku(Business $business): string
    {
        $number = Product::query()->withoutGlobalScope('business')
            ->where('business_id', $business->id)
            ->count() + 1;

        do {
            $sku = 'SKU-'.str_pad((string) $number, 5, '0', STR_PAD_LEFT);
            $exists = Product::query()->withoutGlobalScope('business')
                ->where('business_id', $business->id)
                ->where('sku', $sku)
                ->exists();
            $number++;
        } while ($exists);

        return $sku;
    }
}
