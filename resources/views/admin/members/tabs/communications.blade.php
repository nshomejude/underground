@php
    use App\Support\Format;

    $rows = $member->communications();
@endphp

<section class="fx-admin-card fx-am-card">
    <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.tabs.communications') }}</h2>
        <button type="button" class="fx-am-btn fx-am-btn--sm fx-am-btn--primary" data-fx-am-open="fx-am-dlg-notice">{{ __('admin_member.actions.send_notice') }}</button></header>
    @if ($member->user === null)
        <p class="fx-am-muted">{{ __('admin_member.comms.no_account') }}</p>
    @endif
    @if ($rows->isEmpty())
        <p class="fx-am-empty">{{ __('admin_member.comms.none') }}</p>
    @else
        <div class="fx-admin-tablewrap"><table class="fx-admin-table fx-am-table">
            <thead><tr><th>{{ __('admin_member.comms.col_date') }}</th><th>{{ __('admin_member.comms.col_title') }}</th><th>{{ __('admin_member.comms.col_type') }}</th><th>{{ __('admin_member.comms.col_read') }}</th></tr></thead>
            <tbody>
                @foreach ($rows as $n)
                    <tr>
                        <td class="fx-am-nowrap">{{ Format::dateTime($n->created_at) }}</td>
                        <td class="fx-admin-strong">{{ $n->data['title'] ?? '—' }}@if (! empty($n->data['body']))<span class="fx-am-sub">{{ \Illuminate\Support\Str::limit((string) $n->data['body'], 90) }}</span>@endif</td>
                        <td>{{ \Illuminate\Support\Str::of(class_basename((string) $n->type))->replace('Notification', '')->headline() }}</td>
                        <td>{{ $n->read_at ? Format::date($n->read_at) : __('admin_member.comms.unread') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</section>
