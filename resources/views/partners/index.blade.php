<x-fx-pages.shell :title="__('pages.partners.title')" :description="__('pages.partners.meta')">
    <div class="relative isolate overflow-hidden">
        <x-network-grid />
        <x-fx-pages.hero
            :eyebrow="__('pages.partners.eyebrow')"
            :title="__('pages.partners.title')"
            :lead="__('pages.partners.lead')"
            :crumbs="[__('pages.common.about') => route('about'), __('pages.partners.eyebrow') => null]"
        />
    </div>

    <section class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container">
            <x-fx-pages.heading :eyebrow="__('pages.partners.categories_eyebrow')" :title="__('pages.partners.categories_title')" />
            <div class="fx-pages-grid fx-pages-grid--3">
                @foreach ($categories as $i => $category)
                    <x-fx-pages.card :icon="$category['icon']" :gold="$i % 2 === 1" :title="$category['title']" :text="$category['body']" />
                @endforeach
            </div>
        </div>
    </section>

    <x-fx-pages.cta :title="__('pages.partners.cta_title')" :text="__('pages.partners.cta_text')">
        <a class="fx-pages-btn fx-pages-btn--cta" href="{{ route('contact') }}"><x-icon name="mail" /> {{ __('pages.common.contact_us') }}</a>
    </x-fx-pages.cta>
</x-fx-pages.shell>
