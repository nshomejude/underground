{{-- FR/EN switch. Agent 10 owns locale switching; until its middleware lands
     the links carry ?lang= on the current URL and the active locale is shown. --}}
@php
    $locale = app()->getLocale();
@endphp

<ul {{ $attributes->merge(['class' => 'fx-lang']) }} role="list" aria-label="{{ __('shell.language') }}">
    @foreach (['fr' => 'FR', 'en' => 'EN'] as $code => $label)
        <li>
            <a href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}" hreflang="{{ $code }}" lang="{{ $code }}" @class(['is-active' => $locale === $code]) @if ($locale === $code) aria-current="true" @endif>{{ $label }}</a>
        </li>
    @endforeach
</ul>
