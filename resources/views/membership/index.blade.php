@php($fcfa = fn (int $n): string => number_format($n, 0, ',', "\u{202F}"))
<x-fx-pages.shell :title="__('pages.common.membership')" :description="__('pages.membership.meta')">
    <x-fx-pages.hero
        :eyebrow="__('pages.membership.eyebrow')"
        :title="__('pages.membership.title')"
        :lead="__('pages.membership.lead')"
        :crumbs="[__('pages.common.membership') => null]"
        :image="app(\App\Support\MediaLibrary::class)->url('membership-hero')"
        :image-alt="__('pages.common.interim_alt_monument')"
        :caption="__('pages.common.photo_monument')"
        :caption-place="__('pages.common.photo_monument_place')"
    >
        <x-slot:actions>
            <a class="fx-pages-btn fx-pages-btn--cta" href="#categories"><x-icon name="user-plus" /> {{ __('pages.common.become_member') }}</a>
            <a class="fx-pages-btn fx-pages-btn--ghost" href="{{ route('membership.track') }}"><x-icon name="scan-line" /> {{ __('pages.membership.track_link') }}</a>
        </x-slot:actions>
    </x-fx-pages.hero>

    <section id="categories" class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container">
            <x-fx-pages.heading :eyebrow="__('pages.membership.tiers_eyebrow')" :title="__('pages.membership.tiers_title')" :aside="__('pages.membership.tiers_aside')" />
            <div class="fx-pages-grid fx-pages-grid--3">
                @foreach ($tiers as $i => $tier)
                    @php($tierFees = $fees[$tier->slug->value] ?? null)
                    <div class="fx-pages-card">
                        <span @class(['fx-pages-card__icon', 'fx-pages-card__icon--gold' => $i % 2 === 1]) aria-hidden="true"><x-icon :name="$tier->icon" /></span>
                        <h3 class="fx-pages-card__title">{{ $tier->name }}</h3>
                        @php($content = $tier->content())
                        @if ($band = $content->band(app()->getLocale()))
                            <p class="fx-pages-card__band" data-testid="tier-band">{{ $band }}</p>
                        @endif
                        <p class="fx-pages-card__text">{{ $content->audience(app()->getLocale()) ?? $tier->audience }}</p>
                        @if ($features = $content->features(app()->getLocale()))
                            <ul class="fx-pages-card__checks">
                                @foreach ($features as $feature)
                                    <li><x-icon name="check" /> {{ $feature }}</li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($tierFees)
                            <p class="fx-pages-price" style="margin:8px 0 0">{{ $fcfa($tierFees['annual']) }} <small>{{ __('pages.membership.currency') }} {{ __('pages.membership.per_year') }}</small></p>
                            <p class="fx-pages-card__text" style="font-size:.85rem">+ {{ $fcfa($tierFees['registration']) }} {{ __('pages.membership.currency') }} — {{ __('pages.membership.registration') }} ({{ __('pages.membership.registration_note') }})</p>
                        @endif
                        <a class="fx-pages-btn fx-pages-btn--cta" style="margin-top:auto;align-self:flex-start" href="{{ route('membership.apply', ['tier' => $tier->slug->value]) }}">
                            {{ __('pages.membership.apply') }} <span class="sr-only">— {{ $tier->name }}</span> <x-icon name="arrow-right" />
                        </a>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    @if ($fees)
        <section id="frais" class="fx-pages-section fx-pages-section--cream">
            <div class="fx-pages-container">
                <x-fx-pages.heading :eyebrow="__('pages.membership.fees_eyebrow')" :title="__('pages.membership.fees_title')" :aside="__('pages.membership.fees_aside')" />
                <div class="fx-pages-table-wrap">
                    <table class="fx-pages-fees">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('pages.membership.tier') }}</th>
                                <th scope="col" class="num">{{ __('pages.membership.registration') }}</th>
                                <th scope="col" class="num">{{ __('pages.membership.annual') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tiers as $tier)
                                @continue(! isset($fees[$tier->slug->value]))
                                <tr>
                                    <th scope="row">{{ $tier->name }}</th>
                                    <td class="num">{{ $fcfa($fees[$tier->slug->value]['registration']) }} {{ __('pages.membership.currency') }}</td>
                                    <td class="num">{{ $fcfa($fees[$tier->slug->value]['annual']) }} {{ __('pages.membership.currency') }} {{ __('pages.membership.per_year') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endif

    <section class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container">
            <x-fx-pages.heading :eyebrow="__('pages.membership.steps_eyebrow')" :title="__('pages.membership.steps_title')" />
            <ol class="fx-pages-steps">
                @foreach (__('pages.membership.steps') as $step)
                    <li><strong>{{ $step['title'] }}</strong><span>{{ $step['text'] }}</span></li>
                @endforeach
            </ol>
        </div>
    </section>

    <section class="fx-pages-section fx-pages-section--white">
        <div class="fx-pages-container">
            <x-fx-pages.heading :eyebrow="__('pages.membership.benefits_eyebrow')" :title="__('pages.membership.benefits_title')">
                <x-slot:action>
                    <a class="fx-pages-btn fx-pages-btn--outline" href="{{ route('membership.cards') }}">{{ __('pages.membership.cards_link') }} <x-icon name="arrow-right" /></a>
                    <a class="fx-pages-btn fx-pages-btn--outline" href="{{ route('plans.public') }}">{{ __('pages.membership.plans_link') }} <x-icon name="arrow-right" /></a>
                </x-slot:action>
            </x-fx-pages.heading>
            <div class="fx-pages-grid fx-pages-grid--4">
                @foreach (__('pages.membership.benefits') as $i => $benefit)
                    <x-fx-pages.card :icon="$benefit['icon']" :gold="$i % 2 === 1" :center="true" :title="$benefit['title']" />
                @endforeach
            </div>
        </div>
    </section>

    <section class="fx-pages-section fx-pages-section--cream">
        <div class="fx-pages-container fx-pages-narrow">
            <x-fx-pages.heading :eyebrow="__('pages.faq.eyebrow')" :title="__('pages.common.faq')" />
            <div class="fx-pages-faq">
                @foreach (array_slice(__('pages.faq.items'), 0, 4) as $item)
                    <details>
                        <summary>{{ $item['q'] }}</summary>
                        <div>{{ $item['a'] }}</div>
                    </details>
                @endforeach
            </div>
        </div>
    </section>
</x-fx-pages.shell>
