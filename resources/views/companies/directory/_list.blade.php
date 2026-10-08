    @vite('resources/css/fx/directory.css')
    <div class="fx-directory">
        <div class="fx-directory-wrap">
            <header class="fx-directory-head">
                <div class="fx-directory-title">
                    <p class="fx-directory-eyebrow">{{ __('directory.eyebrow') }}</p>
                    <h1 class="fx-directory-h1">{{ __('directory.title') }}</h1>
                </div>
                <p class="fx-directory-lead">{{ __('directory.lead') }}</p>
            </header>

            <form method="GET" action="{{ route('companies.index') }}" class="fx-directory-filters" role="search">
                <label class="fx-directory-field">
                    <span class="sr-only">{{ __('directory.search_placeholder') }}</span>
                    <x-icon name="search" />
                    <input class="fx-directory-input" type="search" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('directory.search_placeholder') }}">
                </label>
                <label>
                    <span class="sr-only">{{ __('directory.sectors') }}</span>
                    <select class="fx-directory-select" name="sector"><option value="">{{ __('directory.all_sectors') }}</option>@foreach ($sectors as $slug => $name)<option value="{{ $slug }}" @selected($filters['sector'] === $slug)>{{ $name }}</option>@endforeach</select>
                </label>
                <label>
                    <span class="sr-only">{{ __('directory.location') }}</span>
                    <select class="fx-directory-select" name="region"><option value="">{{ __('directory.all_regions') }}</option>@foreach ($regions as $key => $name)<option value="{{ $key }}" @selected($filters['region'] === $key)>{{ $name }}</option>@endforeach</select>
                </label>
                <button class="fx-directory-btn fx-directory-btn--primary" type="submit">{{ __('directory.search') }}</button>
                @if (array_filter($filters))<a class="fx-directory-clear" href="{{ route('companies.index') }}">{{ __('directory.clear') }}</a>@endif
            </form>
            @unless ($member)
                <p class="fx-directory-note" style="margin-bottom:16px">{{ __('directory.join_cta') }} @guest<a href="{{ route('login') }}"><b>{{ __('directory.sign_in') }}</b></a>@endguest</p>
            @endunless
            @error('region')<p class="fx-directory-error">{{ $message }}</p>@enderror

            @if ($page['data'] === [])
                <div class="fx-directory-empty">
                    <x-icon name="building-2" />
                    <h2>{{ __('directory.empty_title') }}</h2>
                    <p class="fx-directory-lead" style="margin:0 auto">{{ __('directory.empty_text') }}</p>
                </div>
            @else
                <ul class="fx-directory-grid">
                    @foreach ($page['data'] as $c)
                        <li>
                            <article class="fx-directory-card">
                                <div class="fx-directory-logo">
                                    @if ($c['logo_url'])<img src="{{ $c['logo_url'] }}" alt="" width="56" height="56" loading="lazy">@else<x-icon name="building-2" />@endif
                                </div>
                                <h2 class="fx-directory-name">{{ $c['name'] }}</h2>
                                <span class="fx-directory-badge"><x-icon name="badge-check" />{{ __('directory.verified') }}</span>
                                @if ($c['sectors'])<p class="fx-directory-meta">{{ collect($c['sectors'])->pluck('name')->take(2)->implode(', ') }}</p>@endif
                                <p class="fx-directory-meta">{{ collect([$c['region_name'], $c['city']])->filter()->implode(', ') }}</p>
                                @if (! empty($c['member_since']))<p class="fx-directory-meta">{{ __('directory.member_since', ['year' => $c['member_since']]) }}</p>@endif
                                <a class="fx-directory-link" href="{{ route('companies.show', $c['slug']) }}" data-company="{{ $c['slug'] }}">{{ __('directory.view_profile') }} <x-icon name="arrow-right" /><span class="sr-only">: {{ $c['name'] }}</span></a>
                            </article>
                        </li>
                    @endforeach
                </ul>
                @if ($page['meta']['next_cursor'] ?? null)
                    <div class="fx-directory-more">
                        <a class="fx-directory-btn fx-directory-btn--outline" href="{{ route('companies.index', array_filter($filters) + ['cursor' => $page['meta']['next_cursor']]) }}">{{ __('directory.more') }} <x-icon name="arrow-right" /></a>
                    </div>
                @endif
            @endif
        </div>
    </div>
