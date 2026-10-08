@php($fcfa = fn (int $n): string => number_format($n, 0, ',', "\u{202F}"))
@php($tints = ['green', 'blue', 'gold', 'purple', 'red'])
<x-adhesion.layout
    :title="__('adhesion.overview.title')"
    :subtitle="__('adhesion.overview.subtitle')"
    :lead="__('adhesion.overview.lead')"
    :crumb="__('adhesion.nav.overview')"
    :description="__('adhesion.overview.meta')"
    :nav="$nav"
>
    <section class="fx-adhesion-why" aria-labelledby="fx-adhesion-why">
        <div class="fx-adhesion-why__intro">
            <div>
                <h2 id="fx-adhesion-why" class="fx-adhesion-h2">{{ __('adhesion.overview.why_title') }}</h2>
                <p class="fx-adhesion-text">{{ __('adhesion.overview.why_text') }}</p>
            </div>
            @if ($members !== '')
                <div class="fx-adhesion-stat">
                    <x-icon name="users-round" class="fx-adhesion-stat__icon" />
                    <p><strong>{{ str_ends_with($members, '+') ? '+'.rtrim($members, '+') : $members }}</strong><span>{{ __('adhesion.overview.members_label') }}</span></p>
                    <x-icon name="chart-column" class="fx-adhesion-stat__chart" />
                </div>
            @endif
        </div>
        <ul class="fx-adhesion-tiles">
            @foreach (__('adhesion.overview.tiles') as $i => $tile)
                <li>
                    <span @class(['fx-adhesion-tiles__icon', 'is-gold' => $i === 3]) aria-hidden="true"><x-icon :name="$tile['icon']" /></span>
                    <span>{{ $tile['title'] }}</span>
                </li>
            @endforeach
        </ul>
    </section>

    <section id="categories" class="fx-adhesion-block" aria-labelledby="fx-adhesion-cat">
        <div class="fx-adhesion-head">
            <h2 id="fx-adhesion-cat" class="fx-adhesion-h2">{{ __('adhesion.overview.categories_title') }}</h2>
            <a class="fx-adhesion-link" href="{{ route('membership.index') }}">{{ __('adhesion.overview.all_categories') }} <x-icon name="arrow-right" /></a>
        </div>
        <div class="fx-adhesion-tiers">
            @foreach ($tiers as $i => $tier)
                @php($slug = $tier->slug->value)
                @php($copy = \Illuminate\Support\Facades\Lang::has('adhesion.tiers.'.$slug) ? __('adhesion.tiers.'.$slug) : null)
                @php($tierFees = $fees[$slug] ?? $fees['*'])
                <article class="fx-adhesion-tier fx-adhesion-tier--{{ $tints[$i % count($tints)] }}">
                    <span class="fx-adhesion-tier__icon" aria-hidden="true"><x-icon :name="$tier->icon" /></span>
                    <h3>{{ $copy['name'] ?? $tier->name }}</h3>
                    @php($content = $tier->content())
                    @php($features = $content->features(app()->getLocale()) ?: ($copy['features'] ?? []))
                    @if ($band = $content->band(app()->getLocale()))
                        <p class="fx-adhesion-tier__band" data-testid="tier-band">{{ $band }}</p>
                    @endif
                    <p class="fx-adhesion-tier__audience">{{ $content->audience(app()->getLocale()) ?? $copy['audience'] ?? $tier->audience }}</p>
                    <p class="fx-adhesion-tier__fee"><strong>{{ $fcfa($tierFees['annual']) }} {{ __('adhesion.currency') }}</strong> {{ __('adhesion.overview.per_year') }}</p>
                    <p class="fx-adhesion-tier__reg">{{ __('adhesion.overview.registration') }} {{ $fcfa($tierFees['registration']) }} {{ __('adhesion.currency') }}</p>
                    @if ($features !== [])
                        <ul class="fx-adhesion-checks">
                            @foreach ($features as $feature)
                                <li><x-icon name="check" /> {{ $feature }}</li>
                            @endforeach
                        </ul>
                    @endif
                    <a class="fx-adhesion-tier__more" href="{{ route('membership.apply', ['tier' => $slug]) }}">
                        {{ __('adhesion.overview.learn_more') }} <span class="fx-sr-only">— {{ $copy['name'] ?? $tier->name }}</span> <x-icon name="arrow-right" />
                    </a>
                </article>
            @endforeach
        </div>
    </section>

    <section id="processus" class="fx-adhesion-block" aria-labelledby="fx-adhesion-proc">
        <h2 id="fx-adhesion-proc" class="fx-adhesion-h2">{{ __('adhesion.overview.process_title') }}</h2>
        <p class="fx-adhesion-text">{{ __('adhesion.overview.process_sub') }}</p>
        <ol class="fx-adhesion-steps">
            @foreach (__('adhesion.overview.steps') as $step)
                <li>
                    <span class="fx-adhesion-steps__num" aria-hidden="true">{{ $loop->iteration }}</span>
                    <strong>{{ $step['title'] }}</strong>
                    <span>{{ $step['text'] }}</span>
                </li>
            @endforeach
        </ol>
    </section>

    <x-slot:band>
        <section class="fx-adhesion-band" aria-labelledby="fx-adhesion-band">
            <x-icon name="handshake" class="fx-adhesion-band__icon" />
            <div>
                <h2 id="fx-adhesion-band">{{ __('adhesion.overview.cta_title') }}</h2>
                <p>{{ __('adhesion.overview.cta_text') }}</p>
            </div>
            <a class="fx-adhesion-btn" href="{{ route('membership.index') }}#categories">{{ __('adhesion.become') }} <x-icon name="arrow-right" /></a>
        </section>
    </x-slot:band>
</x-adhesion.layout>
