<x-admin.shell title="Redeem a Voucher" max-width="max-w-xl">
    @include('admin.benefits._nav')

    <form method="POST" action="{{ route('admin.benefits.redeem.store') }}" class="flex flex-col gap-6 rounded-adm border border-hairline bg-surface px-5 py-6 shadow-adm-xs sm:px-8 sm:py-8">
        @csrf
        <x-admin.field name="code" label="Voucher code" placeholder="FB-XXXX-XXXX" autocomplete="off" />
        <x-admin.field name="note" label="Note (optional)" :required="false" />
        <div><x-button variant="primary" type="submit">Redeem</x-button></div>
    </form>
</x-admin.shell>
