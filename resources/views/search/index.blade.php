<x-layout :title="__('directory.search_title')">
    @vite('resources/css/fx/directory.css')
    <section class="fx-directory">
        <div class="fx-directory-wrap" style="max-width:900px">
            <header class="fx-directory-head" style="grid-template-columns:1fr">
                <div class="fx-directory-title">
                    <p class="fx-directory-eyebrow">{{ __('directory.search_eyebrow') }}</p>
                    <h1 class="fx-directory-h1">{{ $ready ? __('directory.search_for', ['q' => $q]) : __('directory.search_title') }}</h1>
                </div>
                <p class="fx-directory-lead">{{ __('directory.search_lead') }}</p>
            </header>

            <form method="GET" action="{{ route('search') }}" class="fx-directory-filters" role="search" style="grid-template-columns:1fr auto">
                <label class="fx-directory-field">
                    <span class="sr-only">{{ __('directory.search') }}</span>
                    <x-icon name="search" />
                    <input class="fx-directory-input" type="search" name="q" value="{{ $q }}" minlength="2" maxlength="120" placeholder="{{ __('directory.search_placeholder') }}">
                </label>
                <button class="fx-directory-btn fx-directory-btn--primary" type="submit">{{ __('directory.search') }}</button>
            </form>

            @if (! $ready)
                <p class="fx-directory-lead">{{ __('directory.search_prompt') }}</p>
            @else
                @unless ($member)
                    <p class="fx-directory-note">{{ __('directory.companies_members_only') }}</p>
                @endunless

                @forelse ($groups as $key => $items)
                    <section class="fx-directory-group" data-group="{{ $key }}">
                        <h2>{{ __('directory.group_'.$key) }} <small class="fx-directory-meta">({{ count($items) }})</small></h2>
                        <ul class="fx-directory-results">
                            @foreach ($items as $item)
                                <li><a class="fx-directory-result" href="{{ $item['url'] }}"><b>{{ $item['title'] }}</b><span>{{ \Illuminate\Support\Str::limit($item['text'], 160) }}</span></a></li>
                            @endforeach
                        </ul>
                    </section>
                @empty
                    <div class="fx-directory-empty" style="margin-top:20px"><x-icon name="search" /><p>{{ __('directory.search_none') }}</p></div>
                @endforelse
            @endif
        </div>
    </section>
</x-layout>
