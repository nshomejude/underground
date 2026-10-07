@props(['variant' => 'light'])
{{-- FR/EN language switcher. POST + CSRF to locale.switch; each button is a real submit so it works without JS. --}}
@php($current = app()->getLocale())
<form method="POST" action="{{ route('locale.switch') }}" {{ $attributes->merge(['class' => 'fx-locale-switch fx-locale-switch--'.$variant]) }} aria-label="{{ __('common.language.label') }}">
    @csrf
    <input type="hidden" name="redirect" value="{{ '/'.ltrim(request()->path(), '/') }}{{ request()->getQueryString() ? '?'.preg_replace('/(^|&)lang=[^&]*/', '', request()->getQueryString()) : '' }}">
    @foreach (\App\Http\Middleware\SetLocale::supported() as $code)
        <button type="submit" name="locale" value="{{ $code }}"
                class="fx-locale-switch__opt{{ $code === $current ? ' is-active' : '' }}"
                lang="{{ $code }}"
                @if ($code === $current) aria-current="true" @endif
                title="{{ __('common.language.'.$code, [], $code) }}">{{ strtoupper($code) }}</button>
    @endforeach
</form>
