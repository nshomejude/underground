@if ($stats !== [])
    <section class="fx-home-stats" aria-label="{{ __('home.stats.label') }}">
        <dl class="fx-home-container fx-home-stats__grid">
            @foreach ($stats as $stat)
                <div class="fx-home-stat">
                    <x-home.icon :name="$stat['icon']" class="fx-home-stat__icon" />
                    <div class="fx-home-stat__text">
                        <dt class="fx-home-stat__label">{{ __('home.stats.'.$stat['key']) }}</dt>
                        <dd class="fx-home-stat__value">{{ $stat['value'] }}</dd>
                    </div>
                </div>
            @endforeach
        </dl>
    </section>
@endif
