<x-admin.layout :title="__('admin_member.index.title')" :eyebrow="__('admin_member.members')" :description="__('admin_member.index.subtitle')">
    <form method="GET" action="{{ route('admin.members.index') }}" class="fx-am-filter" role="search">
        <label class="sr-only" for="fx-am-q">{{ __('admin_member.index.search') }}</label>
        <input id="fx-am-q" type="search" name="q" value="{{ $q }}" placeholder="{{ __('admin_member.index.search') }}">
        <label class="sr-only" for="fx-am-standing">{{ __('admin_member.index.col_standing') }}</label>
        <select id="fx-am-standing" name="standing">
            <option value="">{{ __('admin_member.index.all_standings') }}</option>
            @foreach (['active', 'suspended', 'revoked', 'archived'] as $s)
                <option value="{{ $s }}" @selected($standing === $s)>{{ __('admin_member.standing_short.'.$s) }}</option>
            @endforeach
        </select>
        <button type="submit" class="fx-am-btn fx-am-btn--primary">{{ __('admin_member.index.filter') }}</button>
    </form>

    <section class="fx-admin-card fx-am-card">
        @if ($members->isEmpty())
            <p class="fx-am-empty">{{ __('admin_member.index.empty') }}</p>
        @else
            <div class="fx-admin-tablewrap"><table class="fx-admin-table fx-am-table">
                <thead><tr><th>{{ __('admin_member.index.col_member') }}</th><th>{{ __('admin_member.index.col_member_id') }}</th><th>{{ __('admin_member.index.col_category') }}</th><th>{{ __('admin_member.index.col_standing') }}</th><th>{{ __('admin_member.index.col_since') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($members as $m)
                        @php($s = $m->standing ?? 'active')
                        <tr>
                            <td><a class="fx-admin-strong" href="{{ route('admin.members.show', $m->reference) }}">{{ $m->organisation ?: $m->applicant_name }}</a><span class="fx-am-sub">{{ $m->applicant_name }} · {{ $m->email }}</span></td>
                            <td class="fx-admin-mono">{{ $m->member_id ?? '—' }}</td>
                            <td>{{ $m->tier?->name }}</td>
                            <td><span class="fx-am-pill fx-am-pill--{{ ['active' => 'green', 'suspended' => 'gold'][$s] ?? 'red' }}">{{ __('admin_member.standing_short.'.$s) }}</span></td>
                            <td>@date($m->submitted_at)</td>
                            <td><a class="fx-am-link" href="{{ route('admin.members.show', $m->reference) }}">{{ __('admin_member.index.open') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            {{ $members->links() }}
        @endif
    </section>
</x-admin.layout>
