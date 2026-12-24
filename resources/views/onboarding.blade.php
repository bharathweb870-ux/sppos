@extends('layouts.app')

@section('title', 'Setup wizard - '.$business->name)

@section('content')
    @php
        $steps = [
            'profile' => 'Business profile & logo',
            'tax' => 'Tax & currency',
            'branch' => 'Branch',
            'team' => 'First employee',
            'catalog' => 'Categories & products',
        ];
        $doneCount = collect(array_keys($steps))->filter(fn ($key) => ! empty($state[$key]))->count();
        $percent = (int) round(($doneCount / count($steps)) * 100);
        $accessibleBranches = $branches->filter(fn ($branch) => $tenantContext->canAccessBranch($branch->id));
    @endphp

    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Set up your business</h1>
            <p class="mt-1 text-sm text-slate-500">Complete the steps below. You can finish now and change these details later.</p>
        </div>
        <a href="{{ route('dashboard') }}" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-white">
            Back to dashboard
        </a>
    </div>

    <div class="mb-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div class="flex items-center justify-between text-sm">
            <span class="font-medium text-slate-700">{{ $doneCount }} of {{ count($steps) }} steps done</span>
            <span class="text-slate-500">{{ $percent }}%</span>
        </div>
        <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-slate-100">
            <div class="h-full rounded-full bg-orange-500" style="width: {{ $percent }}%"></div>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- 1. Profile and logo --}}
            <section id="profile" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-semibold text-slate-900">1. Business profile & logo</h2>
                    @if (! empty($state['profile']))
                        <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">Done</span>
                    @endif
                </div>

                <div class="mt-4 flex items-center gap-4">
                    @if ($settings->logo_path)
                        <img src="{{ route('business.logo') }}?v={{ md5($settings->logo_path) }}" alt="Business logo" class="h-16 w-16 rounded-xl border border-slate-200 object-contain">
                    @else
                        <div class="flex h-16 w-16 items-center justify-center rounded-xl border border-dashed border-slate-300 text-xs text-slate-400">No logo</div>
                    @endif
                    <p class="text-sm text-slate-500">JPG, PNG or WebP. Maximum 2 MB. The logo is stored privately and shown only to your members.</p>
                </div>

                <form method="POST" action="{{ route('onboarding.profile') }}" enctype="multipart/form-data" class="mt-4 grid gap-4 sm:grid-cols-2">
                    @csrf
                    <div class="sm:col-span-2">
                        <label for="business_name" class="block text-sm font-medium text-slate-700">Business name</label>
                        <input id="business_name" name="business_name" type="text" required value="{{ old('business_name', $business->name) }}"
                               class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                    </div>
                    <div>
                        <label for="mobile" class="block text-sm font-medium text-slate-700">Mobile number</label>
                        <input id="mobile" name="mobile" type="text" value="{{ old('mobile', $business->mobile) }}"
                               class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                    </div>
                    <div>
                        <label for="address" class="block text-sm font-medium text-slate-700">Address</label>
                        <input id="address" name="address" type="text" value="{{ old('address', $business->address) }}"
                               class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                    </div>
                    <div>
                        <label for="currency" class="block text-sm font-medium text-slate-700">Currency</label>
                        <select id="currency" name="currency" required
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                            @foreach ($currencies as $currency)
                                <option value="{{ $currency }}" @selected(old('currency', $business->currency) === $currency)>{{ $currency }}</option>
                            @endforeach
                            @if (! in_array($business->currency, $currencies, true))
                                <option value="{{ $business->currency }}" selected>{{ $business->currency }}</option>
                            @endif
                        </select>
                    </div>
                    <div>
                        <label for="timezone" class="block text-sm font-medium text-slate-700">Time zone</label>
                        <select id="timezone" name="timezone" required
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                            @foreach ($timezones as $timezone)
                                <option value="{{ $timezone }}" @selected(old('timezone', $business->timezone) === $timezone)>{{ $timezone }}</option>
                            @endforeach
                            @if (! in_array($business->timezone, $timezones, true))
                                <option value="{{ $business->timezone }}" selected>{{ $business->timezone }}</option>
                            @endif
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="logo" class="block text-sm font-medium text-slate-700">Business logo</label>
                        <input id="logo" name="logo" type="file" accept=".jpg,.jpeg,.png,.webp"
                               class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-sm">
                    </div>
                    <div class="sm:col-span-2">
                        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save profile</button>
                    </div>
                </form>
            </section>

            {{-- 2. Tax --}}
            <section id="tax" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-semibold text-slate-900">2. Tax & invoice settings</h2>
                    @if (! empty($state['tax']))
                        <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">Done</span>
                    @endif
                </div>

                <form method="POST" action="{{ route('onboarding.tax') }}" class="mt-4 grid gap-4 sm:grid-cols-3">
                    @csrf
                    <label class="flex items-center gap-2 text-sm text-slate-700 sm:col-span-3">
                        <input type="checkbox" name="tax_enabled" value="1" @checked(old('tax_enabled', $settings->tax_enabled))
                               class="rounded border-slate-300">
                        Charge tax on sales
                    </label>
                    <div>
                        <label for="default_tax_rate" class="block text-sm font-medium text-slate-700">Default tax rate (%)</label>
                        <input id="default_tax_rate" name="default_tax_rate" type="number" step="0.01" min="0" max="100" required
                               value="{{ old('default_tax_rate', $settings->default_tax_rate) }}"
                               class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                    </div>
                    <div>
                        <label for="invoice_prefix" class="block text-sm font-medium text-slate-700">Invoice prefix</label>
                        <input id="invoice_prefix" name="invoice_prefix" type="text" maxlength="10"
                               value="{{ old('invoice_prefix', $settings->invoice_prefix) }}"
                               class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                    </div>
                    <div class="flex items-end">
                        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save tax settings</button>
                    </div>
                </form>
            </section>

            {{-- 3. Branch --}}
            <section id="branch" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-semibold text-slate-900">3. Branches</h2>
                    @if (! empty($state['branch']))
                        <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">Done</span>
                    @endif
                </div>
                <p class="mt-1 text-sm text-slate-500">
                    Branches used: {{ $entitlements->branchCount($business) }} of
                    {{ $entitlements->branchLimit($business) ?? 'unlimited' }} allowed by your plan.
                </p>

                <ul class="mt-4 space-y-2">
                    @foreach ($branches as $branch)
                        <li class="flex items-center justify-between rounded-xl border border-slate-200 px-3 py-2 text-sm">
                            <span class="font-medium text-slate-800">{{ $branch->name }}</span>
                            <span class="text-xs text-slate-500">{{ $branch->code }} @if ($branch->is_default) &middot; default @endif</span>
                        </li>
                    @endforeach
                </ul>

                @if ($entitlements->canAddBranch($business))
                    <form method="POST" action="{{ route('onboarding.branch') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                        @csrf
                        <div>
                            <label for="branch_name" class="block text-sm font-medium text-slate-700">Branch name</label>
                            <input id="branch_name" name="branch_name" type="text" required value="{{ old('branch_name') }}"
                                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        </div>
                        <div>
                            <label for="branch_code" class="block text-sm font-medium text-slate-700">Branch code</label>
                            <input id="branch_code" name="branch_code" type="text" required value="{{ old('branch_code') }}" placeholder="e.g. DOWNTOWN"
                                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm uppercase focus:border-slate-900 focus:outline-none">
                        </div>
                        <div>
                            <label for="branch_address" class="block text-sm font-medium text-slate-700">Address</label>
                            <input id="branch_address" name="branch_address" type="text" value="{{ old('branch_address') }}"
                                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        </div>
                        <div>
                            <label for="branch_phone" class="block text-sm font-medium text-slate-700">Phone</label>
                            <input id="branch_phone" name="branch_phone" type="text" value="{{ old('branch_phone') }}"
                                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        </div>
                        <div class="sm:col-span-2">
                            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add branch</button>
                        </div>
                    </form>
                @else
                    <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                        Your current plan does not allow more branches. Upgrade your plan to add more.
                    </p>
                @endif
            </section>

            {{-- 4. Team --}}
            <section id="team" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-semibold text-slate-900">4. Invite your first employee</h2>
                    @if (! empty($state['team']))
                        <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">Done</span>
                    @endif
                </div>
                <p class="mt-1 text-sm text-slate-500">
                    Employees: {{ $entitlements->employeeCount($business) }} of
                    {{ $entitlements->employeeLimit($business) ?? 'unlimited' }} allowed by your plan.
                </p>

                @if ($employees->isNotEmpty())
                    <ul class="mt-4 space-y-2">
                        @foreach ($employees as $employee)
                            <li class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm">
                                <span>
                                    <span class="font-medium text-slate-800">{{ $employee->user->name }}</span>
                                    <span class="text-slate-500">&middot; {{ $employee->user->email }}</span>
                                </span>
                                <span class="text-xs text-slate-500">
                                    {{ $employee->employee_code }} &middot; {{ $employee->branch?->name ?? 'No branch' }} &middot; {{ ucfirst($employee->status) }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($entitlements->canAddEmployee($business))
                    <form method="POST" action="{{ route('onboarding.employee') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                        @csrf
                        <div>
                            <label for="employee_name" class="block text-sm font-medium text-slate-700">Employee name</label>
                            <input id="employee_name" name="employee_name" type="text" required value="{{ old('employee_name') }}"
                                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        </div>
                        <div>
                            <label for="employee_email" class="block text-sm font-medium text-slate-700">Employee email</label>
                            <input id="employee_email" name="employee_email" type="email" required value="{{ old('employee_email') }}"
                                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        </div>
                        <div>
                            <label for="employee_role" class="block text-sm font-medium text-slate-700">Role</label>
                            <select id="employee_role" name="employee_role" required
                                    class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                                <option value="">Select a role</option>
                                @foreach ($roles as $role)
                                    <option value="{{ $role->slug }}" @selected(old('employee_role') === $role->slug)>{{ $role->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="employee_branch_id" class="block text-sm font-medium text-slate-700">Branch</label>
                            <select id="employee_branch_id" name="employee_branch_id" required
                                    class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                                <option value="">Select a branch</option>
                                @foreach ($accessibleBranches as $branch)
                                    <option value="{{ $branch->id }}" @selected((int) old('employee_branch_id') === $branch->id)>{{ $branch->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="employee_password" class="block text-sm font-medium text-slate-700">Password (optional)</label>
                            <input id="employee_password" name="employee_password" type="password" minlength="8"
                                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        </div>
                        <div>
                            <label for="employee_password_confirmation" class="block text-sm font-medium text-slate-700">Confirm password</label>
                            <input id="employee_password_confirmation" name="employee_password_confirmation" type="password" minlength="8"
                                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        </div>
                        <div class="sm:col-span-2">
                            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Send invitation</button>
                            <p class="mt-2 text-xs text-slate-500">A new account gets an email with a link to set a password only if no password is set here. Existing users keep their password.</p>
                        </div>
                    </form>
                @else
                    <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                        Your current plan does not allow more employees. Upgrade your plan to add more.
                    </p>
                @endif
            </section>

            {{-- 5. Catalog --}}
            <section id="catalog" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-center justify-between">
                    <h2 class="text-base font-semibold text-slate-900">5. Categories & products</h2>
                    @if (! empty($state['catalog']))
                        <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700">Done</span>
                    @endif
                </div>
                <p class="mt-1 text-sm text-slate-500">
                    Products: {{ $entitlements->productCount($business) }} of
                    {{ $entitlements->productLimit($business) ?? 'unlimited' }} allowed by your plan.
                </p>

                <div class="mt-4">
                    <h3 class="text-sm font-semibold text-slate-800">Categories</h3>
                    @if ($categories->isEmpty())
                        <p class="mt-1 text-sm text-slate-500">No categories yet.</p>
                    @else
                        <div class="mt-2 flex flex-wrap gap-2">
                            @foreach ($categories as $category)
                                <span class="rounded-full border border-slate-200 bg-slate-50 px-3 py-1 text-xs text-slate-700">
                                    {{ $category->name }} ({{ $category->products_count }})
                                </span>
                            @endforeach
                        </div>
                    @endif

                    <form method="POST" action="{{ route('onboarding.category') }}" class="mt-3 grid gap-3 sm:grid-cols-3">
                        @csrf
                        <div>
                            <label for="category_name" class="block text-sm font-medium text-slate-700">Category name</label>
                            <input id="category_name" name="category_name" type="text" required value="{{ old('category_name') }}"
                                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        </div>
                        <div>
                            <label for="category_description" class="block text-sm font-medium text-slate-700">Description (optional)</label>
                            <input id="category_description" name="category_description" type="text" value="{{ old('category_description') }}"
                                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        </div>
                        <div class="flex items-end">
                            <button type="submit" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-800 hover:bg-slate-50">Add category</button>
                        </div>
                    </form>
                </div>

                <div class="mt-6 border-t border-slate-100 pt-4">
                    <h3 class="text-sm font-semibold text-slate-800">Products</h3>
                    @if ($products->isEmpty())
                        <p class="mt-1 text-sm text-slate-500">No products yet.</p>
                    @else
                        <div class="mt-2 overflow-x-auto">
                            <table class="min-w-full text-left text-sm">
                                <thead class="text-xs uppercase text-slate-500">
                                    <tr>
                                        <th class="py-2 pr-4">Name</th>
                                        <th class="py-2 pr-4">SKU</th>
                                        <th class="py-2 pr-4">Category</th>
                                        <th class="py-2 pr-4 text-right">Selling price</th>
                                        <th class="py-2 text-right">Tax %</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($products as $product)
                                        <tr>
                                            <td class="py-2 pr-4 font-medium text-slate-800">{{ $product->name }}</td>
                                            <td class="py-2 pr-4 text-slate-600">{{ $product->sku }}</td>
                                            <td class="py-2 pr-4 text-slate-600">{{ $product->category?->name ?? '—' }}</td>
                                            <td class="py-2 pr-4 text-right text-slate-800">{{ $business->currency }} {{ number_format((float) $product->selling_price, 2) }}</td>
                                            <td class="py-2 text-right text-slate-600">{{ number_format((float) $product->tax_rate, 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    @if ($entitlements->canAddProduct($business))
                        <form method="POST" action="{{ route('onboarding.product') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                            @csrf
                            <div>
                                <label for="product_name" class="block text-sm font-medium text-slate-700">Product name</label>
                                <input id="product_name" name="product_name" type="text" required value="{{ old('product_name') }}"
                                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                            </div>
                            <div>
                                <label for="product_category_id" class="block text-sm font-medium text-slate-700">Category</label>
                                <select id="product_category_id" name="product_category_id"
                                        class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                                    <option value="">No category</option>
                                    @foreach ($categories as $category)
                                        <option value="{{ $category->id }}" @selected((int) old('product_category_id') === $category->id)>{{ $category->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="product_sku" class="block text-sm font-medium text-slate-700">SKU (optional)</label>
                                <input id="product_sku" name="product_sku" type="text" value="{{ old('product_sku') }}" placeholder="Leave blank to auto-generate"
                                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                            </div>
                            <div>
                                <label for="product_barcode" class="block text-sm font-medium text-slate-700">Barcode (optional)</label>
                                <input id="product_barcode" name="product_barcode" type="text" value="{{ old('product_barcode') }}"
                                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                            </div>
                            <div>
                                <label for="product_selling_price" class="block text-sm font-medium text-slate-700">Selling price ({{ $business->currency }})</label>
                                <input id="product_selling_price" name="product_selling_price" type="number" step="0.01" min="0" required value="{{ old('product_selling_price') }}"
                                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                            </div>
                            <div>
                                <label for="product_cost_price" class="block text-sm font-medium text-slate-700">Cost price (optional)</label>
                                <input id="product_cost_price" name="product_cost_price" type="number" step="0.01" min="0" value="{{ old('product_cost_price') }}"
                                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                            </div>
                            <div>
                                <label for="product_unit" class="block text-sm font-medium text-slate-700">Unit</label>
                                <input id="product_unit" name="product_unit" type="text" value="{{ old('product_unit', 'pcs') }}"
                                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                            </div>
                            <div>
                                <label for="product_tax_rate" class="block text-sm font-medium text-slate-700">Tax rate (%)</label>
                                <input id="product_tax_rate" name="product_tax_rate" type="number" step="0.01" min="0" max="100" value="{{ old('product_tax_rate', $settings->default_tax_rate) }}"
                                       class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                            </div>
                            <div class="sm:col-span-2">
                                <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Add product</button>
                            </div>
                        </form>
                    @else
                        <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                            Your current plan does not allow more products. Upgrade your plan to add more.
                        </p>
                    @endif
                </div>
            </section>
        </div>

        <div class="space-y-6">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:sticky lg:top-6">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500">Checklist</h2>
                <ul class="mt-3 space-y-2 text-sm">
                    @foreach ($steps as $key => $label)
                        <li class="flex items-center justify-between gap-3">
                            <a href="#{{ $key }}" class="text-slate-700 hover:underline">{{ $label }}</a>
                            @if (! empty($state[$key]))
                                <span class="text-xs font-medium text-emerald-700">Done</span>
                            @else
                                <span class="text-xs text-slate-400">To do</span>
                            @endif
                        </li>
                    @endforeach
                </ul>

                <form method="POST" action="{{ route('onboarding.complete') }}" class="mt-5">
                    @csrf
                    <button type="submit" class="w-full rounded-lg bg-orange-500 px-4 py-2 text-sm font-semibold text-white hover:bg-orange-600">
                        Finish setup
                    </button>
                    <p class="mt-2 text-xs text-slate-500">You can return to this wizard from the dashboard at any time.</p>
                </form>
            </div>
        </div>
    </div>
@push('scripts')
<script>
    (function () {
        var key = 'onboarding:scroll';
        document.addEventListener('submit', function () {
            try { sessionStorage.setItem(key, String(window.scrollY || 0)); } catch (e) {}
        }, true);
        window.addEventListener('DOMContentLoaded', function () {
            try {
                var value = sessionStorage.getItem(key);
                if (value !== null) {
                    window.scrollTo(0, parseInt(value, 10) || 0);
                    sessionStorage.removeItem(key);
                }
            } catch (e) {}
        });
    })();
</script>
@endpush

@endsection
