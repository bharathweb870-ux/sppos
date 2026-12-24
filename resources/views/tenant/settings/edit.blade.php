@extends('layouts.app')

@section('title', 'Business settings - '.$business->name)

@section('content')
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-slate-900">Business settings</h1>
        <p class="mt-1 text-sm text-slate-500">Business profile, logo, tax and invoice settings.</p>
    </div>

    @php($canManage = $tenantContext->hasPermission('settings.manage'))

    <div class="grid gap-6 xl:grid-cols-2">
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">Business profile & logo</h2>

            <div class="mt-4 flex items-center gap-4">
                @if ($settings->logo_path)
                    <img src="{{ route('business.logo') }}?v={{ md5($settings->logo_path) }}" alt="Business logo" class="h-16 w-16 rounded-xl border border-slate-200 object-contain">
                @else
                    <div class="flex h-16 w-16 items-center justify-center rounded-xl border border-dashed border-slate-300 text-xs text-slate-400">No logo</div>
                @endif
                <p class="text-sm text-slate-500">JPG, PNG or WebP. Maximum 2 MB. Shown only to your members.</p>
            </div>

            <form method="POST" action="{{ route('settings.profile') }}" enctype="multipart/form-data" class="mt-4 grid gap-4 sm:grid-cols-2">
                @csrf
                @method('PUT')

                <div class="sm:col-span-2">
                    <label for="business_name" class="block text-sm font-medium text-slate-700">Business name</label>
                    <input id="business_name" name="business_name" type="text" required value="{{ old('business_name', $business->name) }}"
                           @disabled(! $canManage)
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none disabled:bg-slate-50">
                </div>
                <div>
                    <label for="mobile" class="block text-sm font-medium text-slate-700">Mobile number</label>
                    <input id="mobile" name="mobile" type="text" value="{{ old('mobile', $business->mobile) }}"
                           @disabled(! $canManage)
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none disabled:bg-slate-50">
                </div>
                <div>
                    <label for="address" class="block text-sm font-medium text-slate-700">Address</label>
                    <input id="address" name="address" type="text" value="{{ old('address', $business->address) }}"
                           @disabled(! $canManage)
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none disabled:bg-slate-50">
                </div>
                <div>
                    <label for="currency" class="block text-sm font-medium text-slate-700">Currency</label>
                    <select id="currency" name="currency" required @disabled(! $canManage)
                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none disabled:bg-slate-50">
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
                    <select id="timezone" name="timezone" required @disabled(! $canManage)
                            class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none disabled:bg-slate-50">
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
                    <input id="logo" name="logo" type="file" accept=".jpg,.jpeg,.png,.webp" @disabled(! $canManage)
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-sm disabled:bg-slate-50">
                </div>
                @if ($canManage)
                    <div class="sm:col-span-2">
                        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save profile</button>
                    </div>
                @endif
            </form>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h2 class="text-base font-semibold text-slate-900">Tax, invoice & receipt</h2>

            <form method="POST" action="{{ route('settings.tax') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                @csrf
                @method('PUT')

                <label class="flex items-center gap-2 text-sm text-slate-700 sm:col-span-2">
                    <input type="checkbox" name="tax_enabled" value="1" @checked(old('tax_enabled', $settings->tax_enabled)) @disabled(! $canManage)
                           class="rounded border-slate-300">
                    Charge tax on sales
                </label>
                <div>
                    <label for="default_tax_rate" class="block text-sm font-medium text-slate-700">Default tax rate (%)</label>
                    <input id="default_tax_rate" name="default_tax_rate" type="number" step="0.01" min="0" max="100" required
                           value="{{ old('default_tax_rate', $settings->default_tax_rate) }}" @disabled(! $canManage)
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none disabled:bg-slate-50">
                </div>
                <div>
                    <label for="invoice_prefix" class="block text-sm font-medium text-slate-700">Invoice prefix</label>
                    <input id="invoice_prefix" name="invoice_prefix" type="text" maxlength="10"
                           value="{{ old('invoice_prefix', $settings->invoice_prefix) }}" @disabled(! $canManage)
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none disabled:bg-slate-50">
                </div>
                <div class="sm:col-span-2">
                    <label for="receipt_footer" class="block text-sm font-medium text-slate-700">Receipt footer</label>
                    <input id="receipt_footer" name="receipt_footer" type="text" maxlength="255"
                           value="{{ old('receipt_footer', $settings->receipt_footer) }}" @disabled(! $canManage)
                           placeholder="Thank you for your purchase"
                           class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none disabled:bg-slate-50">
                </div>

                @if ($canManage)
                    <div class="sm:col-span-2">
                        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save tax settings</button>
                    </div>
                @else
                    <p class="text-xs text-slate-500 sm:col-span-2">Your role can view these settings but cannot change them.</p>
                @endif
            </form>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm xl:col-span-2">
            <h2 class="text-base font-semibold text-slate-900">Inventory, batches &amp; recipe rules</h2>
            <p class="mt-1 text-sm text-slate-500">Controls negative stock, batch deduction order, expired batch sales, transfer approvals and recipe ingredient timing.</p>
            <form method="POST" action="{{ route('settings.inventory') }}" class="mt-4 grid gap-4 sm:grid-cols-3">
                @csrf
                @method('PUT')
                <label class="flex items-center gap-2 text-sm text-slate-700">
                    <input type="hidden" name="allow_negative_stock" value="0">
                    <input type="checkbox" name="allow_negative_stock" value="1" @checked(old('allow_negative_stock', $settings->allow_negative_stock)) @disabled(! $canManage) class="rounded border-slate-300">
                    Allow negative stock
                </label>
                <label class="flex items-center gap-2 text-sm text-slate-700">
                    <input type="hidden" name="allow_expired_sale" value="0">
                    <input type="checkbox" name="allow_expired_sale" value="1" @checked(old('allow_expired_sale', $settings->allow_expired_sale)) @disabled(! $canManage) class="rounded border-slate-300">
                    Allow selling expired batches
                </label>
                <label class="flex items-center gap-2 text-sm text-slate-700">
                    <input type="hidden" name="require_transfer_approval" value="0">
                    <input type="checkbox" name="require_transfer_approval" value="1" @checked(old('require_transfer_approval', $settings->require_transfer_approval ?? true)) @disabled(! $canManage) class="rounded border-slate-300">
                    Require warehouse transfer approval
                </label>
                <div>
                    <label for="stock_deduction_method" class="block text-sm font-medium text-slate-700">Batch deduction method</label>
                    <select id="stock_deduction_method" name="stock_deduction_method" @disabled(! $canManage) class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:bg-slate-50">
                        <option value="fefo" @selected(old('stock_deduction_method', $settings->stock_deduction_method ?? 'fefo') === 'fefo')>FEFO (first expiry, first out)</option>
                        <option value="fifo" @selected(old('stock_deduction_method', $settings->stock_deduction_method) === 'fifo')>FIFO (first in, first out)</option>
                    </select>
                </div>
                <div>
                    <label for="recipe_deduction_timing" class="block text-sm font-medium text-slate-700">Recipe ingredient deduction</label>
                    <select id="recipe_deduction_timing" name="recipe_deduction_timing" @disabled(! $canManage) class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm disabled:bg-slate-50">
                        <option value="at_sale" @selected(old('recipe_deduction_timing', $settings->recipe_deduction_timing ?? 'at_sale') === 'at_sale')>At sale completion</option>
                        <option value="on_kitchen_complete" @selected(old('recipe_deduction_timing', $settings->recipe_deduction_timing) === 'on_kitchen_complete')>On kitchen complete (manual)</option>
                    </select>
                </div>
                @if ($canManage)
                    <div class="flex items-end sm:col-span-3">
                        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-700">Save inventory settings</button>
                    </div>
                @endif
            </form>
        </section>
    </div>
@endsection
