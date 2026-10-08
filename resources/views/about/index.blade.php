<x-fx-pages.shell :title="__('pages.common.about')" :description="__('pages.about.meta')">
    <x-fx-pages.hero
        :eyebrow="__('pages.about.eyebrow')"
        :title="__('pages.about.title')"
        :lead="__('pages.about.lead')"
        :crumbs="[__('pages.common.about') => null]"
        image="images/fx/pages/monument-reunification.webp"
        :image-alt="__('pages.common.interim_alt_monument')"
        :caption="__('pages.common.photo_monument')"
        :caption-place="__('pages.common.photo_monument_place')"
    >
        <nav class="fx-pages-anchor-nav" aria-label="{{ __('pages.common.about') }}">
            @foreach (__('pages.about.nav') as $anchor => $label)
                <a href="#{{ $anchor }}">{{ $label }}</a>
            @endforeach
        </nav>
    </x-fx-pages.hero>

    <section id="qui-sommes-nous" class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container fx-pages-split">
            <div>
                <x-fx-pages.heading :eyebrow="__('pages.about.who.eyebrow')" :title="__('pages.about.who.title')" />
                <div class="fx-pages-prose">
                    @foreach (__('pages.about.who.body') as $paragraph)
                        <p>{{ $paragraph }}</p>
                    @endforeach
                </div>
            </div>
            <figure class="fx-pages-photo">
                <img src="{{ asset('images/fx/pages/monument-yaounde.webp') }}" alt="{{ __('pages.common.interim_alt_monument') }}" width="756" height="404" loading="lazy">
                <figcaption>{{ __('pages.common.photo_monument') }}<span>{{ __('pages.common.photo_monument_place') }}</span></figcaption>
            </figure>
        </div>
    </section>

    <section id="mission-vision" class="fx-pages-section fx-pages-section--cream">
        <div class="fx-pages-container">
            <x-fx-pages.heading :eyebrow="__('pages.about.mission.eyebrow')" :title="__('pages.about.mission.title')" />
            <div class="fx-pages-grid fx-pages-grid--2">
                <x-fx-pages.card icon="target" :title="__('pages.about.mission.mission_title')" :text="__('pages.about.mission.mission_text')" />
                <x-fx-pages.card icon="eye" :gold="true" :title="__('pages.about.mission.vision_title')" :text="__('pages.about.mission.vision_text')" />
            </div>
        </div>
    </section>

    <section id="histoire" class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container fx-pages-narrow">
            <x-fx-pages.heading :eyebrow="__('pages.about.history.eyebrow')" :title="__('pages.about.history.title')" />
            <ol class="fx-pages-timeline">
                @foreach (__('pages.about.history.items') as $item)
                    <li>
                        <span class="fx-pages-timeline__year">{{ $item['label'] }}</span>
                        <p class="fx-pages-timeline__text">{{ $item['text'] }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    <section id="mandat" class="fx-pages-section fx-pages-section--white">
        <div class="fx-pages-container">
            <x-fx-pages.heading :eyebrow="__('pages.about.mandate.eyebrow')" :title="__('pages.about.mandate.title')" :aside="__('pages.about.mandate.aside')" />
            <div class="fx-pages-grid fx-pages-grid--3">
                @foreach (__('pages.about.mandate.items') as $i => $item)
                    <x-fx-pages.card :icon="$item['icon']" :gold="$i % 2 === 1" :center="true" :title="$item['title']" :text="$item['text']" />
                @endforeach
            </div>
        </div>
    </section>

    <section id="valeurs" class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container">
            <x-fx-pages.heading :eyebrow="__('pages.about.values.eyebrow')" :title="__('pages.about.values.title')" />
            <div class="fx-pages-grid fx-pages-grid--4">
                @foreach (__('pages.about.values.items') as $item)
                    <x-fx-pages.card :icon="$item['icon']" :title="$item['title']" :text="$item['text']" />
                @endforeach
            </div>
        </div>
    </section>

    <section id="impact" class="fx-pages-section fx-pages-section--green">
        <div class="fx-pages-container">
            <x-fx-pages.heading :eyebrow="__('pages.about.impact.eyebrow')" :title="__('pages.about.impact.title')" />
            @php($stats = app(\Application\Content\Queries\PublicStatistics::class)->homepage())
            @if ($stats)
                <div class="fx-pages-stats" style="margin-bottom:32px">
                    @foreach ($stats as $stat)
                        <div>
                            <div class="fx-pages-stat__value">{{ $stat['value'] ?? '' }}</div>
                            <div class="fx-pages-stat__label">{{ $stat['label'] ?? '' }}</div>
                        </div>
                    @endforeach
                </div>
            @endif
            <div class="fx-pages-grid fx-pages-grid--3">
                @foreach (__('pages.about.impact.items') as $item)
                    <x-fx-pages.card :icon="$item['icon']" :gold="true" :title="$item['title']" :text="$item['text']" />
                @endforeach
            </div>
        </div>
    </section>

    <section id="partenaires" class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container">
            <x-fx-pages.heading :eyebrow="__('pages.about.partners.eyebrow')" :title="__('pages.about.partners.title')" :aside="__('pages.about.partners.aside')">
                <x-slot:action>
                    <a class="fx-pages-btn fx-pages-btn--outline" href="{{ route('partners') }}">{{ __('pages.about.partners.link') }} <x-icon name="arrow-right" /></a>
                </x-slot:action>
            </x-fx-pages.heading>
            <div class="fx-pages-grid fx-pages-grid--3">
                @foreach (array_slice($partnerCategories, 0, 6) as $item)
                    <x-fx-pages.card :icon="$item['icon']" :title="$item['title']" :text="$item['body']" />
                @endforeach
            </div>
        </div>
    </section>

    <x-fx-pages.cta :title="__('pages.about.cta_title')" :text="__('pages.about.cta_text')">
        <a class="fx-pages-btn fx-pages-btn--cta" href="{{ route('membership.index') }}"><x-icon name="user-plus" /> {{ __('pages.common.become_member') }}</a>
        <a class="fx-pages-btn fx-pages-btn--ghost" href="{{ route('pages.governance') }}">{{ __('pages.common.governance') }} <x-icon name="arrow-right" /></a>
    </x-fx-pages.cta>
</x-fx-pages.shell>
