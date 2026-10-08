@php
    use App\Support\Format;

    $rows = $member->programmes();
@endphp

<section class="fx-admin-card fx-am-card">
    <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.tabs.programmes') }}</h2></header>
    @if ($rows->isEmpty())
        <p class="fx-am-empty">{{ __('admin_member.programmes.none') }}</p>
    @else
        <div class="fx-admin-tablewrap"><table class="fx-admin-table fx-am-table">
            <thead><tr><th>{{ __('admin_member.programmes.col_programme') }}</th><th>{{ __('admin_member.programmes.col_amount') }}</th><th>{{ __('admin_member.programmes.col_status') }}</th><th>{{ __('admin_member.programmes.col_date') }}</th></tr></thead>
            <tbody>
                @foreach ($rows as $c)
                    <tr><td class="fx-admin-strong">{{ $c->title }}</td><td>{{ Format::money((int) $c->amount_minor, (string) $c->currency) }}</td>
                        <td><span class="fx-am-pill fx-am-pill--{{ $tone($c->status) }}">{{ \Illuminate\Support\Str::headline((string) $c->status) }}</span></td>
                        <td>{{ Format::date($c->confirmed_at ?? $c->created_at) }}</td></tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</section>
