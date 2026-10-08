<x-fx-pages.shell :title="__('pages.legal.privacy')">
    <x-fx-pages.hero
        :eyebrow="__('pages.legal.eyebrow')"
        :title="__('pages.legal.privacy')"
        :lead="__('pages.legal.privacy_intro')"
        :crumbs="[__('pages.legal.privacy') => null]"
    />

    @include('legal._sections', ['sections' => __('pages.legal.privacy_sections'), 'email' => 'privacy@fecapme.example'])
</x-fx-pages.shell>
