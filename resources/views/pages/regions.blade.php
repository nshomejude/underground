<x-fx-pages.shell :title="__('pages.common.regions')" :description="__('pages.regions.meta')">
    <x-fx-pages.hero
        :eyebrow="__('pages.regions.eyebrow')"
        :title="__('pages.regions.title')"
        :lead="__('pages.regions.lead')"
        :crumbs="[__('pages.common.about') => route('about'), __('pages.common.regions') => null]"
    />

    <section id="coordinations" class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container">
            <x-fx-pages.heading :eyebrow="__('pages.regions.list_eyebrow')" :title="__('pages.regions.list_title')" />
            <div class="fx-pages-split" style="align-items:start">
                <div class="fx-pages-panel">
                    <x-fx-pages.regions-map />
                </div>
                <div class="fx-pages-grid fx-pages-grid--2">
                    @foreach ($regions as $slug)
                        <x-fx-pages.card
                            :id="'region-'.$slug"
                            icon="map-pin"
                            :title="__('pages.regions.names.'.$slug.'.name')"
                            :meta="__('pages.regions.capital').' : '.__('pages.regions.names.'.$slug.'.capital')"
                            :text="trans_choice('pages.regions.members', $counts[$slug] ?? 0, ['count' => $counts[$slug] ?? 0])"
                        />
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <section id="contacts" class="fx-pages-section fx-pages-section--cream">
        <div class="fx-pages-container fx-pages-narrow">
            <x-fx-pages.heading :eyebrow="__('pages.regions.contacts_eyebrow')" :title="__('pages.regions.contacts_title')" />
            <p class="fx-pages-prose">{{ __('pages.regions.contacts_text') }}</p>
            <p style="margin-top:20px"><a class="fx-pages-btn fx-pages-btn--green" href="{{ route('contact') }}"><x-icon name="mail" /> {{ __('pages.common.contact_us') }}</a></p>
        </div>
    </section>
</x-fx-pages.shell>
