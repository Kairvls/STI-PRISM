@extends($procurementLayout ?? 'layouts.purchaser-layout')

@section('page-title', 'New Online Supplier')
@section('page-subtitle', 'New online supplier.')

@section('content')
<div class="mx-auto max-w-3xl">
    <form method="POST" action="{{ route(($pp ?? 'purchaser').'.suppliers.store') }}" class="pur-card space-y-6 p-6">
        @csrf
        <input type="hidden" name="supplier_store_type" value="Online Store">

        <div>
            <label class="text-xs font-medium text-gray-500">App Used <span class="text-red-500">*</span></label>
            <input type="text" name="app_used" maxlength="{{ \App\Support\InputLimits::NAME }}" class="pur-input mt-1" required>
        </div>

        <div>
            <label class="text-xs font-medium text-gray-500">Shop Name <span class="text-red-500">*</span></label>
            <input type="text" name="shop_name" maxlength="{{ \App\Support\InputLimits::NAME }}" class="pur-input mt-1" required>
        </div>

        <div>
            <label class="text-xs font-medium text-gray-500">Check Name</label>
            <input type="text" name="supplier_check_name" value="{{ old('supplier_check_name') }}" maxlength="{{ \App\Support\InputLimits::NAME }}" placeholder="e.g. Mandaue Foam for Office Chairs" class="pur-input mt-1">
            @error('supplier_check_name')
                <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p>
            @enderror
            <p class="mt-1 text-[11px] text-slate-400">Printed as the Payee on Direct Payment and Cash Installment. Leave blank to use the supplier name.</p>
        </div>

        <div class="grid gap-3 lg:grid-cols-2">
            <div>
                <label class="text-xs font-medium text-gray-500">Contact Person</label>
                <input type="text" name="contact_person" value="{{ old('contact_person') }}" maxlength="{{ \App\Support\InputLimits::NAME }}" class="pur-input mt-1">
            </div>
            <div>
                <label class="text-xs font-medium text-gray-500">Email</label>
                <input type="email" name="email_address" value="{{ old('email_address') }}" maxlength="{{ \App\Support\InputLimits::EMAIL }}" class="pur-input mt-1">
            </div>
        </div>

        <div>
            <label class="text-xs font-medium text-gray-500">Contact Number</label>
            @include('partials.phone-input', [
                'name' => 'contact_number',
                'value' => old('contact_number'),
                'id' => 'create-online-supplier-contact-number',
                'inputClass' => 'phone-input--pur pur-input mt-1',
            ])
        </div>

        <div>
            <label class="text-xs font-medium text-gray-500">Store URL</label>
            <input type="text" name="store_url" maxlength="{{ \App\Support\InputLimits::NAME }}" class="pur-input mt-1" placeholder="https://shopee.ph/shop/...">
        </div>

        <div>
            <label class="text-xs font-medium text-gray-500">Seller / Store ID</label>
            <input type="text" name="seller_id" maxlength="{{ \App\Support\InputLimits::SHORT }}" class="pur-input mt-1" placeholder="Platform seller or store ID">
        </div>

        <div>
            <label class="text-xs font-medium text-gray-500">Operating Hours</label>
            <input type="text" name="operating_hours" value="{{ old('operating_hours') }}" placeholder="e.g. Mon–Sun 8:00 AM – 10:00 PM" maxlength="255" class="pur-input mt-1">
        </div>

        <div class="flex justify-end gap-2">
            <a href="{{ route(($pp ?? 'purchaser').'.suppliers.index') }}" class="pur-btn-secondary">Cancel</a>
            <button type="submit" class="pur-btn-primary">Create supplier</button>
        </div>
    </form>
</div>
@endsection
