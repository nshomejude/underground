@if ($rows->isEmpty())
    <p class="fx-am-empty">{{ __('admin_member.activity.empty') }}</p>
@else
    <div class="fx-admin-tablewrap">
        <table class="fx-admin-table fx-am-table">
            <thead><tr>
                <th scope="col">{{ __('admin_member.activity.col_when') }}</th>
                <th scope="col">{{ __('admin_member.activity.col_action') }}</th>
                @unless ($compact ?? false)<th scope="col">{{ __('admin_member.activity.col_details') }}</th>@endunless
                <th scope="col">{{ __('admin_member.activity.col_by') }}</th>
            </tr></thead>
            <tbody>
                @foreach ($rows as $event)
                    @php
                        $label = \Illuminate\Support\Facades\Lang::has('admin_member.events.'.$event->type) ? __('admin_member.events.'.$event->type) : \Illuminate\Support\Str::of($event->type)->beforeLast('.v')->replace(['.', '_'], ' ')->ucfirst();
                        $details = collect($event->payload)->except(['note_id'])->filter(fn ($v) => is_scalar($v))->map(fn ($v, $k) => $k.': '.\Illuminate\Support\Str::limit((string) $v, 60))->implode(' · ');
                    @endphp
                    <tr>
                        <td class="fx-am-nowrap">{{ \App\Support\Format::dateTime($event->occurred_at) }}</td>
                        <td>{{ $label }}@if ($compact ?? false)<span class="fx-am-sub">{{ \Illuminate\Support\Str::limit($details, 70) }}</span>@endif</td>
                        @unless ($compact ?? false)<td class="fx-am-muted">{{ $details ?: '—' }}</td>@endunless
                        <td>{{ $event->actor_id !== null ? ($actors[(int) $event->actor_id] ?? '#'.$event->actor_id) : __('admin_member.activity.system') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
