@php
    use App\Support\Format;

    $docs = $member->documents();
    $verifications = $member->verifications();
    $certificate = $member->certificate;
@endphp

<section class="fx-admin-card fx-am-card">
    <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.docs.company_docs') }}</h2></header>
    @include('admin.members.partials.documents-table', ['rows' => $docs, 'compact' => false])
</section>

<div class="fx-am-grid fx-am-grid--two">
    <section class="fx-admin-card fx-am-card">
        <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.docs.verifications') }}</h2>
            @if (Route::has('admin.verifications.index'))<a class="fx-am-btn fx-am-btn--sm" href="{{ route('admin.verifications.index') }}">{{ __('admin_member.docs.view_all') }}</a>@endif
        </header>
        @if ($verifications['identity']->isEmpty() && $verifications['company']->isEmpty())
            <p class="fx-am-empty">{{ __('admin_member.docs.empty') }}</p>
        @else
            <div class="fx-admin-tablewrap"><table class="fx-admin-table fx-am-table">
                <thead><tr><th>{{ __('admin_member.docs.col_type') }}</th><th>{{ __('admin_member.docs.col_name') }}</th><th>{{ __('admin_member.docs.col_status') }}</th><th>{{ __('admin_member.docs.col_uploaded') }}</th></tr></thead>
                <tbody>
                    @foreach ($verifications['identity'] as $v)
                        <tr><td>{{ __('admin_member.docs.identity') }}</td><td>{{ $v->full_name_on_document ?: '—' }} {{ $v->document_number_last4 ? '· ••••'.$v->document_number_last4 : '' }}</td>
                            <td><span class="fx-am-pill fx-am-pill--{{ $tone($v->status) }}">{{ \Illuminate\Support\Str::headline((string) $v->status) }}</span></td><td>{{ $v->submitted_at ? Format::date($v->submitted_at) : '—' }}</td></tr>
                    @endforeach
                    @foreach ($verifications['company'] as $v)
                        <tr><td>{{ __('admin_member.docs.company_verification') }}</td><td>{{ $v->company_name ?: '—' }}</td>
                            <td><span class="fx-am-pill fx-am-pill--{{ $tone($v->status) }}">{{ \Illuminate\Support\Str::headline((string) $v->status) }}</span></td><td>{{ $v->submitted_at ? Format::date($v->submitted_at) : '—' }}</td></tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </section>

    <section class="fx-admin-card fx-am-card">
        <header class="fx-am-card__head"><h2 class="fx-am-card__title">{{ __('admin_member.docs.issued') }}</h2></header>
        <ul class="fx-am-list">
            <li>
                <span>{{ __('admin_member.docs.certificate_pdf') }}@if ($certificate) · <span class="fx-admin-mono">{{ $certificate->serial }}</span>@endif</span>
                @if ($certificate)
                    <a class="fx-am-link" href="{{ $certificate->verificationUrl() }}" target="_blank" rel="noopener">{{ __('admin_member.certs.verify') }}</a>
                @else
                    <span class="fx-am-muted">{{ __('admin_member.certs.none') }}</span>
                @endif
            </li>
            <li>
                <span>{{ __('admin_member.docs.card_pdf') }}</span>
                @if ($member->user && $isActive)
                    <a class="fx-am-link" href="{{ route('admin.members.card', $ref) }}" target="_blank" rel="noopener">{{ __('admin_member.cards.download') }}</a>
                @else
                    <span class="fx-am-muted">{{ __('admin_member.cards.inactive') }}</span>
                @endif
            </li>
        </ul>
    </section>
</div>
