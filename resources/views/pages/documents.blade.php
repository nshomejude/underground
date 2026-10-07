<x-fx-pages.shell :title="__('pages.common.documents')" :description="__('pages.documents.meta')">
    <x-fx-pages.hero
        :eyebrow="__('pages.documents.eyebrow')"
        :title="__('pages.documents.title')"
        :lead="__('pages.documents.lead')"
        :crumbs="[__('pages.common.about') => route('about'), __('pages.common.documents') => null]"
    />

    <section class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container fx-pages-narrow">
            <ul class="fx-pages-docs">
                @foreach (__('pages.documents.items') as $doc)
                    <li id="{{ $doc['id'] }}" class="fx-pages-doc">
                        <span class="fx-pages-doc__icon" aria-hidden="true"><x-icon :name="$doc['icon']" /></span>
                        <div class="fx-pages-doc__body">
                            <span class="fx-pages-card__meta">{{ $doc['category'] }}</span>
                            <h2 class="fx-pages-doc__title">{{ $doc['title'] }}</h2>
                            <p class="fx-pages-doc__text">{{ $doc['text'] }} <em>{{ __('pages.common.on_request') }}.</em></p>
                        </div>
                        <a class="fx-pages-btn fx-pages-btn--outline" href="{{ route('contact') }}">{{ __('pages.common.request') }}<span class="sr-only"> : {{ $doc['title'] }}</span></a>
                    </li>
                @endforeach
            </ul>
            <p class="fx-pages-prose" style="margin-top:28px;font-size:.95rem">{{ __('pages.documents.note') }}</p>
            <p style="margin-top:16px"><a class="fx-pages-btn fx-pages-btn--green" href="{{ route('account.documents') }}"><x-icon name="folder-open" /> {{ __('pages.documents.member_docs') }}</a></p>
        </div>
    </section>
</x-fx-pages.shell>
