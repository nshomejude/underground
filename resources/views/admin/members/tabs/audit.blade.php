@php
    use App\Support\Format;

    $audit = $member->auditInfo();
    $logs = $member->auditLogs();
@endphp

<div class="fx-am-grid fx-am-grid--two">
    <section class="fx-admin-card fx-am-card">
        <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.audit.title') }}</h2></header>
        <dl class="fx-am-kv">
            <dt>{{ __('admin_member.audit.created_by') }}</dt><dd>{{ $audit['created_by'] }}</dd>
            <dt>{{ __('admin_member.audit.created_at') }}</dt><dd>{{ Format::dateTime($audit['created_at']) }}</dd>
            <dt>{{ __('admin_member.audit.modified_by') }}</dt><dd>{{ $audit['modified_by'] ?? __('admin_member.activity.system') }}</dd>
            <dt>{{ __('admin_member.audit.modified_at') }}</dt><dd>{{ Format::dateTime($audit['modified_at']) }}</dd>
            <dt>{{ __('admin_member.audit.ip') }}</dt><dd class="fx-admin-mono">{{ $audit['ip'] ?? '—' }}</dd>
            <dt>{{ __('admin_member.audit.version') }}</dt><dd>v{{ $audit['version'] }}</dd>
            <dt>{{ __('admin_member.audit.environment') }}</dt><dd>{{ ucfirst($audit['environment']) }}</dd>
        </dl>
    </section>
    <section class="fx-admin-card fx-am-card">
        <p class="fx-am-muted">{{ __('admin_member.audit.note') }}</p>
    </section>
</div>

<section class="fx-admin-card fx-am-card">
    <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.audit.commands') }}</h2></header>
    @if ($logs->isEmpty())
        <p class="fx-am-empty">{{ __('admin_member.audit.empty') }}</p>
    @else
        <div class="fx-admin-tablewrap"><table class="fx-admin-table fx-am-table">
            <thead><tr><th>{{ __('admin_member.activity.col_when') }}</th><th>{{ __('admin_member.audit.col_command') }}</th><th>{{ __('admin_member.audit.col_outcome') }}</th><th>{{ __('admin_member.audit.col_ip') }}</th><th>{{ __('admin_member.audit.col_duration') }}</th></tr></thead>
            <tbody>
                @foreach ($logs as $log)
                    <tr><td class="fx-am-nowrap">{{ Format::dateTime($log->created_at) }}</td><td>{{ \Illuminate\Support\Str::headline(class_basename((string) $log->command)) }}</td>
                        <td><span class="fx-am-pill fx-am-pill--{{ $log->outcome === 'succeeded' ? 'green' : 'red' }}">{{ ucfirst((string) $log->outcome) }}</span></td>
                        <td class="fx-admin-mono">{{ $log->ip ?? '—' }}</td><td>{{ $log->duration_ms }} ms</td></tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</section>
