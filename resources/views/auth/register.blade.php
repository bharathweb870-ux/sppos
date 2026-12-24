@extends('layouts.guest')

@section('title', 'Create your business - '.config('app.name'))
@section('card-width', 'max-w-2xl')

@section('content')
    <h1 class="text-xl font-semibold text-[#0D1B6F]">Create your business workspace</h1>
    <p class="mt-1 text-sm text-slate-500">Start with a free trial. You can change these details later.</p>

    @if ($errors->any())
        <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <ul class="list-inside list-disc space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ url('/register') }}" class="mt-6 grid gap-4 sm:grid-cols-2">
        @csrf
        <input type="hidden" name="registration_token" value="{{ old('registration_token', $registrationToken) }}">

        <div>
            <label for="business_name" class="block text-sm font-medium text-slate-700">Business name</label>
            <input id="business_name" name="business_name" type="text" required value="{{ old('business_name') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#FF6B00] focus:outline-none">
        </div>

        <div>
            <label for="business_category_id" class="block text-sm font-medium text-slate-700">Business category</label>
            <select id="business_category_id" name="business_category_id" required
                    class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-[#FF6B00] focus:outline-none">
                <option value="">Select a category</option>
                @foreach ($businessCategories as $category)
                    <option value="{{ $category->id }}" @selected((int) old('business_category_id') === $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="business_type_id" class="block text-sm font-medium text-slate-700">Business type</label>
            <select id="business_type_id" name="business_type_id" required
                    class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-[#FF6B00] focus:outline-none">
                <option value="">Select a category first</option>
                @foreach ($businessTypes as $type)
                    <option value="{{ $type->id }}"
                            data-category="{{ $type->business_category_id }}"
                            data-template="{{ $type->posTemplate?->name }}"
                            data-template-key="{{ $type->posTemplate?->key }}"
                            @selected((int) old('business_type_id') === $type->id)
                            @if ((int) old('business_category_id') !== $type->business_category_id) hidden disabled @endif>
                        {{ $type->name }}
                    </option>
                @endforeach
            </select>
            <p id="template-hint" class="mt-1 text-xs text-slate-500">Select a business type to see the recommended POS template.</p>
        </div>

        <div>
            <label for="owner_name" class="block text-sm font-medium text-slate-700">Owner name</label>
            <input id="owner_name" name="owner_name" type="text" required value="{{ old('owner_name') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#FF6B00] focus:outline-none">
        </div>

        <div>
            <label for="email" class="block text-sm font-medium text-slate-700">Email</label>
            <input id="email" name="email" type="email" required value="{{ old('email') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#FF6B00] focus:outline-none">
        </div>

        <div>
            <label for="mobile" class="block text-sm font-medium text-slate-700">Mobile number</label>
            <input id="mobile" name="mobile" type="text" required value="{{ old('mobile') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#FF6B00] focus:outline-none">
        </div>

        <div>
            <label for="country" class="block text-sm font-medium text-slate-700">Country</label>
            <input id="country" name="country" type="text" required value="{{ old('country') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#FF6B00] focus:outline-none">
        </div>

        <div class="sm:col-span-2">
            <label for="address" class="block text-sm font-medium text-slate-700">Address</label>
            <input id="address" name="address" type="text" required value="{{ old('address') }}"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#FF6B00] focus:outline-none">
        </div>

        <div>
            <label for="currency" class="block text-sm font-medium text-slate-700">Currency</label>
            <select id="currency" name="currency" required
                    class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-[#FF6B00] focus:outline-none">
                @foreach ($currencies as $currency)
                    <option value="{{ $currency }}" @selected(old('currency', 'USD') === $currency)>{{ $currency }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="timezone" class="block text-sm font-medium text-slate-700">Time zone</label>
            <select id="timezone" name="timezone" required
                    class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-[#FF6B00] focus:outline-none">
                @foreach ($timezones as $timezone)
                    <option value="{{ $timezone }}" @selected(old('timezone', 'UTC') === $timezone)>{{ $timezone }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
            <input id="password" name="password" type="password" required autocomplete="new-password"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#FF6B00] focus:outline-none">
        </div>

        <div>
            <label for="password_confirmation" class="block text-sm font-medium text-slate-700">Confirm password</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"
                   class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-[#FF6B00] focus:outline-none">
        </div>

        <div class="sm:col-span-2">
            <button type="submit" class="w-full rounded-lg bg-[#FF6B00] px-4 py-2.5 text-sm font-semibold text-white hover:bg-orange-600">
                Create workspace
            </button>
        </div>
    </form>

    <p class="mt-4 text-center text-sm text-slate-500">
        Already have an account?
        <a href="{{ route('login') }}" class="font-medium text-[#FF6B00] underline">Sign in</a>
    </p>

    <script>
        (function () {
            const category = document.getElementById('business_category_id');
            const type = document.getElementById('business_type_id');
            const hint = document.getElementById('template-hint');
            if (!category || !type) return;

            function updateTemplateHint() {
                const selected = type.options[type.selectedIndex];
                const name = selected ? selected.getAttribute('data-template') : '';
                if (!hint) return;
                if (!selected || !selected.value) {
                    hint.textContent = 'Select a business type to see the recommended POS template.';
                } else if (name) {
                    hint.textContent = 'Recommended POS template: ' + name;
                } else {
                    hint.textContent = 'A default POS template will be used.';
                }
            }

            function filterTypes(preserveSelection) {
                const categoryId = category.value;
                let selectedVisible = false;

                Array.from(type.options).forEach(function (option) {
                    if (!option.value) return;
                    const matches = option.getAttribute('data-category') === categoryId;
                    option.hidden = !matches;
                    option.disabled = !matches;
                    if (matches && option.selected) selectedVisible = true;
                });

                if (!preserveSelection || !selectedVisible) {
                    type.value = '';
                }

                if (categoryId && type.options[0]) {
                    type.options[0].textContent = 'Select a business type';
                }

                updateTemplateHint();
            }

            category.addEventListener('change', function () {
                filterTypes(false);
            });
            type.addEventListener('change', updateTemplateHint);

            filterTypes(true);
        })();
    </script>
@endsection
