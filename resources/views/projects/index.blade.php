<x-layout title="Projects">
    @vite('resources/css/fx/directory.css')
    <section class="fx-directory">
        <div class="fx-directory-wrap">
            <header class="fx-directory-head">
                <div class="fx-directory-title">
                    <p class="fx-directory-eyebrow">{{ __('directory.programmes_eyebrow') }}</p>
                    <h1 class="fx-directory-h1">{{ __('directory.programmes_title') }}</h1>
                </div>
                <p class="fx-directory-lead">{{ __('directory.programmes_lead') }}</p>
            </header>

            @if ($projects === [])
                <div class="fx-directory-empty"><x-icon name="folder-open" /><p>{{ __('directory.programmes_empty') }}</p></div>
            @else
                <ul class="fx-directory-programmes">
                    @foreach ($projects as $project)
                        <li class="fx-directory-programme" style="--img:url({{ asset('images/fx/directory/programme-'.($loop->index % 6 + 1).'.webp') }})">
                            <span class="fx-directory-programme-icon"><x-icon name="{{ $project['icon'] }}" /></span>
                            <h3><a href="{{ isset($transparent[$project['slug']]) ? route('projects.show', $project['slug']) : route('projects') }}" style="color:inherit;text-decoration:none">{{ $project['title'] }}</a></h3>
                            <p>{{ $project['body'] }}</p>
                            <small>{{ $project['sector'] }} · {{ __('directory.ongoing') }}</small>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    <x-cta-band tone="ink" heading="Interested in collaborating on a project?" text="We welcome conversations with institutions working on shared challenges in these areas." primary-label="Write to Our Projects Team" primary-href="mailto:projects@fecapme.example" />
</x-layout>
