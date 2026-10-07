@php($s = 'pages.governance.structure')
<x-fx-pages.shell :title="__('pages.common.governance')" :description="__('pages.governance.meta')">
    <x-fx-pages.hero
        :eyebrow="__('pages.governance.eyebrow')"
        :title="__('pages.governance.title')"
        :lead="__('pages.governance.lead')"
        :crumbs="[__('pages.common.about') => route('about'), __('pages.common.governance') => null]"
        image="images/fx/pages/pagode-douala.webp"
        :image-alt="__('pages.common.interim_alt_pagode')"
        :caption="__('pages.common.photo_pagode')"
        :caption-place="__('pages.common.photo_pagode_place')"
    >
        <nav class="fx-pages-anchor-nav" aria-label="{{ __('pages.common.governance') }}">
            @foreach (__('pages.governance.nav') as $anchor => $label)
                <a href="#{{ $anchor }}">{{ $label }}</a>
            @endforeach
        </nav>
    </x-fx-pages.hero>

    <section id="structure" class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container">
            <x-fx-pages.heading :eyebrow="__('pages.governance.structure.eyebrow')" :title="__('pages.governance.structure.title')" />
            <div class="fx-pages-org" role="list">
                <div class="fx-pages-org__node fx-pages-org__node--top" role="listitem"><strong>{{ __("$s.general_assembly") }}</strong><span>{{ __("$s.general_assembly_text") }}</span></div>
                <div class="fx-pages-org__arrow" aria-hidden="true"></div>
                <div class="fx-pages-org__node" role="listitem"><strong>{{ __("$s.board") }}</strong><span>{{ __("$s.board_text") }}</span></div>
                <div class="fx-pages-org__arrow" aria-hidden="true"></div>
                <div class="fx-pages-org__node fx-pages-org__node--top" role="listitem"><strong>{{ __("$s.executive") }}</strong><span>{{ __("$s.executive_text") }}</span></div>
                <div class="fx-pages-org__arrow" aria-hidden="true"></div>
                <div class="fx-pages-org__row">
                    <div class="fx-pages-org__node" role="listitem"><strong>{{ __("$s.secretariat") }}</strong><span>{{ __("$s.secretariat_text") }}</span></div>
                    <div class="fx-pages-org__node" role="listitem"><strong>{{ __("$s.regional") }}</strong><span>{{ __("$s.regional_text") }}</span></div>
                    <div class="fx-pages-org__node" role="listitem"><strong>{{ __("$s.committees") }}</strong><span>{{ __("$s.committees_text") }}</span></div>
                </div>
            </div>
        </div>
    </section>

    <section id="bureaux-regionaux" class="fx-pages-section fx-pages-section--cream">
        <div class="fx-pages-container fx-pages-split">
            <div>
                <x-fx-pages.heading :eyebrow="__('pages.governance.regional.eyebrow')" :title="__('pages.governance.regional.title')" />
                <p class="fx-pages-prose">{{ __('pages.governance.regional.text') }}</p>
                <p style="margin-top:20px"><a class="fx-pages-btn fx-pages-btn--green" href="{{ route('pages.regions') }}">{{ __('pages.governance.regional.link') }} <x-icon name="arrow-right" /></a></p>
            </div>
            <figure class="fx-pages-photo">
                <img src="{{ asset('images/fx/pages/mont-cameroun.webp') }}" alt="{{ __('pages.common.photo_mont') }}" width="454" height="224" loading="lazy">
                <figcaption>{{ __('pages.common.photo_mont') }}<span>{{ __('pages.common.photo_mont_place') }}</span></figcaption>
            </figure>
        </div>
    </section>

    <section id="bureau-executif" class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container">
            <x-fx-pages.heading :eyebrow="__('pages.governance.executive.eyebrow')" :title="__('pages.governance.executive.title')">
                <x-slot:action>
                    <a class="fx-pages-btn fx-pages-btn--outline" href="{{ route('team') }}">{{ __('pages.governance.executive.link') }} <x-icon name="arrow-right" /></a>
                </x-slot:action>
            </x-fx-pages.heading>
            <div class="fx-pages-grid fx-pages-grid--4">
                @foreach (__('pages.governance.executive.roles') as $i => $role)
                    <x-fx-pages.card :icon="$role['icon']" :gold="$i % 2 === 1" :center="true" :title="$role['title']" :text="$role['text']" />
                @endforeach
            </div>
        </div>
    </section>

    <section id="comites" class="fx-pages-section fx-pages-section--white">
        <div class="fx-pages-container">
            <x-fx-pages.heading :eyebrow="__('pages.governance.committees.eyebrow')" :title="__('pages.governance.committees.title')" />
            <div class="fx-pages-grid fx-pages-grid--3">
                @foreach (__('pages.governance.committees.items') as $item)
                    <x-fx-pages.card :icon="$item['icon']" :title="$item['title']" :text="$item['text']" />
                @endforeach
            </div>
        </div>
    </section>

    <section class="fx-pages-section fx-pages-heritage">
        <div class="fx-pages-container fx-pages-grid fx-pages-grid--2">
            <x-fx-pages.card id="statuts" icon="file-text" :meta="__('pages.governance.statutes.eyebrow')" :title="__('pages.governance.statutes.title')" :text="__('pages.governance.statutes.text')" :href="route('pages.documents').'#statuts'" :link="__('pages.governance.statutes.link')" level="h2" />
            <x-fx-pages.card id="rapports" icon="folder-open" :gold="true" :meta="__('pages.governance.reports.eyebrow')" :title="__('pages.governance.reports.title')" :text="__('pages.governance.reports.text')" :href="route('pages.documents').'#rapport'" :link="__('pages.governance.reports.link')" level="h2" />
        </div>
    </section>

    <x-fx-pages.cta :title="__('pages.about.cta_title')" :text="__('pages.about.cta_text')">
        <a class="fx-pages-btn fx-pages-btn--cta" href="{{ route('membership.index') }}"><x-icon name="user-plus" /> {{ __('pages.common.become_member') }}</a>
    </x-fx-pages.cta>
</x-fx-pages.shell>
