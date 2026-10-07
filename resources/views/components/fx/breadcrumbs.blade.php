@props([
    // list of ['label' => string, 'href' => ?string]; the last item is the current page.
    'items' => [],
])

<nav {{ $attributes->merge(['class' => 'fx-breadcrumbs']) }} aria-label="{{ __('shell.breadcrumbs') }}">
    <ol>
        @foreach ($items as $item)
            <li>
                @unless ($loop->first)<x-icon name="chevron-right" class="fx-icon" />@endunless
                @if (! $loop->last && ! empty($item['href']))
                    <a href="{{ $item['href'] }}">{{ $item['label'] }}</a>
                @else
                    <span @if ($loop->last) aria-current="page" @endif>{{ $item['label'] }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
