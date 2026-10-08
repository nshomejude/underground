@php
    use App\Support\Format;

    $legalForms = (array) config('companies.legal_forms', []);
@endphp

<section class="fx-admin-card fx-am-card">
    <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.company.title') }}</h2>
        @if ($company && Route::has('admin.companies.show'))
            <a class="fx-am-btn fx-am-btn--sm" href="{{ route('admin.companies.show', $company->id) }}">{{ __('admin_member.actions.view_company') }}</a>
        @endif
    </header>
    @if ($company)
        <dl class="fx-am-kv fx-am-kv--cols">
            <dt>{{ __('admin_member.company.legal_name') }}</dt><dd>{{ $company->legal_name }}</dd>
            <dt>{{ __('admin_member.company.trade_name') }}</dt><dd>{{ $company->trade_name ?: '—' }}</dd>
            <dt>{{ __('admin_member.company.rccm') }}</dt><dd>{{ $company->registration_number ?: '—' }}</dd>
            <dt>{{ __('admin_member.company.niu') }}</dt><dd>{{ $company->tax_id_last4 ? __('admin_member.company.ending', ['last4' => $company->tax_id_last4]) : '—' }}</dd>
            <dt>{{ __('admin_member.company.legal_form') }}</dt><dd>{{ $legalForms[$company->legal_form] ?? ($company->legal_form ?: '—') }}</dd>
            <dt>{{ __('admin_member.company.sector') }}</dt><dd>{{ collect($company->sectorList())->pluck('name')->implode(', ') ?: '—' }}</dd>
            <dt>{{ __('admin_member.company.size') }}</dt><dd>{{ $company->size_band ?: '—' }}</dd>
            <dt>{{ __('admin_member.company.employees') }}</dt><dd>{{ $company->employees_count !== null ? Format::number($company->employees_count) : '—' }}</dd>
            <dt>{{ __('admin_member.company.founded') }}</dt><dd>{{ $company->founded_year ?? '—' }}</dd>
            <dt>{{ __('admin_member.strip.region') }}</dt><dd>{{ $company->regionName() ?? '—' }}</dd>
            <dt>{{ __('admin_member.company.city') }}</dt><dd>{{ $company->city ?: '—' }}</dd>
            <dt>{{ __('admin_member.company.address') }}</dt><dd>{{ $company->address ?: '—' }}</dd>
            <dt>{{ __('admin_member.company.website') }}</dt><dd>{{ $company->website ?: '—' }}</dd>
            <dt>{{ __('admin_member.company.email') }}</dt><dd>{{ $company->email ?: '—' }}</dd>
            <dt>{{ __('admin_member.company.phone') }}</dt><dd>{{ $company->phone ?: '—' }}</dd>
            <dt>{{ __('admin_member.company.status') }}</dt><dd><span class="fx-am-pill fx-am-pill--{{ $tone($company->status) }}">{{ ucfirst((string) $company->status) }}</span></dd>
            <dt>{{ __('admin_member.company.public_profile') }}</dt><dd>{{ $company->public_listing ? __('admin_member.company.published') : __('admin_member.company.unpublished') }}</dd>
        </dl>
        @if ($company->description)
            <p class="fx-am-prose">{{ $company->description }}</p>
        @endif
    @else
        <p class="fx-am-empty">{{ __('admin_member.company.none') }}</p>
    @endif
</section>
