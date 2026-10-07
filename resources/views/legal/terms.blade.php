<x-fx-pages.shell :title="__('pages.legal.terms')">
    <x-fx-pages.hero
        :eyebrow="__('pages.legal.eyebrow')"
        :title="__('pages.legal.terms')"
        :lead="__('pages.legal.terms_intro')"
        :crumbs="[__('pages.legal.terms') => null]"
    />

    @include('legal._sections', ['sections' => __('pages.legal.terms_sections'), 'email' => 'legal@fecapme.example'])
</x-fx-pages.shell>
