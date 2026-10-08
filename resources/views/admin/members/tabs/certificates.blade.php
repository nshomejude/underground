@php
    use App\Support\Format;

    $certs = $member->certificates();
@endphp

<section class="fx-admin-card fx-am-card">
    <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.certs.membership') }}</h2>
        @if ($isActive)
            <form method="POST" action="{{ route('admin.members.certificate', $ref) }}" title="{{ __('admin_member.forms.certificate_help') }}">@csrf<button type="submit" class="fx-am-btn fx-am-btn--sm fx-am-btn--primary">{{ __('admin_member.actions.certificate') }}</button></form>
        @endif
    </header>
    @if ($certs['membership']->isEmpty())
        <p class="fx-am-empty">{{ __('admin_member.certs.none') }}</p>
    @else
        <div class="fx-admin-tablewrap"><table class="fx-admin-table fx-am-table">
            <thead><tr><th>{{ __('admin_member.certs.col_serial') }}</th><th>{{ __('admin_member.certs.col_issued') }}</th><th>{{ __('admin_member.certs.col_valid') }}</th><th>{{ __('admin_member.certs.col_status') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($certs['membership'] as $c)
                    <tr><td class="fx-admin-mono">{{ $c->serial }}</td><td>{{ Format::date($c->issued_at) }}</td><td>{{ Format::date($c->valid_through) }}</td>
                        <td><span class="fx-am-pill fx-am-pill--{{ $tone($c->status()) }}">{{ __('admin_member.certs.status.'.$c->status()) }}</span>@if ($c->revoked_reason)<span class="fx-am-sub">{{ $c->revoked_reason }}</span>@endif</td>
                        <td><a class="fx-am-link" href="{{ $c->verificationUrl() }}" target="_blank" rel="noopener">{{ __('admin_member.certs.verify') }}</a></td></tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</section>

<section class="fx-admin-card fx-am-card">
    <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.certs.petitions') }}</h2></header>
    @if ($certs['petitions']->isEmpty())
        <p class="fx-am-empty">{{ __('admin_member.certs.none') }}</p>
    @else
        <div class="fx-admin-tablewrap"><table class="fx-admin-table fx-am-table">
            <thead><tr><th>{{ __('admin_member.certs.col_serial') }}</th><th>{{ __('admin_member.certs.col_petition') }}</th><th>{{ __('admin_member.certs.col_kind') }}</th><th>{{ __('admin_member.certs.col_issued') }}</th><th>{{ __('admin_member.certs.col_status') }}</th><th></th></tr></thead>
            <tbody>
                @foreach ($certs['petitions'] as $c)
                    @php($status = $c->revoked_at ? 'revoked' : 'valid')
                    <tr><td class="fx-admin-mono">{{ $c->serial }}</td><td>{{ \Illuminate\Support\Str::limit((string) $c->petition_title, 50) }}</td><td>{{ \Illuminate\Support\Str::headline((string) $c->kind) }}</td>
                        <td>{{ $c->issued_at ? Format::date($c->issued_at) : '—' }}</td><td><span class="fx-am-pill fx-am-pill--{{ $tone($status) }}">{{ __('admin_member.certs.status.'.$status) }}</span></td>
                        <td><a class="fx-am-link" href="{{ route('verify.show', ['token' => $c->verify_token]) }}" target="_blank" rel="noopener">{{ __('admin_member.certs.verify') }}</a></td></tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</section>
