@php
    use Illuminate\Support\Facades\Lang;
    use Illuminate\Support\Facades\Route;

    $d = 'admin.dashboard';
    $locale = app()->getLocale();
    $fmt = static fn (int $n): string => number_format($n, 0, ',', "\u{202F}");
    $regionName = static fn (string $slug): string => Lang::has("admin.regions.$slug") ? __("admin.regions.$slug") : (string) (config("companies.regions.$slug") ?? $slug);
    $statusLabel = static fn (string $s): string => Lang::has("admin.dashboard.status.$s") ? __("admin.dashboard.status.$s") : ucfirst(str_replace('_', ' ', $s));
    $date = static fn ($value): string => $value ? \Illuminate\Support\Carbon::parse($value)->locale($locale)->translatedFormat('d M Y') : '—';

    // ---- Member growth line chart (server-rendered SVG) ----
    $W = 460; $H = 210; $L = 44; $R = 12; $T = 12; $B = 30;
    $values = array_column($growth, 'value');
    $max = max(1, ...$values);
    $step = $max <= 4 ? 1 : (int) (10 ** floor(log10($max)) * (ceil($max / (10 ** floor(log10($max))) / 3) ?: 1));
    $top = (int) (ceil($max / max(1, $step)) * max(1, $step));
    $px = static fn (int $i) => $L + ($W - $L - $R) * ($i / max(1, count($values) - 1));
    $py = static fn (int $v) => $T + ($H - $T - $B) * (1 - $v / max(1, $top));
    $points = [];
    foreach ($values as $i => $v) {
        $points[] = round($px($i), 1).','.round($py($v), 1);
    }
    $area = 'M'.round($px(0), 1).','.($H - $B).' L'.implode(' L', $points).' L'.round($px(count($values) - 1), 1).','.($H - $B).' Z';

    // ---- Applications by status donut ----
    $statusColors = ['submitted' => '#3E86C6', 'under_review' => '#EEB337', 'approved' => '#1E7B4F', 'declined' => '#D00820'];
    $statusTotal = array_sum($byStatus);
    $circ = 2 * M_PI * 52;

    // ---- Members by region ----
    $regionMax = max(1, ...array_values($byRegion ?: [0]));
    $regionTotal = array_sum($byRegion);
    // Stylised Cameroon regions (schematic, not survey-accurate), viewBox 0 0 200 270.
    $shapes = [
        'far-north' => 'M121,2 L134,10 L148,36 L141,54 L119,60 L101,55 L109,30 Z',
        'north' => 'M101,55 L119,60 L141,54 L151,62 L161,90 L151,110 L111,112 L96,95 L93,70 Z',
        'adamawa' => 'M111,112 L151,110 L166,118 L161,141 L121,146 L86,141 L81,126 L96,112 Z',
        'northwest' => 'M40,131 L61,121 L81,126 L86,141 L71,156 L46,153 Z',
        'west' => 'M46,153 L71,156 L86,141 L91,161 L76,176 L56,173 Z',
        'southwest' => 'M20,161 L46,153 L56,173 L51,191 L31,196 L15,181 Z',
        'littoral' => 'M31,196 L51,191 L56,173 L76,176 L81,196 L66,216 L41,213 Z',
        'centre' => 'M76,176 L91,161 L86,141 L121,146 L131,171 L121,206 L96,211 L81,196 Z',
        'east' => 'M121,146 L161,141 L176,171 L181,231 L151,251 L131,231 L121,206 L131,171 Z',
        'south' => 'M41,213 L66,216 L81,196 L96,211 L121,206 L131,231 L151,251 L111,256 L61,256 L41,251 Z',
    ];
    $shade = static function (int $count) use ($regionMax): string {
        if ($count === 0) {
            return '#DCE7DF';
        }
        $r = $count / $regionMax;

        return match (true) {
            $r > 0.75 => '#0B5A3C',
            $r > 0.5 => '#2E7D55',
            $r > 0.25 => '#5A9E74',
            default => '#93C3A3',
        };
    };
    $kpiIcon = ['companies' => 'users', 'applications' => 'file-text', 'programmes' => 'chart-line', 'communiques' => 'megaphone', 'events' => 'calendar', 'messages' => 'mail'];
@endphp

<x-admin.layout :title="__($d.'.title')" :bare="true">
    <div class="fx-admin-dash">
        <div class="fx-admin-pagehead">
            <div>
                <h1 class="fx-admin-title fx-admin-title--xl">{{ __($d.'.title') }}</h1>
                <p class="fx-admin-subtitle">{{ __($d.'.subtitle') }}</p>
            </div>
            <div class="fx-admin-daterange">
                <x-icon name="calendar" class="h-5 w-5" />
                <span>{{ now()->subDays(30)->locale($locale)->translatedFormat('d M Y') }} - {{ now()->locale($locale)->translatedFormat('d M Y') }}</span>
            </div>
        </div>

        {{-- KPI cards --}}
        <section class="fx-admin-kpis" aria-label="{{ __($d.'.title') }}">
            @foreach ($kpis as $kpi)
                @php($href = Route::has($kpi['route']) && \Shared\Navigation\NavMenu::routeAllows($kpi['route'], auth()->user()) ? route($kpi['route']) : null)
                <{{ $href ? 'a' : 'div' }} @if ($href) href="{{ $href }}" @endif class="fx-admin-kpi">
                    <span class="fx-admin-kpi__icon fx-admin-tone--{{ $kpi['tone'] }}">
                        <x-icon :name="$kpiIcon[$kpi['key']]" class="h-7 w-7" />
                    </span>
                    <span class="fx-admin-kpi__body">
                        <span class="fx-admin-kpi__value">{{ $fmt($kpi['value']) }}</span>
                        <span class="fx-admin-kpi__label">{{ __($d.'.kpi.'.$kpi['key']) }}</span>
                        @if ($kpi['delta'] !== null)
                            <span @class(['fx-admin-delta', 'is-down' => $kpi['delta'] < 0]) title="{{ __($d.'.delta_hint') }}">
                                <x-icon :name="$kpi['delta'] < 0 ? 'trending-down' : 'trending-up'" class="h-3.5 w-3.5" />
                                {{ ($kpi['delta'] >= 0 ? '+' : '').$kpi['delta'] }}%
                            </span>
                        @endif
                    </span>
                </{{ $href ? 'a' : 'div' }}>
            @endforeach
        </section>

        <div class="fx-admin-row fx-admin-row--charts">
            {{-- Member growth --}}
            <section class="fx-admin-card">
                <header class="fx-admin-card__head">
                    <h2 class="fx-admin-card__title">{{ __($d.'.growth') }}</h2>
                    <span class="fx-admin-chip">{{ __($d.'.last_12_months') }}</span>
                </header>
                <svg viewBox="0 0 {{ $W }} {{ $H }}" class="fx-admin-chart" role="img" aria-label="{{ __($d.'.growth') }}: {{ implode(', ', $values) }}">
                    <defs>
                        <linearGradient id="fx-growth-fill" x1="0" x2="0" y1="0" y2="1">
                            <stop offset="0" stop-color="#1E7B4F" stop-opacity=".28" />
                            <stop offset="1" stop-color="#1E7B4F" stop-opacity="0" />
                        </linearGradient>
                    </defs>
                    @for ($g = 0; $g <= $top; $g += max(1, $step))
                        <line x1="{{ $L }}" x2="{{ $W - $R }}" y1="{{ round($py($g), 1) }}" y2="{{ round($py($g), 1) }}" class="fx-admin-chart__grid" />
                        <text x="{{ $L - 8 }}" y="{{ round($py($g), 1) + 4 }}" text-anchor="end" class="fx-admin-chart__axis">{{ $fmt($g) }}</text>
                    @endfor
                    <path d="{{ $area }}" fill="url(#fx-growth-fill)" />
                    <polyline points="{{ implode(' ', $points) }}" fill="none" stroke="#1E7B4F" stroke-width="2.5" stroke-linejoin="round" />
                    @foreach ($growth as $i => $pt)
                        <circle cx="{{ round($px($i), 1) }}" cy="{{ round($py($pt['value']), 1) }}" r="4" fill="#1E7B4F" stroke="#fff" stroke-width="1.5"><title>{{ $pt['label']->locale($locale)->translatedFormat('M Y') }} : {{ $pt['value'] }}</title></circle>
                        <text x="{{ round($px($i), 1) }}" y="{{ $H - 8 }}" text-anchor="middle" class="fx-admin-chart__axis">{{ \Illuminate\Support\Str::ucfirst(rtrim($pt['label']->locale($locale)->translatedFormat('M'), '.')) }}</text>
                    @endforeach
                </svg>
            </section>

            {{-- Applications by status --}}
            <section class="fx-admin-card">
                <header class="fx-admin-card__head">
                    <h2 class="fx-admin-card__title">{{ __($d.'.by_status') }}</h2>
                </header>
                <div class="fx-admin-donut">
                    <svg viewBox="0 0 140 140" class="fx-admin-donut__svg" role="img" aria-label="{{ __($d.'.by_status') }}">
                        <circle cx="70" cy="70" r="52" fill="none" stroke="var(--fx-admin-track)" stroke-width="26" />
                        @php($offset = 0)
                        @foreach ($byStatus as $status => $count)
                            @if ($count > 0 && $statusTotal > 0)
                                @php($len = $circ * $count / $statusTotal)
                                <circle cx="70" cy="70" r="52" fill="none" stroke="{{ $statusColors[$status] }}" stroke-width="26"
                                    stroke-dasharray="{{ round($len, 2) }} {{ round($circ - $len, 2) }}" stroke-dashoffset="{{ round(-$offset, 2) }}"
                                    transform="rotate(-90 70 70)"><title>{{ $statusLabel($status) }} : {{ $count }}</title></circle>
                                @php($offset += $len)
                            @endif
                        @endforeach
                        <circle cx="70" cy="70" r="38" fill="var(--fx-admin-surface)" />
                        <text x="70" y="72" text-anchor="middle" class="fx-admin-donut__total">{{ $fmt($statusTotal) }}</text>
                        <text x="70" y="90" text-anchor="middle" class="fx-admin-chart__axis">{{ __($d.'.total') }}</text>
                    </svg>
                    <ul class="fx-admin-legend">
                        @foreach ($byStatus as $status => $count)
                            <li>
                                <span class="fx-admin-legend__dot" style="background: {{ $statusColors[$status] }}"></span>
                                <span class="fx-admin-legend__label">{{ $statusLabel($status) }}</span>
                                <strong>{{ $fmt($count) }}</strong>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>

            {{-- Members by region --}}
            <section class="fx-admin-card">
                <header class="fx-admin-card__head">
                    <h2 class="fx-admin-card__title">{{ __($d.'.by_region') }}</h2>
                </header>
                <div class="fx-admin-region">
                    <svg viewBox="0 0 200 260" class="fx-admin-region__map" role="img" aria-label="{{ __($d.'.by_region') }}">
                        @foreach ($shapes as $slug => $path)
                            <path d="{{ $path }}" fill="{{ $shade($byRegion[$slug] ?? 0) }}" stroke="#fff" stroke-width="1.6" stroke-linejoin="round"><title>{{ $regionName($slug) }} : {{ $byRegion[$slug] ?? 0 }}</title></path>
                        @endforeach
                    </svg>
                    <ul class="fx-admin-bars">
                        @foreach ($byRegion as $slug => $count)
                            <li>
                                <span class="fx-admin-bars__label">{{ $regionName($slug) }}</span>
                                <span class="fx-admin-bars__track"><span class="fx-admin-bars__fill" style="width: {{ round($count / $regionMax * 100) }}%"></span></span>
                                <strong>{{ $fmt($count) }}</strong>
                            </li>
                        @endforeach
                    </ul>
                </div>
                @if ($regionTotal === 0)
                    <p class="fx-admin-empty">{{ __($d.'.empty.regions') }}</p>
                @endif
            </section>
        </div>

        <div class="fx-admin-row fx-admin-row--tables">
            {{-- Recent applications --}}
            <section class="fx-admin-card">
                <header class="fx-admin-card__head">
                    <h2 class="fx-admin-card__title fx-admin-card__title--bar">{{ __($d.'.recent_applications') }}</h2>
                    <a href="{{ route('admin.applications.index') }}" class="fx-admin-chip fx-admin-chip--link">{{ __($d.'.view_all') }} <x-icon name="arrow-right" class="h-3.5 w-3.5" /></a>
                </header>
                <div class="fx-admin-tablewrap">
                    <table class="fx-admin-table">
                        <thead>
                            <tr>
                                <th>{{ __($d.'.col.reference') }}</th>
                                <th>{{ __($d.'.col.company') }}</th>
                                <th>{{ __($d.'.col.tier') }}</th>
                                <th>{{ __($d.'.col.status') }}</th>
                                <th>{{ __($d.'.col.date') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($recentApplications as $application)
                                <tr>
                                    <td class="fx-admin-mono"><a href="{{ route('admin.applications.show', $application->reference) }}">{{ $application->reference }}</a></td>
                                    <td class="fx-admin-strong">{{ $application->organisation ?: $application->applicant_name }}</td>
                                    <td>{{ $application->tier?->name ?? '—' }}</td>
                                    <td><span class="fx-admin-pill fx-admin-pill--{{ $application->status }}">{{ $statusLabel($application->status) }}</span></td>
                                    <td>{{ $date($application->submitted_at ?? $application->created_at) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="fx-admin-empty">{{ __($d.'.empty.applications') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            {{-- Recent members --}}
            <section class="fx-admin-card">
                <header class="fx-admin-card__head">
                    <h2 class="fx-admin-card__title fx-admin-card__title--bar">{{ __($d.'.recent_members') }}</h2>
                    @if (Route::has('admin.companies.index'))
                        <a href="{{ route('admin.companies.index') }}" class="fx-admin-chip fx-admin-chip--link">{{ __($d.'.view_all') }} <x-icon name="arrow-right" class="h-3.5 w-3.5" /></a>
                    @endif
                </header>
                <div class="fx-admin-tablewrap">
                    <table class="fx-admin-table">
                        <thead>
                            <tr>
                                <th>{{ __($d.'.col.company') }}</th>
                                <th>{{ __($d.'.col.region') }}</th>
                                <th>{{ __($d.'.col.size') }}</th>
                                <th>{{ __($d.'.col.date') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($recentCompanies as $company)
                                <tr>
                                    <td class="fx-admin-strong">
                                        <span class="fx-admin-company">
                                            <span class="fx-admin-company__mark" aria-hidden="true">{{ mb_strtoupper(mb_substr($company->legal_name, 0, 1)) }}</span>
                                            @if ($company->status === 'active')
                                                <x-icon name="badge-check" class="fx-admin-company__ok" />
                                            @endif
                                            @if (Route::has('admin.companies.show'))
                                                <a href="{{ route('admin.companies.show', $company) }}">{{ mb_strtoupper($company->trade_name ?: $company->legal_name) }}</a>
                                            @else
                                                {{ mb_strtoupper($company->trade_name ?: $company->legal_name) }}
                                            @endif
                                        </span>
                                    </td>
                                    <td>{{ $company->region ? $regionName($company->region) : '—' }}</td>
                                    <td>{{ $company->size_band ? ucfirst($company->size_band) : '—' }}</td>
                                    <td>{{ $date($company->created_at) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="fx-admin-empty">{{ __($d.'.empty.members') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <div class="fx-admin-row fx-admin-row--feeds">
            {{-- Recent communiqués --}}
            <section class="fx-admin-card">
                <header class="fx-admin-card__head">
                    <h2 class="fx-admin-card__title fx-admin-card__title--bar">{{ __($d.'.recent_communiques') }}</h2>
                    <a href="{{ route('admin.insights.index') }}" class="fx-admin-chip fx-admin-chip--link">{{ __($d.'.view_all') }} <x-icon name="arrow-right" class="h-3.5 w-3.5" /></a>
                </header>
                <ul class="fx-admin-feed">
                    @forelse ($communiques as $insight)
                        @php($isPublished = $insight->published_at !== null && $insight->published_at <= now())
                        <li class="fx-admin-feed__item">
                            <span class="fx-admin-thumb" aria-hidden="true"><x-icon name="newspaper" class="h-5 w-5" /></span>
                            <span class="fx-admin-feed__body">
                                <span class="fx-admin-feed__meta">{{ $insight->category }}</span>
                                <span class="fx-admin-feed__title">{{ $insight->title }}</span>
                                <span class="fx-admin-feed__sub"><x-icon name="clock" class="h-3 w-3" /> {{ $date($insight->published_at ?? $insight->updated_at) }}</span>
                            </span>
                            <span class="fx-admin-pill {{ $isPublished ? 'fx-admin-pill--solid' : 'fx-admin-pill--draft' }}">{{ $statusLabel($isPublished ? 'published' : 'draft') }}</span>
                        </li>
                    @empty
                        <li class="fx-admin-empty">{{ __($d.'.empty.communiques') }}</li>
                    @endforelse
                </ul>
            </section>

            {{-- Upcoming events --}}
            <section class="fx-admin-card">
                <header class="fx-admin-card__head">
                    <h2 class="fx-admin-card__title fx-admin-card__title--bar">{{ __($d.'.upcoming_events') }}</h2>
                    <a href="{{ route('admin.events.index') }}" class="fx-admin-chip fx-admin-chip--link">{{ __($d.'.view_all') }} <x-icon name="arrow-right" class="h-3.5 w-3.5" /></a>
                </header>
                <ul class="fx-admin-feed">
                    @forelse ($upcomingEvents as $event)
                        @php($when = \Illuminate\Support\Carbon::parse($event->date)->locale($locale))
                        <li class="fx-admin-feed__item">
                            <span class="fx-admin-datebox"><strong>{{ $when->format('d') }}</strong><span>{{ mb_strtoupper(rtrim($when->translatedFormat('M'), '.')) }}</span></span>
                            <span class="fx-admin-feed__body">
                                <span class="fx-admin-feed__title">{{ $event->name }}</span>
                                <span class="fx-admin-feed__sub"><x-icon name="map-pin" class="h-3 w-3" /> {{ $event->location }}</span>
                            </span>
                        </li>
                    @empty
                        <li class="fx-admin-empty">{{ __($d.'.empty.events') }}</li>
                    @endforelse
                </ul>
            </section>

            {{-- System activity (audit log) --}}
            <section class="fx-admin-card">
                <header class="fx-admin-card__head">
                    <h2 class="fx-admin-card__title fx-admin-card__title--bar">{{ __($d.'.activity') }}</h2>
                </header>
                <ul class="fx-admin-timeline">
                    @forelse ($activity as $entry)
                        <li class="fx-admin-timeline__item">
                            <span @class(['fx-admin-timeline__icon', 'is-failed' => $entry->outcome !== 'succeeded'])><x-icon :name="$entry->outcome === 'succeeded' ? 'activity' : 'triangle-alert'" class="h-4 w-4" /></span>
                            <span class="fx-admin-feed__body">
                                <span class="fx-admin-feed__title">{{ $entry->name }}</span>
                                <span class="fx-admin-feed__sub">{{ Lang::has("admin.dashboard.outcome.{$entry->outcome}") ? __("admin.dashboard.outcome.{$entry->outcome}") : $entry->outcome }} · {{ $entry->duration_ms }} ms</span>
                            </span>
                            <span class="fx-admin-timeline__when">{{ $entry->at?->locale($locale)->diffForHumans() }}</span>
                        </li>
                    @empty
                        <li class="fx-admin-empty">{{ __($d.'.empty.activity') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</x-admin.layout>
