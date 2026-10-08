@php
    use App\Support\Format;

    $requests = $member->printRequests();
@endphp

<section class="fx-admin-card fx-am-card">
    <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.cards.current') }}</h2>
        @if ($member->user && $isActive)
            <a class="fx-am-btn fx-am-btn--sm fx-am-btn--primary" href="{{ route('admin.members.card', $ref) }}" target="_blank" rel="noopener">{{ __('admin_member.cards.download') }}</a>
        @endif
    </header>
    <dl class="fx-am-kv">
        <dt>{{ __('admin_member.member_id') }}</dt><dd class="fx-admin-mono">{{ $member->application->member_id ?? '—' }}</dd>
        <dt>{{ __('admin_member.strip.category') }}</dt><dd>{{ $member->tierName() }}</dd>
        <dt>{{ __('admin_member.strip.expiry') }}</dt><dd>{{ $member->expiresAt() ? Format::date($member->expiresAt()) : '—' }}</dd>
    </dl>
    @unless ($isActive)<p class="fx-am-muted">{{ __('admin_member.cards.inactive') }}</p>@endunless
</section>

<section class="fx-admin-card fx-am-card">
    <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.cards.requests') }}</h2>
        @if (Route::has('admin.print-requests.index'))<a class="fx-am-btn fx-am-btn--sm" href="{{ route('admin.print-requests.index') }}">{{ __('admin_member.docs.view_all') }}</a>@endif
    </header>
    @if ($requests->isEmpty())
        <p class="fx-am-empty">{{ __('admin_member.cards.none') }}</p>
    @else
        <div class="fx-admin-tablewrap"><table class="fx-admin-table fx-am-table">
            <thead><tr><th>{{ __('admin_member.cards.col_id') }}</th><th>{{ __('admin_member.cards.col_document') }}</th><th>{{ __('admin_member.cards.col_delivery') }}</th><th>{{ __('admin_member.payments.col_amount') }}</th><th>{{ __('admin_member.cards.col_status') }}</th><th>{{ __('admin_member.cards.col_created') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($requests as $r)
                    <tr><td>{{ $r->id }}</td><td>{{ \Illuminate\Support\Str::headline((string) $r->document) }}</td><td>{{ \Illuminate\Support\Str::headline((string) $r->delivery_method) }}</td>
                        <td>{{ Format::money((int) $r->amount_minor, (string) $r->currency) }}</td><td><span class="fx-am-pill fx-am-pill--{{ $tone($r->status) }}">{{ \Illuminate\Support\Str::headline((string) $r->status) }}</span></td>
                        <td>{{ Format::date($r->created_at) }}</td>
                        <td>@if ($r->card_path && Route::has('admin.print-requests.card'))<a class="fx-am-link" href="{{ route('admin.print-requests.card', $r->id) }}">PDF</a>@endif</td></tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</section>
