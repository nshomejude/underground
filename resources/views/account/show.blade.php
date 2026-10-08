@php
    $statusTones = ['submitted' => 'info', 'under_review' => 'warning'];

    $user = auth()->user();
    $verified = $user->hasVerifiedEmail();
    $portal = app(\App\Services\Portal\PortalContext::class)->for($user);
    $company = $portal['company'];
    $has = static fn (string $name): bool => \Shared\Navigation\NavMenu::routeAllows($name, $user);
    $firstName = strtok(trim($user->name), ' ');
    $fmt = static fn ($d): string => $d ? \Illuminate\Support\Carbon::instance($d)->locale(app()->getLocale())->translatedFormat('j F Y') : '—';

    $issued = $portal['issuedOn'];
    $until = $portal['validThrough'];
    $remaining = null;
    if ($until) {
        $now = now();
        if ($until->isPast()) {
            $remaining = __('portal.expired');
        } elseif (($y = (int) $now->diffInYears($until)) >= 1) {
            $remaining = trans_choice('portal.remaining_years', $y, ['count' => $y]);
        } elseif (($m = (int) $now->diffInMonths($until)) >= 1) {
            $remaining = trans_choice('portal.remaining_months', $m, ['count' => $m]);
        } else {
            $d = max(1, (int) $now->diffInDays($until));
            $remaining = trans_choice('portal.remaining_days', $d, ['count' => $d]);
        }
    }

    $sectors = $company?->sectorList() ?? [];
    $sector = $sectors[0]['name'] ?? null;
    $region = $company?->regionName();
    $city = $company?->city;
    $tierName = $portal['tierName'];
    $statusLabel = match ($state) { 'approved' => __('portal.status_active'), 'pending' => __('portal.status_pending'), default => __('portal.status_none') };

    $steps = [
        ['done' => true, 'label' => 'Create your account', 'href' => null],
        ['done' => $verified, 'label' => 'Verify your email address', 'href' => route('verification.notice')],
        ['done' => $state !== 'none', 'label' => 'Apply for a membership tier', 'href' => route('membership.index')],
        ['done' => $state === 'approved', 'label' => 'Receive your membership card', 'href' => $state === 'pending' ? route('membership.track') : null],
    ];
    $todo = collect($steps)->where('done', false)->count();

    $renewal = $has('account.dues.index') ? route('account.dues.index') : ($has('plans.index') ? route('plans.index') : route('membership.index'));
    $actions = $state === 'approved'
        ? [
            ['qa' => 'card', 'icon' => 'credit-card', 'tone' => 'green', 'href' => '#card'],
            ['qa' => 'certificate', 'icon' => 'file-text', 'tone' => 'gold', 'href' => route('account.certificate')],
            ['qa' => 'renewal', 'icon' => 'refresh-cw', 'tone' => 'blue', 'href' => $renewal],
            ['qa' => 'company', 'icon' => 'building-2', 'tone' => 'green', 'href' => $has('account.company.show') ? route('account.company.show') : route('account.settings')],
        ]
        : [
            $state === 'pending'
                ? ['qa' => 'track', 'icon' => 'clock', 'tone' => 'green', 'href' => route('membership.track')]
                : ['qa' => 'apply', 'icon' => 'plus', 'tone' => 'green', 'href' => route('membership.index')],
            ['qa' => 'certificate', 'icon' => 'file-text', 'tone' => 'gold', 'href' => route('account.certificate')],
            ['qa' => 'renewal', 'icon' => 'refresh-cw', 'tone' => 'blue', 'href' => $renewal],
            ['qa' => 'company', 'icon' => 'building-2', 'tone' => 'green', 'href' => $has('account.company.show') ? route('account.company.show') : route('account.settings')],
        ];

    $tiles = collect([
        ['k' => 'digital', 'icon' => 'monitor', 'tone' => 'green', 'route' => 'network.index'],
        ['k' => 'programmes', 'icon' => 'book-open', 'tone' => 'gold', 'route' => 'account.benefits'],
        ['k' => 'events', 'icon' => 'calendar', 'tone' => 'blue', 'route' => 'events'],
        ['k' => 'opportunities', 'icon' => 'briefcase', 'tone' => 'red', 'route' => 'opportunities.index'],
        ['k' => 'messages', 'icon' => 'mail', 'tone' => 'violet', 'route' => 'messages.index', 'badge' => $portal['unread']],
        ['k' => 'support', 'icon' => 'life-buoy', 'tone' => 'teal', 'route' => 'contact'],
        ['k' => 'payments', 'icon' => 'credit-card', 'tone' => 'purple', 'route' => 'account.payments'],
    ])->filter(fn ($t) => $has($t['route']))->values();
@endphp

<x-account.shell :title="__('portal.nav.overview')" active="overview">
    @if (session('status'))
        <p class="ac-flash ac-flash-ok" role="status">
            <x-icon name="check" />
            <span>{{ session('status') === 'verification-link-sent' ? 'A new verification link has been sent to '.$user->email.'.' : session('status') }}</span>
        </p>
    @endif

    @unless ($verified)
        <div class="ac-flash ac-flash-warn" role="alert">
            <p><strong>Please verify your email.</strong> We sent a link to {{ $user->email }}. Check your spam folder if you cannot find it.</p>
            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <button type="submit" class="ac-btn">Resend link</button>
            </form>
        </div>
    @endunless

    <section class="fx-portal-hero" aria-labelledby="h-hello">
        <div class="fx-portal-hero-copy">
            <h1 id="h-hello">{{ __('portal.hello', ['name' => $firstName]) }}</h1>
            <p class="fx-portal-hero-sub">{{ __('portal.welcome') }}</p>
            <p class="fx-portal-hero-intro">{{ __('portal.intro') }}</p>
        </div>
        <p class="fx-portal-hero-tag">{{ __('portal.tagline') }}<span class="fx-portal-tricolour" aria-hidden="true"><i></i><i></i><i></i></span></p>
    </section>

    <section class="fx-portal-summary" aria-label="{{ $company?->displayName() ?? $user->name }}">
        <div class="fx-portal-id">
            @if ($company?->logoUrl())
                <img class="fx-portal-logo" src="{{ $company->logoUrl() }}" alt="">
            @else
                <span class="fx-portal-logo" aria-hidden="true">{{ mb_strtoupper(mb_substr($company?->displayName() ?? $user->name, 0, 1)) }}</span>
            @endif
            <div>
                <h2>{{ $company?->displayName() ?? $name ?? $user->name }}
                    @if ($company?->source_verification_id)
                        <span class="fx-portal-check" title="{{ __('portal.verified') }}"><x-icon name="badge-check" /><span class="sr-only">{{ __('portal.verified') }}</span></span>
                    @endif
                </h2>
                @if ($portal['memberId'])<p class="fx-portal-mono">{{ $portal['memberId'] }}</p>@endif
                <p class="fx-portal-pills">
                    <span @class(['fx-portal-pill', 'is-ok' => $state === 'approved', 'is-warn' => $state === 'pending'])><x-icon name="check-circle" />{{ $statusLabel }}</span>
                    @if ($tierName)<span class="fx-portal-pill is-info">{{ __('portal.category_value', ['name' => $tierName]) }}</span>@endif
                </p>
            </div>
        </div>
        <dl class="fx-portal-facts">
            <div><dt>{{ __('portal.adhesion_date') }}</dt><dd><x-icon name="calendar" /><span><b>{{ $fmt($issued) }}</b></span></dd></div>
            <div><dt>{{ __('portal.validity') }}</dt><dd><x-icon name="calendar" /><span><b>{{ $fmt($until) }}</b>@if ($remaining)<small class="is-ok">{{ $remaining }}</small>@endif</span></dd></div>
            <div><dt>{{ __('portal.region') }}</dt><dd><x-icon name="map-pin" /><span><b>{{ $region ?? '—' }}</b>@if ($city)<small>{{ $city }}</small>@endif</span></dd></div>
            <div><dt>{{ __('portal.sector') }}</dt><dd><x-icon name="settings" /><span><b>{{ $sector ?? '—' }}</b>@if (isset($sectors[1]))<small>{{ $sectors[1]['name'] }}</small>@endif</span></dd></div>
        </dl>
    </section>

    <nav class="fx-portal-actions" aria-label="{{ __('portal.quick_title') }}">
        @foreach ($actions as $a)
            <a href="{{ $a['href'] }}" class="fx-portal-action is-{{ $a['tone'] }}">
                <span class="fx-portal-action-icon"><x-icon :name="$a['icon']" /></span>
                <span class="fx-portal-action-text"><b>{{ __('portal.qa.'.$a['qa'])[0] }}</b><small>{{ __('portal.qa.'.$a['qa'])[1] }}</small></span>
                <span class="fx-portal-go" aria-hidden="true"><x-icon name="arrow-right" /></span>
            </a>
        @endforeach
    </nav>

    <div class="fx-portal-grid">
        <section class="fx-portal-panel" aria-labelledby="h-status">
            <header class="fx-portal-ph">
                <h2 id="h-status">{{ __('portal.status_title') }}</h2>
                <span @class(['fx-portal-pill', 'is-ok' => $state === 'approved', 'is-warn' => $state === 'pending'])><x-icon name="check-circle" />{{ $statusLabel }}</span>
            </header>
            <dl class="fx-portal-table">
                @if ($state === 'pending')
                    <div><dt><x-icon name="hash" />{{ __('portal.reference') }}</dt><dd class="ac-ref">{{ $application->reference->value }}</dd></div>
                @endif
                <div><dt><x-icon name="hash" />{{ __('portal.member_number') }}</dt><dd>{{ $portal['memberId'] ?? '—' }}</dd></div>
                <div><dt><x-icon name="sliders-horizontal" />{{ __('portal.category') }}</dt><dd>{{ $tierName ?? '—' }}</dd></div>
                <div><dt><x-icon name="calendar" />{{ __('portal.adhesion_date') }}</dt><dd>{{ $fmt($issued) }}</dd></div>
                <div><dt><x-icon name="calendar" />{{ __('portal.expiry_date') }}</dt><dd>{{ $fmt($until) }}</dd></div>
                <div><dt><x-icon name="check-circle" />{{ __('portal.status') }}</dt><dd>{{ $state === 'approved' ? __('portal.active') : ($state === 'pending' ? $application->status()->label() : '—') }}</dd></div>
                <div><dt><x-icon name="map-pin" />{{ __('portal.region') }}</dt><dd>{{ $region ?? '—' }}</dd></div>
                <div><dt><x-icon name="settings" />{{ __('portal.sector') }}</dt><dd>{{ $sector ?? '—' }}</dd></div>
            </dl>
            @if ($state === 'pending')
                <x-status-badge :label="$application->status()->label()" :tone="$statusTones[$application->status()->value] ?? 'neutral'" />
            @endif
        </section>

        <section class="fx-portal-panel fx-portal-cardpanel" id="card" aria-labelledby="h-card">
            @if ($state === 'approved')
                <header class="fx-portal-ph"><h2 id="h-card">{{ __('portal.card_title') }}</h2></header>
                {{-- Compact card slot: agent 6 ships the x-membership-card compact variant; same box, existing component meanwhile. --}}
                <div class="fx-portal-cardslot" data-card-slot>
                    <x-membership-card
                        :variant="$variant"
                        :name="$name"
                        :representative="$representative"
                        :representative-title="$representativeTitle"
                        :tier="$tier"
                        :member-id="$memberId"
                        :issued-on="$issuedOn"
                        :valid-through="$validThrough"
                        :verify-url="$verifyUrl ?? null"
                        :serial="$serial ?? null"
                        :download-url="Route::has('account.card.pdf') ? route('account.card.pdf') : null"
                        :fullscreen-url="Route::has('account.card') ? route('account.card') : null"
                    />
                </div>
                <div class="fx-portal-cardbtns">
                    @if ($has('account.print-requests.index'))
                        <a href="{{ route('account.print-requests.index', ['document' => 'membership_card']) }}" class="fx-portal-btn is-solid"><x-icon name="download" />{{ __('portal.download_card') }}</a>
                    @endif
                    <button type="button" class="fx-portal-btn" data-fullscreen="[data-card-slot]"><x-icon name="maximize" />{{ __('portal.fullscreen') }}</button>
                </div>
                <p class="fx-portal-note">Application reference {{ $application->reference->value }}</p>
            @elseif ($state === 'pending')
                <header class="fx-portal-ph"><h2 id="h-card">{{ __('portal.pending_title') }}</h2></header>
                <p class="fx-portal-lead">{{ __('portal.pending_body') }}</p>
                <p class="ac-chips"><span class="ac-ref">{{ $application->reference->value }}</span></p>
                <a href="{{ route('membership.track') }}" class="fx-portal-btn is-solid">{{ __('portal.qa.track')[0] }} <x-icon name="arrow-right" /></a>
            @else
                <header class="fx-portal-ph"><h2 id="h-card">{{ __('portal.not_member_title') }}</h2></header>
                <p class="fx-portal-lead">{{ __('portal.not_member_body') }}</p>
                <a href="{{ route('membership.index') }}" class="fx-portal-btn is-solid">{{ __('portal.qa.apply')[0] }} <x-icon name="plus" /></a>
            @endif
        </section>

        <section class="fx-portal-panel" aria-labelledby="h-certs">
            <header class="fx-portal-ph">
                <h2 id="h-certs">{{ __('portal.certs_title') }}</h2>
                <a href="{{ route('account.documents') }}" class="fx-portal-btn is-sm">{{ __('portal.see_all') }} <x-icon name="arrow-right" /></a>
            </header>
            @if ($portal['certifications'] === [])
                <p class="fx-portal-empty">{{ __('portal.no_certs') }}</p>
            @else
                <ul class="fx-portal-certs">
                    @foreach ($portal['certifications'] as $c)
                        <li>
                            <span class="fx-portal-certthumb" aria-hidden="true"><img src="{{ asset('images/brand/fecapme-seal-128.png') }}" alt="" width="40" height="40" loading="lazy"></span>
                            <div>
                                @if ($c['href'])<a href="{{ $c['href'] }}"><b>{{ $c['title'] }}</b></a>@else<b>{{ $c['title'] }}</b>@endif
                                @if (! empty($c['subtitle']))<small>{{ $c['subtitle'] }}</small>@endif
                                @if ($c['ref'])<small class="fx-portal-mono">{{ $c['ref'] }}</small>@endif
                                @if ($c['date'])<small>{{ __('portal.issued_on', ['date' => $fmt($c['date'])]) }}</small>@endif
                            </div>
                            <span @class(['fx-portal-pill', 'is-ok' => $c['status'] === 'valid', 'is-warn' => $c['status'] !== 'valid'])><x-icon name="check-circle" />{{ __('portal.cert.'.$c['status']) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>


    @if ($todo > 0)
        <section class="fx-portal-panel" aria-labelledby="h-start">
            <header class="fx-portal-ph"><h2 id="h-start">Getting started</h2></header>
            <ol class="ac-steps">
                @foreach ($steps as $step)
                    <li>
                        @if ($step['done'])
                            <x-icon name="check" class="ac-ok" /><span class="ac-done">{{ $step['label'] }}</span>
                        @else
                            <span class="ac-num">{{ $loop->iteration }}</span>
                            @if ($step['href'])<a href="{{ $step['href'] }}">{{ $step['label'] }}</a>@else<span>{{ $step['label'] }}</span>@endif
                        @endif
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    @if ($tiles->isNotEmpty())
        <section class="fx-portal-panel fx-portal-quick" aria-labelledby="h-quick">
            <header class="fx-portal-ph"><h2 id="h-quick">{{ __('portal.quick_title') }}</h2></header>
            <ul class="fx-portal-tiles">
                @foreach ($tiles as $t)
                    <li>
                        <a href="{{ route($t['route']) }}" class="fx-portal-tile is-{{ $t['tone'] }}">
                            <span class="fx-portal-tile-icon"><x-icon :name="$t['icon']" />@if (($t['badge'] ?? 0) > 0)<em>{{ $t['badge'] }}</em>@endif</span>
                            <b>{{ __('portal.tiles.'.$t['k'])[0] }}</b>
                            <small>{{ __('portal.tiles.'.$t['k'])[1] }}</small>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <p class="fx-portal-links">
        @if ($state === 'approved')
            <a href="{{ route('account.certificate') }}" class="fx-portal-btn"><x-icon name="download" />Download certificate</a>
            @if ($has('account.print-requests.index'))
                <a href="{{ route('account.print-requests.index', ['document' => 'membership_certificate']) }}" class="fx-portal-btn">Request printed copy</a>
            @endif
            @if (! empty($verifyUrl))
                <button type="button" class="fx-portal-btn" data-copy="{{ $verifyUrl }}" data-toast="Verification link copied"><x-icon name="share-2" />Share verification link</button>
            @endif
        @endif
        <a href="{{ route('inquiries.create') }}" class="fx-portal-btn"><x-icon name="plus" />Start confidential inquiry</a>
        <a href="{{ route('account.security') }}" class="fx-portal-btn"><x-icon name="lock" />{{ __('portal.security') }}</a>
    </p>

    @if (($notifications ?? collect())->isNotEmpty())
        <section class="fx-portal-panel" aria-labelledby="h-act">
            <header class="fx-portal-ph"><h2 id="h-act">{{ __('portal.activity') }}</h2></header>
            <ul class="ac-list">
                @foreach ($notifications as $n)
                    <li>
                        <span class="ac-dot" aria-hidden="true"></span>
                        <div>
                            <b>{{ $n->data['title'] ?? $n->data['subject'] ?? \Illuminate\Support\Str::headline(class_basename($n->type)) }}</b>
                            @if (! empty($n->data['message'] ?? $n->data['body'] ?? null))<small>{{ $n->data['message'] ?? $n->data['body'] }}</small>@endif
                        </div>
                        <time class="ac-time" datetime="{{ $n->created_at->toIso8601String() }}">{{ $n->created_at->diffForHumans() }}</time>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <x-slot:scripts>
        <script>
            (function () {
                document.querySelectorAll('[data-fullscreen]').forEach(function (b) {
                    var el = document.querySelector(b.dataset.fullscreen);
                    if (!el || !el.requestFullscreen) { b.hidden = true; return; }
                    b.addEventListener('click', function () { el.requestFullscreen().catch(function () {}); });
                });
                var tt = document.getElementById('ac-toast'), tm;
                document.querySelectorAll('[data-copy]').forEach(function (b) {
                    b.addEventListener('click', function () {
                        var done = function (msg) {
                            tt.textContent = msg; tt.classList.add('on');
                            clearTimeout(tm); tm = setTimeout(function () { tt.classList.remove('on'); }, 2400);
                        };
                        if (navigator.clipboard) {
                            navigator.clipboard.writeText(b.dataset.copy).then(function () { done(b.dataset.toast); }, function () { done('Copy failed. Select the link manually.'); });
                        } else { done('Copy is not supported in this browser.'); }
                    });
                });
            })();
        </script>
    </x-slot:scripts>
</x-account.shell>
