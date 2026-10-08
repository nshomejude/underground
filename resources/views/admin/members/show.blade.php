@php
    use App\Support\Format;

    /** @var \App\Services\Admin\MemberDetail $member */
    $app = $member->application;
    $ref = $member->reference();
    $standing = $member->standing();
    $isActive = $standing === 'active';
    $company = $member->company;
    $since = $member->memberSince();
    $expires = $member->expiresAt();
    $now = \Carbon\CarbonImmutable::now();
    $span = static function (\Carbon\CarbonImmutable $from, \Carbon\CarbonImmutable $to): string {
        $d = $from->diff($to);
        $parts = [];
        if ($d->y > 0) { $parts[] = trans_choice('admin_member.span.years', $d->y); }
        if ($d->m > 0) { $parts[] = trans_choice('admin_member.span.months', $d->m); }
        if ($parts === []) { $parts[] = trans_choice('admin_member.span.days', max(0, (int) $d->days)); }
        return implode(', ', $parts);
    };
    $tone = static fn (?string $status): string => match ($status) {
        'active', 'approved', 'accepted', 'paid', 'succeeded', 'valid', 'confirmed', 'delivered', 'collected', 'ready', 'waived' => 'green',
        'pending', 'pending_payment', 'issued', 'submitted', 'in_review', 'printing', 'draft', 'initiated', 'processing', 'suspended' => 'gold',
        'rejected', 'declined', 'failed', 'revoked', 'expired', 'cancelled', 'refunded', 'overdue' => 'red',
        default => 'neutral',
    };
    $verified = $company !== null && ($company->status === 'active' || (bool) $member->user?->isCompanyVerified());
    $tabs = \App\Services\Admin\MemberDetail::TABS;
    $tabUrl = static fn (string $t): string => route('admin.members.show', ['reference' => $ref, 'tab' => $t === 'overview' ? null : $t]);
    $openDialog = old('_dialog');
@endphp

<x-admin.layout :title="$member->displayName()" :eyebrow="__('admin_member.members')" bare>
    <div class="fx-am">
        <nav aria-label="Breadcrumb" class="fx-admin-crumbs">
            <a href="{{ route('admin.index') }}">{{ __('admin_member.administration') }}</a>
            <x-icon name="chevron-right" class="h-3 w-3 shrink-0" />
            <a href="{{ route('admin.members.index') }}">{{ __('admin_member.members') }}</a>
            <x-icon name="chevron-right" class="h-3 w-3 shrink-0" />
            <span aria-current="page">{{ $member->displayName() }}</span>
        </nav>

        @if ($errors->any())
            <div class="fx-admin-flash fx-admin-flash--error" role="alert">
                <x-icon name="triangle-alert" class="h-4 w-4 shrink-0" />
                <span>{{ $errors->first() }}</span>
            </div>
        @endif

        {{-- Header card --}}
        <section class="fx-am-head" aria-labelledby="fx-am-name">
            <div class="fx-am-head__art" aria-hidden="true"></div>
            <div class="fx-am-head__id">
                <div class="fx-am-logo">
                    @if ($company?->logoUrl())
                        <img src="{{ $company->logoUrl() }}" alt="" width="88" height="88">
                    @else
                        <span>{{ mb_strtoupper(mb_substr($member->displayName(), 0, 2)) }}</span>
                    @endif
                </div>
                <div class="fx-am-head__text">
                    <h1 id="fx-am-name" class="fx-am-name">
                        {{ $member->displayName() }}
                        @if ($verified)
                            <span class="fx-am-verified" title="{{ __('admin_member.verified') }}"><x-icon name="badge-check" class="h-6 w-6" /><span class="sr-only">{{ __('admin_member.verified') }}</span></span>
                        @endif
                    </h1>
                    <p class="fx-am-memberid">{{ __('admin_member.member_id') }}: <strong>{{ $app->member_id ?? __('admin_member.no_member_id') }}</strong></p>
                    <div class="fx-am-chips">
                        <span class="fx-am-chip fx-am-chip--{{ $tone($standing) }}">{{ __('admin_member.standing.'.$standing) }}</span>
                        @if ($member->tierName() !== '')
                            <span class="fx-am-chip fx-am-chip--gold">{{ $member->tierName() }}</span>
                        @endif
                        @if ($member->regionName())
                            <span class="fx-am-chip fx-am-chip--neutral">{{ $member->regionName() }}</span>
                        @endif
                    </div>
                </div>
            </div>

            <div class="fx-am-head__actions">
                <details class="fx-admin-pop">
                    <summary class="fx-am-btn fx-am-btn--primary">{{ __('admin_member.actions.manage') }} <x-icon name="chevron-down" class="h-4 w-4" /></summary>
                    <div class="fx-admin-pop__panel fx-admin-pop__panel--right">
                        <button type="button" class="fx-admin-pop__item" data-fx-am-open="fx-am-dlg-category">{{ __('admin_member.actions.change_category') }}</button>
                        @if ($canFinance && $isActive)
                            <form method="POST" action="{{ route('admin.members.renew', $ref) }}">@csrf<button type="submit" class="fx-admin-pop__item">{{ __('admin_member.actions.renew') }}</button></form>
                        @endif
                        @if ($standing === 'suspended')
                            <button type="button" class="fx-admin-pop__item" data-fx-am-open="fx-am-dlg-active">{{ __('admin_member.actions.reinstate') }}</button>
                        @endif
                        <button type="button" class="fx-admin-pop__item" data-fx-am-open="fx-am-dlg-manager">{{ __('admin_member.actions.assign_manager') }}</button>
                        <button type="button" class="fx-admin-pop__item" data-fx-am-open="fx-am-dlg-note">{{ __('admin_member.actions.add_note') }}</button>
                    </div>
                </details>
                <button type="button" class="fx-am-btn" data-fx-am-open="fx-am-dlg-notice"><x-icon name="mail" class="h-4 w-4" /> {{ __('admin_member.actions.message') }}</button>
                @if ($isActive)
                    <form method="POST" action="{{ route('admin.members.certificate', $ref) }}">@csrf
                        <button type="submit" class="fx-am-btn"><x-icon name="award" class="h-4 w-4" /> {{ __('admin_member.actions.certificate') }}</button>
                    </form>
                    @if ($member->user)
                        <a class="fx-am-btn" href="{{ route('admin.members.card', $ref) }}" target="_blank" rel="noopener"><x-icon name="id-card" class="h-4 w-4" /> {{ __('admin_member.actions.card') }}</a>
                    @endif
                @endif
                <details class="fx-admin-pop">
                    <summary class="fx-am-btn" aria-label="{{ __('admin_member.actions.more') }}">&bull;&bull;&bull; <span class="fx-admin-hide-sm">{{ __('admin_member.actions.more') }}</span></summary>
                    <div class="fx-admin-pop__panel fx-admin-pop__panel--right">
                        <a class="fx-admin-pop__item" href="{{ route('admin.applications.show', $ref) }}">{{ __('admin_member.actions.view_application') }}</a>
                        @if ($company && Route::has('admin.companies.show'))
                            <a class="fx-admin-pop__item" href="{{ route('admin.companies.show', $company->id) }}">{{ __('admin_member.actions.view_company') }}</a>
                        @endif
                        @if ($company && $company->public_listing && Route::has('companies.show'))
                            <a class="fx-admin-pop__item" href="{{ route('companies.show', $company->slug) }}" target="_blank" rel="noopener">{{ __('admin_member.actions.view_profile') }}</a>
                        @endif
                    </div>
                </details>
            </div>
        </section>

        {{-- Status strip --}}
        <section class="fx-am-strip" aria-label="{{ __('admin_member.strip.status') }}">
            <div class="fx-am-strip__cell">
                <span class="fx-am-strip__icon"><x-icon name="shield-check" class="h-5 w-5" /></span>
                <div><p class="fx-am-strip__label">{{ __('admin_member.strip.status') }}</p>
                    <p class="fx-am-strip__value"><span class="fx-am-dot fx-am-dot--{{ $tone($standing) }}"></span>{{ __('admin_member.standing_short.'.$standing) }}</p>
                    <p class="fx-am-strip__sub">{{ __('admin_member.strip.since_on', ['date' => Format::date($app->standing_changed_at ?? $since)]) }}</p></div>
            </div>
            <div class="fx-am-strip__cell">
                <span class="fx-am-strip__icon"><x-icon name="users" class="h-5 w-5" /></span>
                <div><p class="fx-am-strip__label">{{ __('admin_member.strip.category') }}</p>
                    <p class="fx-am-strip__value">{{ $member->tierName() ?: __('admin_member.dash') }}</p>
                    <p class="fx-am-strip__sub">{{ $app->tier?->audience ?? '' }}</p></div>
            </div>
            <div class="fx-am-strip__cell">
                <span class="fx-am-strip__icon"><x-icon name="calendar" class="h-5 w-5" /></span>
                <div><p class="fx-am-strip__label">{{ __('admin_member.strip.member_since') }}</p>
                    <p class="fx-am-strip__value">{{ Format::date($since) }}</p>
                    <p class="fx-am-strip__sub">{{ $span($since, $now) }}</p></div>
            </div>
            <div class="fx-am-strip__cell">
                <span class="fx-am-strip__icon"><x-icon name="clock" class="h-5 w-5" /></span>
                <div><p class="fx-am-strip__label">{{ __('admin_member.strip.expiry') }}</p>
                    @if ($expires)
                        <p class="fx-am-strip__value">{{ Format::date($expires) }}</p>
                        <p class="fx-am-strip__sub">{{ $expires->isFuture() ? __('admin_member.strip.remaining', ['span' => $span($now, $expires)]) : __('admin_member.strip.expired') }}</p>
                    @else
                        <p class="fx-am-strip__value">{{ __('admin_member.dash') }}</p>
                        <p class="fx-am-strip__sub">{{ __('admin_member.strip.no_certificate') }}</p>
                    @endif
                </div>
            </div>
            <div class="fx-am-strip__cell">
                <span class="fx-am-strip__icon"><x-icon name="map-pin" class="h-5 w-5" /></span>
                <div><p class="fx-am-strip__label">{{ __('admin_member.strip.region') }}</p>
                    <p class="fx-am-strip__value">{{ $member->regionName() ?? __('admin_member.strip.unknown') }}</p>
                    <p class="fx-am-strip__sub">{{ $company?->city ?? '' }}</p></div>
            </div>
            <div class="fx-am-strip__cell">
                <span class="fx-am-strip__icon"><x-icon name="user" class="h-5 w-5" /></span>
                <div><p class="fx-am-strip__label">{{ __('admin_member.strip.manager') }}</p>
                    <p class="fx-am-strip__value">{{ $member->manager?->name ?? __('admin_member.strip.unassigned') }}</p>
                    <p class="fx-am-strip__sub">{{ __('admin_member.strip.department') }}</p></div>
            </div>
        </section>

        {{-- Tabs --}}
        <nav class="fx-am-tabs" aria-label="{{ __('admin_member.members') }}">
            @foreach ($tabs as $t)
                <a href="{{ $tabUrl($t) }}" @class(['fx-am-tab', 'is-active' => $t === $tab]) @if ($t === $tab) aria-current="page" @endif>{{ __('admin_member.tabs.'.$t) }}</a>
            @endforeach
        </nav>

        @include('admin.members.tabs.'.$tab, compact('member', 'tone', 'span', 'ref', 'standing', 'isActive', 'company', 'tabUrl', 'canFinance'))
    </div>

    @include('admin.members.dialogs', compact('member', 'ref', 'standing', 'tiers', 'staff', 'openDialog'))

    <script>
        (function () {
            document.querySelectorAll('[data-fx-am-open]').forEach(function (b) {
                b.addEventListener('click', function () {
                    var d = document.getElementById(b.getAttribute('data-fx-am-open'));
                    if (d && d.showModal) { b.closest('details')?.removeAttribute('open'); d.showModal(); }
                });
            });
            document.querySelectorAll('[data-fx-am-close]').forEach(function (b) {
                b.addEventListener('click', function () { b.closest('dialog').close(); });
            });
            // Typed confirmation gates the danger-zone submit button.
            document.querySelectorAll('[data-fx-am-confirm]').forEach(function (input) {
                var submit = input.form.querySelector('[type=submit]');
                var sync = function () { submit.disabled = input.value.trim() !== input.getAttribute('data-fx-am-confirm'); };
                input.addEventListener('input', sync); sync();
            });
            var reopen = @json($openDialog);
            if (reopen) { var d = document.getElementById(reopen); if (d && d.showModal) { d.showModal(); } }
        })();
    </script>
</x-admin.layout>
