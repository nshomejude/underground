<x-admin.shell title="Edit Membership Tier" max-width="max-w-2xl">
    <form method="POST" action="{{ route('admin.membership-tiers.update', $tier->slug->value) }}" class="flex flex-col gap-6 rounded-adm border border-hairline bg-surface px-5 py-6 shadow-adm-xs sm:px-8 sm:py-8">
        @csrf
        @method('PUT')

        <x-admin.field name="name" label="Name" :value="$tier->name" />
        <x-admin.field name="slug" label="Slug" :value="$tier->slug->value" />
        <x-admin.textarea-field name="audience" label="Audience" rows="3" :value="$tier->audience" />
        <x-admin.select-field name="icon" label="Icon" :options="\App\Support\IconLibrary::NAMES" :value="$tier->icon" />
        <x-admin.field name="certificate_title" label="Certificate title" :value="$tier->certificateTitle" placeholder="{{ $tier->certificateTitle() }}" />
        <x-admin.field name="position" label="Position" type="number" :value="$tier->position" />
        <x-admin.checkbox-field name="self_apply" label="Open to public applications (untick for admin-assigned tiers such as Honorary/Special)" :checked="$tier->selfApply" />

        <fieldset class="flex flex-col gap-4 rounded-adm border border-hairline px-4 py-4">
            <legend class="px-1 text-[13px] font-semibold text-body">Public content (shown on /adhesion, /membership and the plans page)</legend>
            <p class="text-xs text-muted">Turnover band, short audience line and feature checklist. One feature per line (at most 8). Leave English empty to reuse French.</p>
            @foreach (['fr' => 'French', 'en' => 'English'] as $loc => $locName)
                <x-admin.field :name="'band_'.$loc" :label="'Band label ('.$locName.')'" :value="isset($tier) ? $tier->content()->raw($loc, 'band') : null" :required="false" placeholder="{{ $loc === 'fr' ? 'CA ≤ 10 millions FCFA' : 'Turnover ≤ 10 million FCFA' }}" />
                <x-admin.field :name="'audience_'.$loc" :label="'Audience line ('.$locName.')'" :value="isset($tier) ? $tier->content()->raw($loc, 'audience') : null" :required="false" />
                <x-admin.textarea-field :name="'features_'.$loc" :label="'Features ('.$locName.', one per line)'" rows="4" :required="false" :value="isset($tier) ? implode(PHP_EOL, $tier->content()->raw($loc, 'features') ?? []) : null" />
            @endforeach
        </fieldset>

        <div class="flex items-center gap-4 pt-2">
            <x-button variant="primary" type="submit">Save Changes</x-button>
            <a href="{{ route('admin.membership-tiers.index') }}" class="text-xs font-semibold uppercase tracking-wider text-muted hover:text-cream">Cancel</a>
        </div>
    </form>
</x-admin.shell>
