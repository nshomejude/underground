@php
    $f = $project['funding'];
    $pg = $project['programme'];
    $money = fn (int $v) => \Shared\Money\Money::format($v, $f['currency']);
    $b = $project['beneficiaries'];
    $canContribute = in_array($project['status'], ['fundraising', 'funded', 'in_progress'], true);
    $applyUrl = $project['status'] === 'fundraising'
        ? route('projects.contribute', $project['slug'])
        : route('inquiries.create', ['programme' => $project['title']]);
    $tagline = collect(preg_split('/\s*[•|]\s*/u', (string) $pg['tagline']))->filter()->values();
    $docs = collect($pg['documents']);
    foreach ($updates as $u) {
        foreach ($u['attachments'] as $a) {
            $docs->push(['title' => $a['name'], 'url' => $a['url'], 'type' => strtoupper(pathinfo($a['name'], PATHINFO_EXTENSION)), 'size' => \Illuminate\Support\Number::fileSize($a['size'])]);
        }
    }
    $tabs = collect([
        'overview' => true,
        'objectives' => $pg['objectives'] !== [],
        'activities' => $pg['activities'] !== [],
        'beneficiaries' => true,
        'partners' => $pg['partners'] !== [],
        'documents' => $docs->isNotEmpty(),
        'faq' => $pg['faq'] !== [],
    ])->filter()->keys();
    $tabIcons = ['overview' => 'users', 'objectives' => 'target', 'activities' => 'clipboard-list', 'beneficiaries' => 'users-round', 'partners' => 'handshake', 'documents' => 'file-text', 'faq' => 'circle-help'];
    $iconOk = fn (?string $i) => $i !== null && $i !== '' ? $i : 'check-circle';
    $num = fn (float $v) => rtrim(rtrim(number_format($v, 2, '.', ' '), '0'), '.');
@endphp
<x-layout :title="$project['title']" :description="$project['summary']">
    @vite('resources/css/fx/programmes.css')
    <div class="fx fx-prog">
        {{-- Hero --}}
        <section class="fx-prog-hero fx-on-dark">
            <img class="fx-prog-hero__photo" src="@mediaurl('programme-hero')" alt="" width="596" height="372">
            <div class="fx-prog-hero__inner">
                <nav class="fx-prog-crumbs" aria-label="{{ __('programmes.breadcrumb') }}">
                    <ol>
                        <li><a href="{{ route('home') }}">{{ __('programmes.home') }}</a></li>
                        <li><a href="{{ route('services.digital') }}">{{ __('programmes.programmes_services') }}</a></li>
                        <li><a href="{{ route('projects') }}">{{ __('programmes.programme') }}</a></li>
                        <li aria-current="page">{{ $project['title'] }}</li>
                    </ol>
                </nav>
                <div class="fx-prog-hero__title">
                    <span class="fx-prog-hero__icon" aria-hidden="true"><x-icon name="chart-column" /></span>
                    <div>
                        <h1>{{ $project['title'] }}</h1>
                        @if ($tagline->isNotEmpty())
                            <ul class="fx-prog-hero__chips">
                                @foreach ($tagline as $chip)<li>{{ $chip }}</li>@endforeach
                            </ul>
                        @else
                            <p class="fx-prog-hero__sector">{{ $project['sector'] }}</p>
                        @endif
                    </div>
                </div>
                <p class="fx-prog-hero__lead">{{ $project['summary'] }}</p>
            </div>
        </section>

        <div class="fx-prog-wrap">
            {{-- Tab bar: in-page anchors, keyboard reachable --}}
            <nav class="fx-prog-tabs" aria-label="{{ __('programmes.tabs_label') }}" data-prog-tabs>
                <ul>
                    @foreach ($tabs as $i => $tab)
                        <li><a href="#{{ $tab }}" @if ($i === 0) aria-current="true" @endif><x-icon :name="$tabIcons[$tab]" />{{ __('programmes.tabs.'.$tab) }}</a></li>
                    @endforeach
                </ul>
            </nav>

            <div class="fx-prog-grid">
                <div class="fx-prog-main">
                    <section class="fx-prog-card" id="overview">
                        <h2 class="fx-prog-h2">{{ __('programmes.presentation') }}</h2>
                        <div class="fx-prog-prose">{!! nl2br(e($project['body'])) !!}</div>
                        @if ($pg['features'])
                            <ul class="fx-prog-features">
                                @foreach ($pg['features'] as $ft)
                                    <li>
                                        <span class="fx-prog-round fx-prog-round--green" aria-hidden="true"><x-icon :name="$iconOk($ft['icon'] ?? null)" /></span>
                                        <h3>{{ $ft['title'] ?? '' }}</h3>
                                        <p>{{ $ft['text'] ?? '' }}</p>
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        @if ($f['goal_minor'] || $project['status'] === 'fundraising')
                            <div class="fx-prog-funding" aria-label="{{ __('programmes.funding') }}">
                                <div class="fx-prog-funding__top">
                                    <div>
                                        <p class="fx-prog-label">{{ __('programmes.raised') }}</p>
                                        <p class="fx-prog-funding__raised" data-testid="raised">{{ $money($f['raised_minor']) }}</p>
                                        @if ($f['goal_minor'])<p class="fx-prog-muted">{{ __('programmes.of_goal', ['goal' => $money($f['goal_minor'])]) }}</p>@endif
                                    </div>
                                    <p class="fx-prog-funding__pct">{{ $f['percent_funded'] }}%</p>
                                </div>
                                <div class="fx-prog-bar" role="progressbar" aria-valuenow="{{ $f['percent_funded'] }}" aria-valuemin="0" aria-valuemax="100"><span style="width: {{ $f['percent_funded'] }}%"></span></div>
                                <dl class="fx-prog-funding__facts">
                                    <div><dt>{{ __('programmes.contributors') }}</dt><dd>{{ $project['contributors_count'] }}</dd></div>
                                    <div><dt>{{ __('programmes.spent') }}</dt><dd>{{ $money($f['spent_minor']) }}</dd></div>
                                    <div><dt>{{ __('programmes.balance') }}</dt><dd>{{ $money($f['balance_minor']) }}</dd></div>
                                </dl>
                                @if ($canContribute)
                                    <x-fx.button variant="primary" size="sm" :href="route('projects.contribute', $project['slug'])">{{ __('programmes.contribute') }}</x-fx.button>
                                @endif
                            </div>
                        @endif
                    </section>

                    @if ($pg['objectives'])
                        <section class="fx-prog-card" id="objectives">
                            <h2 class="fx-prog-h2">{{ __('programmes.objectives') }}</h2>
                            <ul class="fx-prog-objectives">
                                @foreach ($pg['objectives'] as $o)
                                    <li><span class="fx-prog-round fx-prog-round--gold" aria-hidden="true"><x-icon :name="$iconOk($o['icon'] ?? null)" /></span><p>{{ $o['title'] ?? '' }}</p></li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    @if ($pg['activities'])
                        <section class="fx-prog-card" id="activities">
                            <h2 class="fx-prog-h2">{{ __('programmes.activities') }}</h2>
                            <ol class="fx-prog-activities">
                                @foreach ($pg['activities'] as $n => $a)
                                    <li>
                                        <span class="fx-prog-num" aria-hidden="true">{{ str_pad((string) ($n + 1), 2, '0', STR_PAD_LEFT) }}</span>
                                        <span class="fx-prog-act-icon" aria-hidden="true"><x-icon :name="$iconOk($a['icon'] ?? null)" /></span>
                                        <div><h3>{{ $a['title'] ?? '' }}</h3>@if (! empty($a['text']))<p>{{ $a['text'] }}</p>@endif</div>
                                    </li>
                                @endforeach
                            </ol>
                        </section>
                    @endif

                    <section class="fx-prog-card" id="beneficiaries">
                        <h2 class="fx-prog-h2">{{ __('programmes.beneficiaries') }}</h2>
                        @if ($b['categories'] || $b['regions'])
                            <table class="fx-prog-table">
                                <thead><tr><th scope="col">{{ __('programmes.category') }}</th><th scope="col">{{ __('programmes.planned') }}</th><th scope="col">{{ __('programmes.actual') }}</th></tr></thead>
                                <tbody>
                                    @foreach (array_merge($b['categories'], $b['regions']) as $row)
                                        <tr><td>{{ $row['label'] }}</td><td>@number($row['planned'])</td><td>@number($row['actual'])</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                        @if ($b['named'])
                            <p class="fx-prog-muted">{{ __('programmes.supported') }} : {{ collect($b['named'])->pluck('name')->join(', ') }}</p>
                        @endif
                        @if (! $b['categories'] && ! $b['regions'] && ! $b['named'])
                            <p class="fx-prog-muted">{{ __('programmes.no_beneficiaries') }}</p>
                        @endif

                        @if ($project['kpis'])
                            <h3 class="fx-prog-h3">{{ __('programmes.kpis') }}</h3>
                            <div class="fx-prog-kpis">
                                @foreach ($project['kpis'] as $kpi)
                                    <div class="fx-prog-kpi">
                                        <p class="fx-prog-kpi__name">{{ $kpi['name'] }}</p>
                                        <p>{{ $num($kpi['actual']) }} / {{ $num($kpi['target']) }} {{ $kpi['unit'] }}</p>
                                        <div class="fx-prog-bar fx-prog-bar--thin"><span style="width: {{ $kpi['progress_percent'] }}%"></span></div>
                                        <p class="fx-prog-muted">{{ $kpi['progress_percent'] }}% @if ($kpi['as_of']) · {{ __('programmes.as_of', ['date' => $kpi['as_of']]) }} @endif</p>
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        @if ($project['milestones'])
                            <h3 class="fx-prog-h3">{{ __('programmes.timeline') }}</h3>
                            <ol class="fx-prog-timeline">
                                @foreach ($project['milestones'] as $m)
                                    <li @class(['is-done' => $m['completed_at']])>{{ $m['completed_at'] ? '✓' : '○' }} <strong>{{ $m['title'] }}</strong> @if ($m['due_date'])<span class="fx-prog-muted">({{ $m['due_date'] }})</span>@endif</li>
                                @endforeach
                            </ol>
                        @endif

                        @if ($project['spending_by_category'] || $contributions || $f['goal_minor'])
                            <div class="fx-prog-two">
                                <div>
                                    <h3 class="fx-prog-h3">{{ __('programmes.spending') }}</h3>
                                    @forelse ($project['spending_by_category'] as $s)
                                        <p class="fx-prog-row"><span>{{ $s['label'] }}</span><span>{{ $money($s['total_minor']) }}</span></p>
                                    @empty
                                        <p class="fx-prog-muted">{{ __('programmes.no_expenses') }}</p>
                                    @endforelse
                                    @foreach ($expenses as $e)
                                        <p class="fx-prog-expense">{{ $e['spent_on'] }} · {{ $e['category_label'] }} · {{ $money($e['amount_minor']) }}<br>
                                            <span class="fx-prog-muted">{{ $e['description'] }} @if ($e['supplier']) — {{ $e['supplier'] }} @endif @if ($e['receipt_url']) · <a href="{{ $e['receipt_url'] }}">{{ __('programmes.receipt') }}</a> @endif</span></p>
                                    @endforeach
                                </div>
                                <div>
                                    <h3 class="fx-prog-h3">{{ __('programmes.contributions') }}</h3>
                                    @forelse ($contributions as $c)
                                        <p class="fx-prog-row"><span>{{ $c['contributor'] }}</span><span>{{ $money($c['amount_minor']) }}</span></p>
                                    @empty
                                        <p class="fx-prog-muted">{{ __('programmes.first_contribution') }}</p>
                                    @endforelse
                                </div>
                            </div>
                        @endif

                        @if ($updates)
                            <h3 class="fx-prog-h3">{{ __('programmes.updates') }}</h3>
                            @foreach ($updates as $u)
                                <article class="fx-prog-update">
                                    <p class="fx-prog-muted">@date($u['published_at'])</p>
                                    <h4>{{ $u['title'] }}</h4>
                                    <p>{!! nl2br(e($u['body'])) !!}</p>
                                    @foreach ($u['attachments'] as $a)
                                        <a href="{{ $a['url'] }}">{{ $a['name'] }}</a>
                                    @endforeach
                                </article>
                            @endforeach
                        @endif
                    </section>

                    @if ($pg['partners'])
                        <section class="fx-prog-card" id="partners">
                            <h2 class="fx-prog-h2">{{ __('programmes.partners') }}</h2>
                            <ul class="fx-prog-partners">
                                @foreach ($pg['partners'] as $p)
                                    <li>
                                        @php $inner = ! empty($p['logo']) ? '<img src="'.e($p['logo']).'" alt="'.e($p['name'] ?? '').'" loading="lazy">' : '<span class="fx-prog-partner-badge">'.e($p['name'] ?? '').'</span>'; @endphp
                                        @if (! empty($p['url']))
                                            <a href="{{ $p['url'] }}" target="_blank" rel="noopener noreferrer" aria-label="{{ __('programmes.visit_partner', ['name' => $p['name'] ?? '']) }}">{!! $inner !!}</a>
                                        @else
                                            {!! $inner !!}
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    @if ($pg['faq'])
                        <section class="fx-prog-card" id="faq">
                            <h2 class="fx-prog-h2">{{ __('programmes.faq') }}</h2>
                            <div class="fx-prog-faq">
                                @foreach ($pg['faq'] as $q)
                                    <details><summary>{{ $q['question'] ?? '' }}</summary><p>{{ $q['answer'] ?? '' }}</p></details>
                                @endforeach
                            </div>
                        </section>
                    @endif
                </div>

                <aside class="fx-prog-side">
                    @php($video = $pg['video'] ?? null)
                    @php($poster = $pg['video_poster'] ?: app(\App\Support\MediaLibrary::class)->url('programme-video'))
                    @if ($video || $pg['video_poster'])
                        <div class="fx-prog-video" data-testid="programme-video">
                            @if ($video && ! $video['embed'])
                                <video controls preload="none" poster="{{ $poster }}" playsinline>
                                    <source src="{{ $video['url'] }}" type="video/mp4">
                                </video>
                            @else
                                <img src="{{ $poster }}" alt="" loading="lazy">
                                @if ($video)
                                    {{-- Click-to-load: the third-party player is only requested on demand (privacy, no autoplay). --}}
                                    <button type="button" class="fx-prog-video__play" data-embed="{{ $video['url'] }}" data-title="{{ $project['title'] }}" aria-label="{{ __('programmes.play_video') }}"><x-icon name="play" /></button>
                                @endif
                            @endif
                            <p class="fx-prog-video__caption">{{ __('programmes.video') }}</p>
                        </div>
                    @endif

                    <x-fx.button variant="primary" :href="$applyUrl" iconRight="arrow-right" block class="fx-prog-apply">{{ __('programmes.apply') }}</x-fx.button>
                    @if ($pg['brochure_url'])
                        <a class="fx-prog-brochure" href="{{ $pg['brochure_url'] }}" download data-testid="programme-brochure"><x-icon name="file-text" /><span>{{ __('programmes.brochure') }}@if (! empty($pg['brochure_meta']))<small class="fx-prog-brochure__meta">{{ $pg['brochure_meta'] }}</small>@endif</span><x-icon name="download" /></a>
                    @endif

                    <dl class="fx-prog-facts" aria-label="{{ __('programmes.details') }}">
                        <div><x-icon name="activity" /><dt>{{ __('programmes.status') }}</dt><dd>{{ __('programmes.statuses.'.$project['status']) }}</dd></div>
                        @if ($pg['launch_date'] ?? $project['start_date'])
                            <div><x-icon name="calendar" /><dt>{{ __('programmes.launch_date') }}</dt><dd>@date($pg['launch_date'] ?? $project['start_date'])</dd></div>
                        @endif
                        @if ($pg['duration'] || $project['end_date'])
                            <div><x-icon name="clock" /><dt>{{ __('programmes.duration') }}</dt><dd>{{ $pg['duration'] ?: ($project['start_date'].' → '.$project['end_date']) }}</dd></div>
                        @endif
                        @if ($pg['zone'] || $project['region'])
                            <div><x-icon name="map-pin" /><dt>{{ __('programmes.zone') }}</dt><dd>{{ $pg['zone'] ?: $project['region'] }}</dd></div>
                        @endif
                        @if ($pg['target_audience'])
                            <div><x-icon name="user" /><dt>{{ __('programmes.target') }}</dt><dd>{{ $pg['target_audience'] }}</dd></div>
                        @endif
                        @if ($pg['contact_email'])
                            <div><x-icon name="mail" /><dt>{{ __('programmes.contact') }}</dt><dd><a href="mailto:{{ $pg['contact_email'] }}">{{ $pg['contact_email'] }}</a></dd></div>
                        @endif
                    </dl>

                    @if ($docs->isNotEmpty())
                        <div class="fx-prog-docs" id="documents">
                            <h2 class="fx-prog-h2">{{ __('programmes.documents') }}</h2>
                            <ul>
                                @foreach ($docs as $d)
                                    <li>
                                        <x-icon name="file-text" class="fx-prog-docs__type" />
                                        <div><p>{{ $d['title'] ?? '' }}</p><span>{{ collect([$d['type'] ?? null, $d['size'] ?? null])->filter()->join(' • ') }}</span></div>
                                        @if (! empty($d['url']))
                                            <a href="{{ $d['url'] }}" download aria-label="{{ __('programmes.download', ['name' => $d['title'] ?? '']) }}"><x-icon name="download" /></a>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                            @if (Route::has('pages.documents'))
                                <a class="fx-prog-docs__all" href="{{ route('pages.documents') }}">{{ __('programmes.all_documents') }} <x-icon name="arrow-right" /></a>
                            @endif
                        </div>
                    @endif
                </aside>
            </div>
        </div>
    </div>
    <script>
        document.querySelectorAll('[data-embed]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var f = document.createElement('iframe');
                f.src = btn.getAttribute('data-embed') + '?autoplay=1';
                f.title = btn.getAttribute('data-title') || '';
                f.allow = 'autoplay; fullscreen; picture-in-picture';
                f.setAttribute('allowfullscreen', '');
                f.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
                f.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-presentation allow-popups');
                f.className = 'fx-prog-video__frame';
                btn.parentNode.replaceChild(f, btn);
            });
        });
        document.querySelectorAll('[data-prog-tabs] a').forEach(function (a, _, all) {
            a.addEventListener('click', function () {
                all.forEach(function (o) { o.removeAttribute('aria-current'); });
                a.setAttribute('aria-current', 'true');
            });
        });
    </script>
</x-layout>
