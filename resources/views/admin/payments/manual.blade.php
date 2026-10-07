<x-admin.shell title="Record Manual Payment" max-width="max-w-3xl">
    <form method="POST" action="{{ route('admin.payments.manual.store') }}" enctype="multipart/form-data"
          class="flex flex-col gap-4 rounded-adm border border-hairline bg-surface px-5 py-6 shadow-adm-xs sm:px-8 sm:py-8">
        @csrf
        <x-admin.select-field name="purpose" label="Purpose" :options="array_combine($purposes, array_map(fn ($p) => ucfirst(str_replace('_', ' ', $p)), $purposes))" />
        <x-admin.field name="payable_type" label="Payable type (e.g. dues_invoice, project)" />
        <x-admin.field name="payable_id" label="Payable id" />
        <x-admin.field name="payer_user_id" label="Member user id (optional)" type="number" :required="false" />
        <x-admin.field name="amount_minor" label="Amount (XAF)" type="number" />
        <x-admin.field name="currency" label="Currency" value="XAF" />
        <x-admin.select-field name="method" label="Method" :options="['cash' => 'Cash', 'bank_transfer' => 'Bank transfer']" />
        <x-admin.field name="external_reference" label="Bank or receipt reference (optional)" :required="false" />
        <x-admin.textarea-field name="reason" label="Reason" rows="3" />
        <div class="flex flex-col gap-1.5">
            <label for="attachment" class="text-[13px] font-medium text-body">Evidence (PDF, JPG or PNG, max 10 MB)</label>
            <input type="file" name="attachment" id="attachment" required accept=".pdf,.jpg,.jpeg,.png" class="text-sm text-body">
            @error('attachment')<p class="text-xs text-danger">{{ $message }}</p>@enderror
        </div>
        <div><x-button variant="primary" type="submit">Record payment</x-button></div>
    </form>
</x-admin.shell>
