@php
    use App\Support\Format;

    $app = $member->application;
    $rep = $member->people()->first();
    $identity = $member->representativeIdentity();
    $health = $member->health();
    $applicable = array_filter($health, static fn ($v): bool => $v !== null);
    $timeline = $member->timeline();
    $activity = $member->activity(6);
    $actors = $member->actorNames($activity);
    $docs = $member->documents(5);
    $audit = $member->auditInfo();
    $expires = $member->expiresAt();
    $dash = __('admin_member.dash');
    $sectors = $company?->sectorList() ?? [];
    $legalForms = (array) config('companies.legal_forms', []);
    $companyVerified = (bool) $member->user?->isCompanyVerified();
@endphp

<div class="fx-am-grid fx-am-grid--top">
    {{-- Member information --}}
    <section class="fx-admin-card fx-am-card">
        <header class="fx-am-card__head">
            <h2 class="fx-am-card__title">{{ __('admin_member.info.title') }}</h2>
            <button type="button" class="fx-am-btn fx-am-btn--sm" data-fx-am-open="fx-am-dlg-category"><x-icon name="settings" class="h-3.5 w-3.5" /> {{ __('admin_member.info.edit') }}</button>
        </header>
        <dl class="fx-am-kv">
            <dt>{{ __('admin_member.member_id') }}</dt><dd class="fx-admin-mono">{{ $app->member_id ?? $dash }}</dd>
            <dt>{{ __('admin_member.strip.category') }}</dt><dd>{{ $member->tierName() ?: $dash }}</dd>
            <dt>{{ __('admin_member.info.status') }}</dt><dd><span class="fx-am-pill fx-am-pill--{{ $tone($standing) }}">{{ __('admin_member.standing_short.'.$standing) }}</span></dd>
            <dt>{{ __('admin_member.info.admission') }}</dt><dd>{{ Format::date($member->memberSince()) }}</dd>
            <dt>{{ __('admin_member.info.validity') }}</dt><dd>{{ $expires ? Format::date($member->memberSince()).' – '.Format::date($expires) : $dash }}</dd>
            <dt>{{ __('admin_member.info.renewal') }}</dt><dd>{{ __('admin_member.info.renewal_annual') }}</dd>
            <dt>{{ __('admin_member.info.office') }}</dt><dd>{{ $member->regionalOffice() ?? __('admin_member.info.no_office') }}</dd>
            <dt>{{ __('admin_member.info.source') }}</dt><dd>{{ __('admin_member.info.source_online', ['reference' => $ref]) }}</dd>
            <dt>{{ __('admin_member.strip.manager') }}</dt>
            <dd>
                @if ($member->manager)
                    <span class="fx-am-person"><span class="fx-am-avatar">{{ mb_strtoupper(mb_substr($member->manager->name, 0, 1)) }}</span>{{ $member->manager->name }}</span>
                @else
                    <button type="button" class="fx-am-link" data-fx-am-open="fx-am-dlg-manager">{{ __('admin_member.strip.unassigned') }}</button>
                @endif
            </dd>
        </dl>
    </section>

    {{-- Company snapshot --}}
    <section class="fx-admin-card fx-am-card">
        <header class="fx-am-card__head">
            <h2 class="fx-am-card__title">{{ __('admin_member.company.title') }}</h2>
            @if ($company)
                <a class="fx-am-btn fx-am-btn--sm" href="{{ $tabUrl('company') }}">{{ __('admin_member.company.view') }}</a>
            @endif
        </header>
        @if ($company)
            <dl class="fx-am-kv">
                <dt>{{ __('admin_member.company.legal_name') }}</dt><dd>{{ $company->legal_name }}</dd>
                <dt>{{ __('admin_member.company.trade_name') }}</dt><dd>{{ $company->trade_name ?: $dash }}</dd>
                <dt>{{ __('admin_member.company.rccm') }}</dt><dd>{{ $company->registration_number ?: $dash }} @if ($company->registration_number && $companyVerified)<span class="fx-am-pill fx-am-pill--green">{{ __('admin_member.verified') }}</span>@endif</dd>
                <dt>{{ __('admin_member.company.niu') }}</dt><dd>{{ $company->tax_id_last4 ? '••••'.$company->tax_id_last4 : $dash }} @if ($company->tax_id_last4 && $companyVerified)<span class="fx-am-pill fx-am-pill--green">{{ __('admin_member.verified') }}</span>@endif</dd>
                <dt>{{ __('admin_member.company.legal_form') }}</dt><dd>{{ $legalForms[$company->legal_form] ?? ($company->legal_form ?: $dash) }}</dd>
                <dt>{{ __('admin_member.company.sector') }}</dt><dd>{{ collect($sectors)->pluck('name')->implode(', ') ?: $dash }}</dd>
                <dt>{{ __('admin_member.company.city') }}</dt><dd>{{ $company->city ?: $dash }}</dd>
                <dt>{{ __('admin_member.strip.region') }}</dt><dd>{{ $company->regionName() ?? $dash }}</dd>
                <dt>{{ __('admin_member.company.employees') }}</dt><dd>{{ $company->employees_count !== null ? Format::number($company->employees_count) : ($company->size_band ?: $dash) }}</dd>
                <dt>{{ __('admin_member.company.public_profile') }}</dt>
                <dd>
                    <span class="fx-am-pill fx-am-pill--{{ $company->public_listing ? 'green' : 'neutral' }}">{{ $company->public_listing ? __('admin_member.company.published') : __('admin_member.company.unpublished') }}</span>
                    @if ($company->public_listing && Route::has('companies.show'))
                        <a class="fx-am-link" href="{{ route('companies.show', $company->slug) }}" target="_blank" rel="noopener">{{ __('admin_member.company.view_profile') }}</a>
                    @endif
                </dd>
            </dl>
        @else
            <p class="fx-am-empty">{{ __('admin_member.company.none') }}</p>
        @endif
    </section>

    {{-- Authorised representative --}}
    <section class="fx-admin-card fx-am-card">
        <header class="fx-am-card__head">
            <h2 class="fx-am-card__title">{{ __('admin_member.rep.title') }}</h2>
            <a class="fx-am-btn fx-am-btn--sm" href="{{ $tabUrl('representatives') }}">{{ __('admin_member.rep.view_all') }}</a>
        </header>
        @php($repName = $rep?->full_name ?? $app->applicant_name)
        <div class="fx-am-rep">
            <span class="fx-am-rep__photo" aria-hidden="true">{{ mb_strtoupper(mb_substr((string) $repName, 0, 1)) }}</span>
            <div>
                <p class="fx-am-rep__name">{{ $repName }}</p>
                <p class="fx-am-rep__title">{{ $rep?->title ?? $rep?->role ?? __('admin_member.rep.account_holder') }}</p>
                @if ($identity)
                    <span class="fx-am-pill fx-am-pill--green">{{ __('admin_member.verified') }}</span>
                @else
                    <span class="fx-am-pill fx-am-pill--neutral">{{ __('admin_member.not_verified') }}</span>
                @endif
            </div>
        </div>
        <ul class="fx-am-contact">
            <li><x-icon name="mail" class="h-4 w-4" /> {{ $rep?->email ?? $app->email }}</li>
            <li><x-icon name="phone" class="h-4 w-4" /> {{ $rep?->phone ?? $app->phone ?? $dash }}</li>
            <li><x-icon name="id-card" class="h-4 w-4" /> {{ __('admin_member.rep.national_id') }}: {{ $identity ? '••••'.$identity->document_number_last4 : $dash }}</li>
            <li><x-icon name="calendar" class="h-4 w-4" /> {{ __('admin_member.rep.id_expiry') }}: {{ $identity?->document_expiry ? Format::date($identity->document_expiry) : $dash }}</li>
        </ul>
    </section>

    {{-- Actions column --}}
    <div class="fx-am-side">
        <section class="fx-admin-card fx-am-card">
            <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.actions.title') }}</h2></header>
            <div class="fx-am-actions">
                @if ($canFinance && $isActive)
                    <form method="POST" action="{{ route('admin.members.renew', $ref) }}" title="{{ __('admin_member.forms.renew_help') }}">@csrf
                        <button type="submit" class="fx-am-action fx-am-action--primary"><x-icon name="refresh-cw" class="h-4 w-4" /> {{ __('admin_member.actions.renew') }}</button>
                    </form>
                @elseif ($isActive)
                    <span class="fx-am-action is-disabled" title="{{ __('admin_member.actions.finance_only') }}"><x-icon name="refresh-cw" class="h-4 w-4" /> {{ __('admin_member.actions.renew') }}</span>
                @endif
                <button type="button" class="fx-am-action" data-fx-am-open="fx-am-dlg-category"><x-icon name="layers" class="h-4 w-4" /> {{ __('admin_member.actions.change_category') }}</button>
                @if ($standing === 'suspended')
                    <button type="button" class="fx-am-action" data-fx-am-open="fx-am-dlg-active"><x-icon name="sliders-horizontal" class="h-4 w-4" /> {{ __('admin_member.actions.update_status') }}</button>
                @endif
                @if ($isActive)
                    <form method="POST" action="{{ route('admin.members.certificate', $ref) }}">@csrf
                        <button type="submit" class="fx-am-action"><x-icon name="award" class="h-4 w-4" /> {{ __('admin_member.actions.certificate') }}</button>
                    </form>
                    @if ($member->user)
                        <a class="fx-am-action" href="{{ route('admin.members.card', $ref) }}" target="_blank" rel="noopener"><x-icon name="id-card" class="h-4 w-4" /> {{ __('admin_member.actions.issue_card') }}</a>
                    @endif
                @endif
                <button type="button" class="fx-am-action" data-fx-am-open="fx-am-dlg-notice"><x-icon name="send" class="h-4 w-4" /> {{ __('admin_member.actions.send_notice') }}</button>
                <button type="button" class="fx-am-action" data-fx-am-open="fx-am-dlg-note"><x-icon name="file-text" class="h-4 w-4" /> {{ __('admin_member.actions.add_note') }}</button>
                <button type="button" class="fx-am-action" data-fx-am-open="fx-am-dlg-manager"><x-icon name="user-plus" class="h-4 w-4" /> {{ __('admin_member.actions.assign_manager') }}</button>
            </div>
        </section>

        @if ($standing !== 'archived')
            <section class="fx-admin-card fx-am-card fx-am-danger">
                <header class="fx-am-card__head"><h2 class="fx-am-card__title fx-am-card__title--danger">{{ __('admin_member.danger.title') }}</h2></header>
                <div class="fx-am-actions">
                    @if ($standing === 'active')
                        <button type="button" class="fx-am-action fx-am-action--danger" data-fx-am-open="fx-am-dlg-suspended"><x-icon name="ban" class="h-4 w-4" /> {{ __('admin_member.danger.suspend') }}</button>
                    @endif
                    @if (in_array($standing, ['active', 'suspended'], true))
                        <button type="button" class="fx-am-action fx-am-action--danger" data-fx-am-open="fx-am-dlg-revoked"><x-icon name="user-x" class="h-4 w-4" /> {{ __('admin_member.danger.revoke') }}</button>
                    @endif
                    <button type="button" class="fx-am-action fx-am-action--danger" data-fx-am-open="fx-am-dlg-archived"><x-icon name="trash-2" class="h-4 w-4" /> {{ __('admin_member.danger.archive') }}</button>
                </div>
            </section>
        @endif
    </div>

    <section class="fx-admin-card fx-am-card fx-am-timeline">
        <header class="fx-am-card__head">
            <h2 class="fx-am-card__title">{{ __('admin_member.timeline.title') }}</h2>
            <a class="fx-am-btn fx-am-btn--sm" href="{{ $tabUrl('activity') }}">{{ __('admin_member.timeline.view_all') }}</a>
        </header>
        <ol class="fx-am-stepper">
            @foreach ($timeline as $step)
                <li @class(['fx-am-step', 'is-done' => $step['at'] !== null])>
                    <span class="fx-am-step__node"><x-icon :name="$step['icon']" class="h-4 w-4" /></span>
                    <span class="fx-am-step__label">{{ __('admin_member.timeline.'.$step['key']) }}</span>
                    <span class="fx-am-step__date">{{ $step['at'] ? Format::date($step['at']) : __('admin_member.timeline.pending') }}</span>
                </li>
            @endforeach
        </ol>
    </section>

    <section class="fx-admin-card fx-am-card fx-am-healthcard">
        <header class="fx-am-card__head">
            <h2 class="fx-am-card__title">{{ __('admin_member.health.title') }}</h2>
            <a class="fx-am-btn fx-am-btn--sm" href="{{ $tabUrl('membership') }}">{{ __('admin_member.health.view') }}</a>
        </header>
        <p class="fx-am-muted">{{ __('admin_member.health.score', ['passed' => count(array_filter($applicable)), 'total' => count($applicable)]) }}</p>
        <ul class="fx-am-health">
            @foreach ($health as $key => $ok)
                <li @class(['is-ok' => $ok === true, 'is-ko' => $ok === false, 'is-na' => $ok === null])>
                    <x-icon :name="$ok === true ? 'check-circle' : ($ok === false ? 'circle-x' : 'circle-help')" class="h-4 w-4" />
                    <span>{{ __('admin_member.health.'.$key) }}</span>
                    @if ($ok === null)<em>{{ __('admin_member.health.na') }}</em>@endif
                </li>
            @endforeach
        </ul>
    </section>
</div>

<div class="fx-am-grid fx-am-grid--bottom">
    <section class="fx-admin-card fx-am-card">
        <header class="fx-am-card__head">
            <h2 class="fx-am-card__title">{{ __('admin_member.activity.title') }}</h2>
            <a class="fx-am-btn fx-am-btn--sm" href="{{ $tabUrl('activity') }}">{{ __('admin_member.activity.view_all') }}</a>
        </header>
        @include('admin.members.partials.activity-table', ['rows' => $activity, 'actors' => $actors, 'compact' => true])
    </section>

    <section class="fx-admin-card fx-am-card">
        <header class="fx-am-card__head">
            <h2 class="fx-am-card__title">{{ __('admin_member.docs.title') }}</h2>
            <a class="fx-am-btn fx-am-btn--sm" href="{{ $tabUrl('documents') }}">{{ __('admin_member.docs.view_all') }}</a>
        </header>
        @include('admin.members.partials.documents-table', ['rows' => $docs, 'compact' => true])
    </section>

    <section class="fx-admin-card fx-am-card">
        <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.audit.title') }}</h2></header>
        <dl class="fx-am-kv fx-am-kv--tight">
            <dt>{{ __('admin_member.audit.created_by') }}</dt><dd>{{ $audit['created_by'] }}</dd>
            <dt>{{ __('admin_member.audit.created_at') }}</dt><dd>{{ Format::dateTime($audit['created_at']) }}</dd>
            <dt>{{ __('admin_member.audit.modified_by') }}</dt><dd>{{ $audit['modified_by'] ?? __('admin_member.activity.system') }}</dd>
            <dt>{{ __('admin_member.audit.modified_at') }}</dt><dd>{{ Format::dateTime($audit['modified_at']) }}</dd>
            <dt>{{ __('admin_member.audit.ip') }}</dt><dd class="fx-admin-mono">{{ $audit['ip'] ?? $dash }}</dd>
            <dt>{{ __('admin_member.audit.version') }}</dt><dd>v{{ $audit['version'] }}</dd>
            <dt>{{ __('admin_member.audit.environment') }}</dt><dd><span class="fx-am-pill fx-am-pill--{{ $audit['environment'] === 'production' ? 'green' : 'gold' }}">{{ ucfirst($audit['environment']) }}</span></dd>
        </dl>
    </section>
</div>
