<section class="fx-pages-section fx-pages-heritage">
    <div class="fx-pages-container fx-pages-narrow">
        <p class="fx-pages-card__meta">{{ __('pages.legal.effective', ['date' => $effectiveDate]) }}</p>
        <div class="fx-pages-prose" style="margin-top:24px">
            @foreach ($sections as $section)
                <h2 style="font-size:1.35rem;margin:1.6em 0 .4em">{{ $section['title'] }}</h2>
                @foreach ((array) $section['body'] as $paragraph)
                    <p>{{ $paragraph }}</p>
                @endforeach
            @endforeach
            <h2 style="font-size:1.35rem;margin:1.6em 0 .4em">{{ __('pages.legal.contact_title') }}</h2>
            <p>{{ __('pages.legal.contact_text') }} <a href="mailto:{{ $email }}">{{ $email }}</a>.</p>
        </div>
    </div>
</section>
