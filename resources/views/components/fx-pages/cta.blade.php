@props(['title', 'text' => null])

<section class="fx-pages-section fx-pages-section--green">
    <div class="fx-pages-container fx-pages-cta">
        <div>
            <h2>{{ $title }}</h2>
            @if ($text)<p>{{ $text }}</p>@endif
        </div>
        <div class="fx-pages-hero__actions" style="margin-top:0">{{ $slot }}</div>
    </div>
</section>
