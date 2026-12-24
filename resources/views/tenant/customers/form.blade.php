@extends($layout ?? 'layouts.app')
@section('title', ($customer ? 'Edit customer' : 'New customer').' - '.$business->name)
@section('content')
<h1 class="mb-4 text-2xl font-semibold text-slate-900">{{ $customer ? 'Edit customer: '.$customer->name : 'New customer' }}</h1>
<form method="POST" action="{{ $customer ? route('customers.update', $customer) : route('customers.store') }}" class="max-w-2xl space-y-4 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
@csrf
@if ($customer) @method('PUT') @endif
<div><label class="block text-sm font-medium text-slate-700">Name</label><input name="name" value="{{ old('name', $customer->name ?? '') }}" required class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Mobile</label><input name="mobile" value="{{ old('mobile', $customer->mobile ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Email</label><input name="email" type="email" value="{{ old('email', $customer->email ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div><label class="block text-sm font-medium text-slate-700">Address</label><input name="address" value="{{ old('address', $customer->address ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        <div><label class="block text-sm font-medium text-slate-700">Customer group</label><input name="customer_group" value="{{ old('customer_group', $customer->customer_group ?? '') }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
        <div><label class="block text-sm font-medium text-slate-700">Price list</label><select name="price_list_id" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"><option value="">Default pricing</option>@foreach (($priceLists ?? collect()) as $list)<option value="{{ $list->id }}" @selected((int) old('price_list_id', $customer->price_list_id ?? 0) === $list->id)>{{ $list->name }}</option>@endforeach</select></div>
<div><label class="block text-sm font-medium text-slate-700">Credit limit</label><input name="credit_limit" type="number" step="0.01" value="{{ old('credit_limit', $customer->credit_limit ?? 0) }}" class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"></div>
<div class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $customer->is_active ?? true)) id="is_active"><label for="is_active" class="text-sm text-slate-700">Active</label></div>
<div class="flex gap-2"><button class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">Save</button><a href="{{ route('customers.index') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700">Cancel</a></div>
</form>
@endsection