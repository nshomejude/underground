<x-fx-pages.shell :title="__('pages.careers.eyebrow')" :description="__('pages.careers.meta')">
    <x-fx-pages.hero
        :eyebrow="__('pages.careers.eyebrow')"
        :title="__('pages.careers.title')"
        :lead="__('pages.careers.lead')"
        :crumbs="[__('pages.careers.eyebrow') => null]"
        image="images/fx/pages/renforcement-capacites.webp"
        image-alt=""
    />

    <section class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container">
            <x-fx-pages.heading :eyebrow="__('pages.careers.why_eyebrow')" :title="__('pages.careers.why_title')" />
            <div class="fx-pages-grid fx-pages-grid--4">
                @foreach (__('pages.careers.traits') as $i => $trait)
                    <x-fx-pages.card :icon="$trait['icon']" :gold="$i % 2 === 1" :center="true" :title="$trait['title']" :text="$trait['text']" />
                @endforeach
            </div>
        </div>
    </section>

    <section class="fx-pages-section fx-pages-section--white">
        <div class="fx-pages-container">
            <x-fx-pages.heading :eyebrow="__('pages.careers.areas_eyebrow')" :title="__('pages.careers.areas_title')" />
            <div class="fx-pages-grid fx-pages-grid--3">
                @foreach (__('pages.careers.areas') as $area)
                    <x-fx-pages.card :icon="$area['icon']" :title="$area['title']" :text="$area['text']" />
                @endforeach
            </div>
        </div>
    </section>

    <x-fx-pages.cta :title="__('pages.careers.apply_title')" :text="__('pages.careers.apply_text')">
        <a class="fx-pages-btn fx-pages-btn--cta" href="mailto:{{ $careersEmail }}"><x-icon name="mail" /> {{ $careersEmail }}</a>
        <a class="fx-pages-btn fx-pages-btn--ghost" href="{{ route('inquiries.create') }}"><x-icon name="lock" /> {{ __('pages.inquiries.title') }}</a>
    </x-fx-pages.cta>
</x-fx-pages.shell>
