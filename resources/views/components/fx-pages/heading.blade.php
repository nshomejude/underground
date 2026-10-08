@props(['eyebrow' => null, 'title', 'aside' => null, 'tag' => 'h2', 'id' => null])

<div {{ $attributes->merge(['class' => 'fx-pages-heading']) }}>
    <div class="fx-pages-heading__main">
        @if ($eyebrow)
            <span class="fx-pages-eyebrow">{{ $eyebrow }}</span>
        @endif
        <{{ $tag }} class="fx-pages-heading__title" @if ($id) id="{{ $id }}" @endif>{{ $title }}</{{ $tag }}>
    </div>
    @if ($aside || isset($action))
        <div class="fx-pages-heading__aside">
            @if ($aside)<p style="margin:0 0 12px">{{ $aside }}</p>@endif
            {{ $action ?? '' }}
        </div>
    @endif
</div>
