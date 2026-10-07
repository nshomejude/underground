<section class="fx-home-section fx-home-directory" aria-labelledby="fx-home-directory-title">
    <div class="fx-home-container">
        @include('home._heading', [
            'id' => 'fx-home-directory-title',
            'eyebrow' => __('home.directory.eyebrow'),
            'title' => __('home.directory.title'),
            'intro' => __('home.directory.intro'),
            'cta' => __('home.directory.cta'),
            'href' => $links['directory'],
        ])

        <form class="fx-home-search" method="GET" action="{{ $links['directory'] }}" role="search">
            <label class="fx-home-search__q">
                <span class="sr-only">{{ __('home.directory.search') }}</span>
                <x-home.icon name="search" />
                <input type="search" name="q" placeholder="{{ __('home.directory.search') }}" maxlength="120">
            </label>
            <label>
                <span class="sr-only">{{ __('home.directory.all_sectors') }}</span>
                <select name="sector">
                    <option value="">{{ __('home.directory.all_sectors') }}</option>
                    @foreach ($sectors as $slug => $name)
                        <option value="{{ $slug }}">{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <label>
                <span class="sr-only">{{ __('home.directory.all_regions') }}</span>
                <select name="region">
                    <option value="">{{ __('home.directory.all_regions') }}</option>
                    @foreach ($regions as $slug => $name)
                        <option value="{{ $slug }}">{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="fx-home-btn fx-home-btn--green">{{ __('home.directory.submit') }}</button>
        </form>

        @if ($companies === [])
            <p class="fx-home-directory__empty">{{ __('home.directory.empty') }}</p>
        @else
            <div class="fx-home-carousel" data-fx-carousel>
                <button type="button" class="fx-home-carousel__nav fx-home-carousel__nav--prev" data-fx-carousel-prev aria-label="{{ __('home.directory.previous') }}">
                    <x-home.icon name="chevron-left" />
                </button>
                <ul class="fx-home-carousel__track" role="list" data-fx-carousel-track>
                    @foreach ($companies as $company)
                        <li class="fx-home-company">
                            @if ($company['logo_url'])
                                <img class="fx-home-company__logo" src="{{ $company['logo_url'] }}" alt="" width="44" height="44" loading="lazy">
                            @else
                                <span class="fx-home-company__logo fx-home-company__logo--initials" aria-hidden="true">{{ mb_strtoupper(mb_substr($company['name'], 0, 2)) }}</span>
                            @endif
                            <h3>{{ $company['name'] }}</h3>
                            @if ($company['verified'])
                                <span class="fx-home-badge"><x-home.icon name="badge-check" /> {{ __('home.directory.verified') }}</span>
                            @endif
                            <ul class="fx-home-company__meta" role="list">
                                @if ($company['sector'])
                                    <li><x-home.icon name="tag" /> {{ $company['sector'] }}</li>
                                @endif
                                @if ($company['region'] || $company['city'])
                                    <li><x-home.icon name="map-pin" /> {{ collect([$company['region'], $company['city']])->filter()->join(', ') }}</li>
                                @endif
                                @if ($company['member_since'])
                                    <li><x-home.icon name="calendar" /> {{ __('home.directory.since', ['year' => $company['member_since']]) }}</li>
                                @endif
                            </ul>
                            <a href="{{ Route::has('companies.show') ? route('companies.show', $company['slug']) : $links['directory'] }}" class="fx-home-link">
                                {{ __('home.directory.profile') }}<span class="sr-only"> : {{ $company['name'] }}</span>
                                <x-home.icon name="arrow-right" />
                            </a>
                        </li>
                    @endforeach
                </ul>
                <button type="button" class="fx-home-carousel__nav fx-home-carousel__nav--next" data-fx-carousel-next aria-label="{{ __('home.directory.next') }}">
                    <x-home.icon name="chevron-right" />
                </button>
            </div>
            <script>
                document.querySelectorAll('[data-fx-carousel]').forEach(function (root) {
                    var track = root.querySelector('[data-fx-carousel-track]');
                    var step = function (dir) { track.scrollBy({ left: dir * track.clientWidth * 0.8, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }); };
                    root.querySelector('[data-fx-carousel-prev]').addEventListener('click', function () { step(-1); });
                    root.querySelector('[data-fx-carousel-next]').addEventListener('click', function () { step(1); });
                });
            </script>
        @endif
    </div>
</section>
