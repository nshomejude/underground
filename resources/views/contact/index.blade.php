<x-fx-pages.shell :title="__('pages.contact.title')" :description="__('pages.contact.meta')">
    <x-fx-pages.hero
        :eyebrow="__('pages.contact.eyebrow')"
        :title="__('pages.contact.title')"
        :lead="__('pages.contact.lead')"
        :crumbs="[__('pages.common.contact_us') => null]"
    />

    <section class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container">
            <div class="fx-pages-grid fx-pages-grid--3">
                <x-fx-pages.card icon="mail" :title="__('pages.contact.general')" :text="__('pages.contact.general_text')">
                    <a class="fx-pages-card__link" href="mailto:{{ $generalEmail }}">{{ $generalEmail }}</a>
                </x-fx-pages.card>
                <x-fx-pages.card icon="phone" :gold="true" :title="__('pages.contact.phone')" :text="__('pages.contact.phone_text')">
                    <a class="fx-pages-card__link" href="tel:{{ preg_replace('/[^+\d]/', '', $generalPhone) }}">{{ $generalPhone }}</a>
                </x-fx-pages.card>
                <x-fx-pages.card icon="lock" :title="__('pages.contact.confidential')" :text="__('pages.contact.confidential_text')">
                    <a class="fx-pages-card__link" href="{{ route('inquiries.create') }}">{{ __('pages.inquiries.title') }} &rarr;</a>
                </x-fx-pages.card>
            </div>
            <p class="fx-pages-prose" style="margin-top:24px;font-size:.95rem">
                {{ __('pages.contact.track_intro') }}
                <a href="{{ route('membership.track') }}">{{ __('pages.contact.track_membership') }}</a> ·
                <a href="{{ route('inquiries.track') }}">{{ __('pages.contact.track_inquiry') }}</a>
            </p>
        </div>
    </section>

    @if ($departments)
        <section class="fx-pages-section fx-pages-section--white">
            <div class="fx-pages-container">
                <x-fx-pages.heading :eyebrow="__('pages.contact.departments_eyebrow')" :title="__('pages.contact.departments_title')" />
                <div class="fx-pages-grid fx-pages-grid--3">
                    @foreach ($departments as $label => $mailbox)
                        <x-fx-pages.card :title="$label" :href="'mailto:'.$mailbox" :link="$mailbox" />
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @if ($offices)
        <section class="fx-pages-section fx-pages-section--cream">
            <div class="fx-pages-container">
                <x-fx-pages.heading :eyebrow="__('pages.contact.offices_eyebrow')" :title="__('pages.contact.offices_title')">
                    <x-slot:action>
                        <a class="fx-pages-btn fx-pages-btn--outline" href="{{ route('pages.regions') }}">{{ __('pages.common.regions') }} <x-icon name="arrow-right" /></a>
                    </x-slot:action>
                </x-fx-pages.heading>
                <div class="fx-pages-grid fx-pages-grid--2">
                    @foreach ($offices as $office)
                        <x-fx-pages.card icon="map-pin" :title="$office['city'].', '.$office['region']" :meta="$office['note']">
                            @if ($office['address'])<p class="fx-pages-card__text">{!! nl2br(e($office['address'])) !!}</p>@endif
                            @if ($office['phone'])<a class="fx-pages-card__text" href="tel:{{ preg_replace('/[^+\d]/', '', $office['phone']) }}">{{ $office['phone'] }}</a>@endif
                            @if ($office['email'])<a class="fx-pages-card__text" href="mailto:{{ $office['email'] }}">{{ $office['email'] }}</a>@endif
                        </x-fx-pages.card>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container fx-pages-narrow">
            <x-fx-pages.heading :eyebrow="__('pages.faq.eyebrow')" :title="__('pages.contact.faq_title')" />
            <div class="fx-pages-faq">
                @foreach (__('pages.contact.faq') as $item)
                    <details><summary>{{ $item['q'] }}</summary><div>{{ $item['a'] }}</div></details>
                @endforeach
            </div>
        </div>
    </section>
</x-fx-pages.shell>
