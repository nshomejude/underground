<x-fx-pages.shell :title="__('pages.team.title')" :description="__('pages.team.meta')">
    <x-fx-pages.hero
        :eyebrow="__('pages.team.eyebrow')"
        :title="__('pages.team.title')"
        :lead="__('pages.team.lead')"
        :crumbs="[__('pages.common.leadership') => null]"
    />

    <section class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container">
            <x-fx-pages.heading :eyebrow="__('pages.team.list_eyebrow')" :title="__('pages.team.list_title')">
                <x-slot:action>
                    <a class="fx-pages-btn fx-pages-btn--outline" href="{{ route('pages.governance') }}">{{ __('pages.team.governance_link') }} <x-icon name="arrow-right" /></a>
                </x-slot:action>
            </x-fx-pages.heading>

            <div class="fx-pages-grid fx-pages-grid--3">
                @foreach ($leaders as $leader)
                    <article class="fx-pages-card fx-pages-card--center">
                        @if (! empty($leader['portrait']))
                            <img src="{{ $founderPortraitSrc }}" alt="{{ __('pages.team.portrait', ['name' => $leader['name']]) }}" width="112" height="112" loading="lazy"
                                 style="width:112px;height:112px;border-radius:999px;object-fit:cover;border:3px solid var(--fxp-gold)">
                        @else
                            <span class="fx-pages-card__icon" aria-hidden="true" style="width:112px;height:112px"><x-icon :name="$leader['icon']" /></span>
                        @endif
                        <h3 class="fx-pages-card__title">{{ $leader['name'] }}</h3>
                        <p class="fx-pages-card__meta">{{ $leader['title'] }}</p>
                        <p class="fx-pages-card__text">{{ $leader['background'] }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <x-fx-pages.cta :title="__('pages.careers.title')" :text="__('pages.careers.lead')">
        <a class="fx-pages-btn fx-pages-btn--cta" href="{{ route('careers') }}">{{ __('pages.careers.eyebrow') }} <x-icon name="arrow-right" /></a>
    </x-fx-pages.cta>
</x-fx-pages.shell>
