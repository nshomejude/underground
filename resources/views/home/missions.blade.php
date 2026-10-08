@php
    $missionIcons = [['users', 'green'], ['bar-chart', 'gold'], ['file-text', 'green'], ['handshake', 'gold'], ['graduation-cap', 'green'], ['laptop', 'gold']];
@endphp

<section class="fx-home-section fx-home-missions" aria-labelledby="fx-home-missions-title">
    <div class="fx-home-container">
        @include('home._heading', [
            'id' => 'fx-home-missions-title',
            'eyebrow' => __('home.missions.eyebrow'),
            'title' => __('home.missions.title'),
            'intro' => __('home.missions.intro'),
            'cta' => __('home.missions.more'),
            'href' => $links['about'],
        ])

        <ul class="fx-home-missions__grid" role="list">
            @foreach (__('home.missions.items') as $i => $mission)
                <li class="fx-home-mission">
                    <span class="fx-home-medallion fx-home-medallion--{{ $missionIcons[$i][1] }}">
                        <x-home.icon :name="$missionIcons[$i][0]" />
                    </span>
                    <h3>{{ $mission['title'] }}</h3>
                    <p>{{ $mission['body'] }}</p>
                </li>
            @endforeach
        </ul>
    </div>
</section>
