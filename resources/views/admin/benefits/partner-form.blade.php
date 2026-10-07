@php $editing = $partner->exists; @endphp
<x-admin.shell :title="$editing ? 'Edit Partner' : 'New Partner'" max-width="max-w-2xl">
    @include('admin.benefits._nav')

    <form method="POST" action="{{ $editing ? route('admin.benefit-partners.update', $partner->id) : route('admin.benefit-partners.store') }}" class="flex flex-col gap-6 rounded-adm border border-hairline bg-surface px-5 py-6 shadow-adm-xs sm:px-8 sm:py-8">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-admin.field name="name" label="Name" :value="$partner->name" />
        <x-admin.field name="slug" label="Slug" :value="$partner->slug" />
        <x-admin.field name="website" label="Website" type="url" :value="$partner->website" :required="false" />
        <x-admin.field name="contact_email" label="Contact email" type="email" :value="$partner->contact_email" :required="false" />
        <x-admin.textarea-field name="description" label="Description" :value="$partner->description" :required="false" rows="3" />
        <x-admin.field name="operator_email" label="Operator account email (may redeem vouchers)" type="email" :value="$operator" :required="false" />
        <label class="flex items-center gap-2 text-sm text-body">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $partner->is_active))>
            Active
        </label>

        <div class="flex items-center gap-4 pt-2">
            <x-button variant="primary" type="submit">{{ $editing ? 'Save partner' : 'Create partner' }}</x-button>
            <a href="{{ route('admin.benefit-partners.index') }}" class="text-xs font-semibold uppercase tracking-wider text-muted hover:text-cream">Cancel</a>
        </div>
    </form>
</x-admin.shell>
