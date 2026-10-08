@php($join = route('membership.index').'#categories')
@php($membersShown = str_ends_with($members, '+') ? rtrim($members, '+') : $members)
<x-adhesion.layout
    :title="__('adhesion.benefits.title')"
    :subtitle="__('adhesion.benefits.subtitle')"
    :lead="__('adhesion.benefits.lead')"
    :crumb="__('adhesion.benefits.crumb')"
    :description="__('adhesion.benefits.meta')"
    :nav="$nav"
>
    <div class="fx-adhesion-promo">
        <span class="fx-adhesion-promo__icon" aria-hidden="true"><x-icon name="shield-check" /></span>
        <p>{{ __('adhesion.benefits.promo') }}</p>
        <a class="fx-adhesion-btn" href="{{ $join }}">{{ __('adhesion.become') }} <x-icon name="arrow-right" /></a>
    </div>

    <section class="fx-adhesion-block fx-adhesion-block--tight" aria-labelledby="fx-adhesion-ours">
        <div class="fx-adhesion-head">
            <div>
                <h2 id="fx-adhesion-ours" class="fx-adhesion-h2">{{ __('adhesion.benefits.ours_title') }}</h2>
                <p class="fx-adhesion-text">{{ __('adhesion.benefits.ours_sub') }}</p>
            </div>
            @if ($partnerBenefits)
                <a class="fx-adhesion-link" href="{{ $partnerBenefits }}">{{ __('adhesion.benefits.partner_link') }} <x-icon name="arrow-right" /></a>
            @endif
        </div>
        <ul class="fx-adhesion-benefits">
            @foreach (__('adhesion.benefits.items') as $i => $item)
                <li class="fx-adhesion-benefit">
                    <span @class(['fx-adhesion-benefit__icon', 'is-gold' => in_array($i, [2, 3, 7, 8], true), 'is-blue' => in_array($i, [1, 4, 5], true)]) aria-hidden="true"><x-icon :name="$item['icon']" /></span>
                    <h3>{{ $item['title'] }}</h3>
                    <p>{{ $item['text'] }}</p>
                    <img src="{{ asset('images/fx/adhesion/'.$item['image'].'.webp') }}" alt="" width="441" height="150" loading="lazy">
                </li>
            @endforeach
        </ul>
    </section>

    <x-slot:band>
        <section class="fx-adhesion-band" aria-labelledby="fx-adhesion-band">
            <x-icon name="chart-column" class="fx-adhesion-band__icon" />
            <div>
                <h2 id="fx-adhesion-band">{{ __('adhesion.benefits.results_title') }}</h2>
                <p>{{ $membersShown !== '' ? __('adhesion.benefits.results_text', ['count' => $membersShown]) : __('adhesion.benefits.results_text_plain') }}</p>
            </div>
            <a class="fx-adhesion-btn" href="{{ $join }}">{{ __('adhesion.become') }} <x-icon name="arrow-right" /></a>
        </section>
    </x-slot:band>
</x-adhesion.layout>
