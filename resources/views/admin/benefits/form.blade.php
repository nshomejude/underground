@php $editing = $benefit->exists; @endphp
<x-admin.shell :title="$editing ? 'Edit Benefit' : 'New Benefit'" max-width="max-w-3xl">
    @include('admin.benefits._nav')

    @if ($partners === [])
        <p class="mb-4 text-sm text-warning">Create a <a class="underline" href="{{ route('admin.benefit-partners.create') }}">partner</a> first.</p>
    @endif

    <form method="POST" action="{{ $editing ? route('admin.benefits.update', $benefit->id) : route('admin.benefits.store') }}" class="flex flex-col gap-6 rounded-adm border border-hairline bg-surface px-5 py-6 shadow-adm-xs sm:px-8 sm:py-8">
        @csrf
        @if ($editing) @method('PUT') @endif

        <div class="flex flex-col gap-1.5">
            <label for="partner_id" class="text-[13px] font-medium text-body">Partner</label>
            <select name="partner_id" id="partner_id" required class="rounded-adm border border-hairline bg-surface px-3 py-2 text-sm text-cream">
                @foreach ($partners as $id => $name)
                    <option value="{{ $id }}" @selected((int) old('partner_id', $benefit->partner_id) === $id)>{{ $name }}</option>
                @endforeach
            </select>
            @error('partner_id') <p class="text-xs text-danger">{{ $message }}</p> @enderror
        </div>
        <x-admin.field name="title" label="Title" :value="$benefit->title" />
        <x-admin.field name="slug" label="Slug" :value="$benefit->slug" placeholder="ten-percent-off-freight" />
        <x-admin.field name="category" label="Category" :value="$benefit->category" placeholder="logistics" />
        <x-admin.field name="summary" label="Summary" :value="$benefit->summary" />
        <x-admin.textarea-field name="description" label="Description" :value="$benefit->description" :required="false" rows="4" />
        <x-admin.textarea-field name="terms" label="Terms" :value="$benefit->terms" :required="false" rows="3" />
        <div class="flex flex-col gap-1.5">
            <label for="kind" class="text-[13px] font-medium text-body">Kind</label>
            <select name="kind" id="kind" class="rounded-adm border border-hairline bg-surface px-3 py-2 text-sm text-cream">
                @foreach (\Interfaces\Http\Web\Benefits\BenefitAdminController::KINDS as $kind)
                    <option value="{{ $kind }}" @selected(old('kind', $benefit->kind) === $kind)>{{ str_replace('_', ' ', $kind) }}</option>
                @endforeach
            </select>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-admin.field name="value" label="Value (percent, or amount in minor units)" type="number" :value="$benefit->value" :required="false" />
            <x-admin.field name="currency" label="Currency" :value="$benefit->currency" />
            <x-admin.field name="min_tier_rank" label="Minimum tier rank (1-3)" type="number" :value="$benefit->min_tier_rank" />
            <x-admin.field name="per_member_limit" label="Per-member cap" type="number" :value="$benefit->per_member_limit" :required="false" />
            <x-admin.field name="total_limit" label="Total cap" type="number" :value="$benefit->total_limit" :required="false" />
            <x-admin.field name="starts_at" label="Starts" type="datetime-local" :value="$benefit->starts_at?->format('Y-m-d\TH:i')" :required="false" />
            <x-admin.field name="ends_at" label="Ends" type="datetime-local" :value="$benefit->ends_at?->format('Y-m-d\TH:i')" :required="false" />
        </div>
        <label class="flex items-center gap-2 text-sm text-body">
            <input type="hidden" name="requires_good_standing" value="0">
            <input type="checkbox" name="requires_good_standing" value="1" @checked(old('requires_good_standing', $benefit->requires_good_standing))>
            Requires good standing (dues paid)
        </label>

        <div class="flex items-center gap-4 pt-2">
            <x-button variant="primary" type="submit">{{ $editing ? 'Save benefit' : 'Create benefit' }}</x-button>
            <a href="{{ route('admin.benefits.index') }}" class="text-xs font-semibold uppercase tracking-wider text-muted hover:text-cream">Cancel</a>
        </div>
    </form>
</x-admin.shell>
