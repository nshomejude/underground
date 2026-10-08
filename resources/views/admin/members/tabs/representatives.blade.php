@php
    $people = $member->people();
    $identity = $member->representativeIdentity();
@endphp

<section class="fx-admin-card fx-am-card">
    <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.rep.title') }}</h2></header>
    <dl class="fx-am-kv">
        <dt>{{ __('admin_member.rep.account_holder') }}</dt><dd>{{ $member->user?->name ?? $member->application->applicant_name }} · {{ $member->application->email }}</dd>
        <dt>{{ __('admin_member.rep.national_id') }}</dt>
        <dd>
            @if ($identity)
                <span class="fx-am-pill fx-am-pill--green">{{ __('admin_member.verified') }}</span> {{ $identity->full_name_on_document }} · ••••{{ $identity->document_number_last4 }}
            @else
                <span class="fx-am-pill fx-am-pill--neutral">{{ __('admin_member.not_verified') }}</span>
            @endif
        </dd>
    </dl>

    @if ($people->isEmpty())
        <p class="fx-am-empty">{{ __('admin_member.rep.none') }}</p>
    @else
        <div class="fx-admin-tablewrap"><table class="fx-admin-table fx-am-table">
            <thead><tr><th>{{ __('admin_member.rep.col_name') }}</th><th>{{ __('admin_member.rep.col_role') }}</th><th>{{ __('admin_member.rep.col_email') }}</th><th>{{ __('admin_member.rep.col_phone') }}</th><th>{{ __('admin_member.rep.col_public') }}</th></tr></thead>
            <tbody>
                @foreach ($people as $person)
                    <tr><td class="fx-admin-strong">{{ $person->full_name }}</td><td>{{ $person->title ?: $person->role }}</td><td>{{ $person->email ?: '—' }}</td><td>{{ $person->phone ?: '—' }}</td>
                        <td>{{ $person->is_public ? __('admin_member.yes') : __('admin_member.no') }}</td></tr>
                @endforeach
            </tbody>
        </table></div>
    @endif
</section>
