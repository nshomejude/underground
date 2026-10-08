@php
    use App\Support\Format;

    $payments = $member->payments();
@endphp

<section class="fx-admin-card fx-am-card">
    <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.tabs.payments') }}</h2>
        @if ($canFinance && Route::has('admin.payments.index'))<a class="fx-am-btn fx-am-btn--sm" href="{{ route('admin.payments.index') }}">{{ __('admin_member.docs.view_all') }}</a>@endif
    </header>
    @if ($payments->isEmpty())
        <p class="fx-am-empty">{{ __('admin_member.payments.none') }}</p>
    @else
        <div class="fx-admin-tablewrap"><table class="fx-admin-table fx-am-table">
            <thead><tr><th>{{ __('admin_member.payments.col_date') }}</th><th>{{ __('admin_member.payments.col_purpose') }}</th><th>{{ __('admin_member.payments.col_channel') }}</th><th>{{ __('admin_member.payments.col_amount') }}</th><th>{{ __('admin_member.payments.col_status') }}</th></tr></thead>
            <tbody>
                @foreach ($payments as $p)
                    <tr>
                        <td class="fx-am-nowrap">{{ Format::dateTime($p->succeeded_at ?? $p->created_at) }}</td>
                        <td>{{ \Illuminate\Support\Str::headline((string) $p->purpose) }}@if ($p->description)<span class="fx-am-sub">{{ \Illuminate\Support\Str::limit((string) $p->description, 60) }}</span>@endif</td>
                        <td>{{ \Illuminate\Support\Str::headline((string) ($p->channel ?? $p->provider)) }}</td>
                        <td>{{ Format::money((int) $p->amount_minor, (string) $p->currency) }}</td>
                        <td>
                            @if ($canFinance && Route::has('admin.payments.show'))
                                <a href="{{ route('admin.payments.show', $p->id) }}" class="fx-am-pill fx-am-pill--{{ $tone($p->status) }}">{{ \Illuminate\Support\Str::headline((string) $p->status) }}</a>
                            @else
                                <span class="fx-am-pill fx-am-pill--{{ $tone($p->status) }}">{{ \Illuminate\Support\Str::headline((string) $p->status) }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</section>
