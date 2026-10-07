<x-fx-pages.shell :title="__('pages.common.faq')" :description="__('pages.faq.meta')">
    <x-fx-pages.hero
        :eyebrow="__('pages.faq.eyebrow')"
        :title="__('pages.faq.title')"
        :lead="__('pages.faq.lead')"
        :crumbs="[__('pages.common.faq') => null]"
    />

    <section class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container fx-pages-narrow">
            <div class="fx-pages-faq">
                @foreach (__('pages.faq.items') as $item)
                    <details>
                        <summary>{{ $item['q'] }}</summary>
                        <div>{{ $item['a'] }}</div>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    <x-fx-pages.cta :title="__('pages.faq.still')" :text="__('pages.faq.still_text')">
        <a class="fx-pages-btn fx-pages-btn--cta" href="{{ route('contact') }}"><x-icon name="mail" /> {{ __('pages.common.contact_us') }}</a>
        <a class="fx-pages-btn fx-pages-btn--ghost" href="{{ route('membership.index') }}">{{ __('pages.common.membership') }} <x-icon name="arrow-right" /></a>
    </x-fx-pages.cta>
</x-fx-pages.shell>
