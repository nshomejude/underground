@php
    use App\Support\Format;

    $data = $member->membership();
    $health = $member->health();
@endphp

<div class="fx-am-grid fx-am-grid--two">
    <section class="fx-admin-card fx-am-card">
        <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.membership.tier') }}</h2>
            <button type="button" class="fx-am-btn fx-am-btn--sm" data-fx-am-open="fx-am-dlg-category">{{ __('admin_member.actions.change_category') }}</button></header>
        <dl class="fx-am-kv">
            <dt>{{ __('admin_member.membership.tier') }}</dt><dd>{{ $member->tierName() }}</dd>
            <dt>{{ __('admin_member.info.status') }}</dt><dd><span class="fx-am-pill fx-am-pill--{{ $tone($standing) }}">{{ __('admin_member.standing_short.'.$standing) }}</span></dd>
            @if ($member->application->standing_reason)
                <dt>{{ __('admin_member.membership.reason') }}</dt><dd>{{ $member->application->standing_reason }}</dd>
            @endif
            <dt>{{ __('admin_member.info.admission') }}</dt><dd>{{ Format::date($member->memberSince()) }}</dd>
            <dt>{{ __('admin_member.strip.expiry') }}</dt><dd>{{ $member->expiresAt() ? Format::date($member->expiresAt()) : '—' }}</dd>
        </dl>
    </section>

    <section class="fx-admin-card fx-am-card">
        <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.health.title') }}</h2></header>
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

<section class="fx-admin-card fx-am-card">
    <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.membership.dues') }}</h2>
        @if ($canFinance && $isActive)
            <form method="POST" action="{{ route('admin.members.renew', $ref) }}">@csrf<button type="submit" class="fx-am-btn fx-am-btn--sm fx-am-btn--primary">{{ __('admin_member.actions.renew') }}</button></form>
        @endif
    </header>
    @if ($data['dues']->isEmpty())
        <p class="fx-am-empty">{{ __('admin_member.membership.none') }}</p>
    @else
        <div class="fx-admin-tablewrap"><table class="fx-admin-table fx-am-table">
            <thead><tr><th>{{ __('admin_member.membership.col_number') }}</th><th>{{ __('admin_member.membership.col_year') }}</th><th>{{ __('admin_member.membership.col_amount') }}</th><th>{{ __('admin_member.membership.col_status') }}</th><th>{{ __('admin_member.membership.col_due') }}</th><th>{{ __('admin_member.membership.col_paid') }}</th></tr></thead>
            <tbody>
                @foreach ($data['dues'] as $inv)
                    <tr><td class="fx-admin-mono">{{ $inv->number }}</td><td>{{ $inv->year }}</td><td>{{ Format::money((int) $inv->amount_minor, (string) $inv->currency) }}</td>
                        <td><span class="fx-am-pill fx-am-pill--{{ $tone($inv->status) }}">{{ ucfirst((string) $inv->status) }}</span></td>
                        <td>{{ Format::date($inv->due_date) }}</td><td>{{ $inv->paid_at ? Format::date($inv->paid_at) : '—' }}</td></tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</section>

<div class="fx-am-grid fx-am-grid--two">
    <section class="fx-admin-card fx-am-card">
        <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.membership.subscriptions') }}</h2></header>
        @if ($data['subscriptions']->isEmpty())
            <p class="fx-am-empty">{{ __('admin_member.membership.none') }}</p>
        @else
            <div class="fx-admin-tablewrap"><table class="fx-admin-table fx-am-table">
                <thead><tr><th>{{ __('admin_member.membership.col_plan') }}</th><th>{{ __('admin_member.membership.col_period') }}</th><th>{{ __('admin_member.membership.col_amount') }}</th><th>{{ __('admin_member.membership.col_status') }}</th></tr></thead>
                <tbody>
                    @foreach ($data['subscriptions'] as $sub)
                        <tr><td>{{ $sub->plan_name ?? '#'.$sub->plan_id }}</td><td>{{ $sub->period_start ? Format::date($sub->period_start) : '—' }} – {{ $sub->period_end ? Format::date($sub->period_end) : '—' }}</td>
                            <td>{{ Format::money((int) $sub->amount_minor, (string) $sub->currency) }}</td><td><span class="fx-am-pill fx-am-pill--{{ $tone($sub->status) }}">{{ ucfirst((string) $sub->status) }}</span></td></tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </section>

    <section class="fx-admin-card fx-am-card">
        <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.membership.registration') }}</h2></header>
        @if ($data['registration']->isEmpty())
            <p class="fx-am-empty">{{ __('admin_member.membership.none') }}</p>
        @else
            <div class="fx-admin-tablewrap"><table class="fx-admin-table fx-am-table">
                <thead><tr><th>{{ __('admin_member.membership.col_number') }}</th><th>{{ __('admin_member.membership.col_amount') }}</th><th>{{ __('admin_member.membership.col_status') }}</th><th>{{ __('admin_member.membership.col_paid') }}</th></tr></thead>
                <tbody>
                    @foreach ($data['registration'] as $inv)
                        <tr><td class="fx-admin-mono">{{ $inv->number }}</td><td>{{ Format::money((int) $inv->amount_minor, (string) $inv->currency) }}</td>
                            <td><span class="fx-am-pill fx-am-pill--{{ $tone($inv->status) }}">{{ ucfirst((string) $inv->status) }}</span></td><td>{{ $inv->paid_at ? Format::date($inv->paid_at) : '—' }}</td></tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </section>
</div>

<section class="fx-admin-card fx-am-card">
    <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.membership.notes') }}</h2>
        <button type="button" class="fx-am-btn fx-am-btn--sm" data-fx-am-open="fx-am-dlg-note">{{ __('admin_member.actions.add_note') }}</button></header>
    @forelse ($data['notes'] as $note)
        <article class="fx-am-note">
            <p class="fx-am-note__meta">{{ $note->author_name ?? __('admin_member.activity.system') }} · {{ Format::dateTime($note->created_at) }}</p>
            <p class="fx-am-note__body">{{ $note->body }}</p>
        </article>
    @empty
        <p class="fx-am-empty">{{ __('admin_member.membership.no_notes') }}</p>
    @endforelse
</section>
