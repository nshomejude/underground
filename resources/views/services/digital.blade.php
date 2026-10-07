<x-layout :title="__('directory.digital_eyebrow')" :description="__('directory.digital_lead')">
    @vite('resources/css/fx/directory.css')
    @php
        $services = [
            ['key' => 'accounting', 'icon' => 'file-text', 'url' => route('membership.index')],
            ['key' => 'erp', 'icon' => 'briefcase', 'url' => route('membership.index')],
            ['key' => 'my', 'icon' => 'user', 'url' => auth()->check() ? route('account.show') : route('login')],
            ['key' => 'api', 'icon' => 'key-round', 'url' => route('developers')],
        ];
    @endphp
    <section class="fx-directory fx-directory--band">
        <div class="fx-directory-wrap">
            <header class="fx-directory-head">
                <div class="fx-directory-title">
                    <p class="fx-directory-eyebrow">{{ __('directory.digital_eyebrow') }}</p>
                    <h1 class="fx-directory-h1">{{ __('directory.digital_title') }}</h1>
                </div>
                <p class="fx-directory-lead">{{ __('directory.digital_lead') }}</p>
            </header>
            <ul class="fx-directory-services" style="list-style:none;margin:0;padding:0">
                @foreach ($services as $s)
                    <li class="fx-directory-service" id="{{ $s['key'] }}">
                        <h3><x-icon :name="$s['icon']" />{{ __('directory.svc_'.$s['key']) }}</h3>
                        <p>{{ __('directory.svc_'.$s['key'].'_text') }}</p>
                        <a href="{{ $s['url'] }}">{{ __('directory.learn_more') }} →</a>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
</x-layout>
