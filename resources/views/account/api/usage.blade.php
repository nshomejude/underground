<x-account.shell title="API usage" active="api">
    @php($max = max(1, collect($usage['series'])->max('requests')))
    <div class="ap-wrap">
        @include('account.api.partials.header', ['active' => 'usage'])

        <section class="ac-panel ac-stack" aria-labelledby="ap-quota">
            <div class="ac-ph"><x-icon name="sliders-horizontal" class="ac-pi" /><h2 id="ap-quota" class="ac-h3">{{ $usage['month'] }} quota</h2></div>
            <p class="ac-lead">
                <b>{{ number_format($usage['used']) }}</b> of {{ number_format($usage['quota']) }} requests used
                ({{ $usage['percent'] }}%). Resets on {{ $usage['resets_on'] }}. Your plan allows {{ $usage['rate_per_minute'] }} requests per minute.
            </p>
            <div class="ap-meter" role="progressbar" aria-valuenow="{{ $usage['percent'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Monthly quota used"><span style="width: {{ $usage['percent'] }}%"></span></div>
        </section>

        <section class="ac-panel ac-stack" aria-labelledby="ap-daily">
            <h2 id="ap-daily" class="ac-h3">Requests per day (last 30 days)</h2>
            <div class="ap-bars" role="img" aria-label="Daily request counts">
                @foreach ($usage['series'] as $day)
                    <span style="height: {{ max(2, (int) round($day['requests'] / $max * 100)) }}%" title="{{ $day['date'] }}: {{ $day['requests'] }} requests, {{ $day['errors'] }} errors"></span>
                @endforeach
            </div>
        </section>

        <section class="ac-panel ac-stack" aria-labelledby="ap-ep">
            <h2 id="ap-ep" class="ac-h3">Endpoints this month</h2>
            @if ($usage['by_endpoint'] === [])
                <p class="ac-lead">No requests yet this month.</p>
            @else
                <div class="ap-scroll">
                    <table class="ap-table">
                        <thead><tr><th>Endpoint</th><th>Requests</th><th>Errors</th><th>Avg latency</th></tr></thead>
                        <tbody>
                            @foreach ($usage['by_endpoint'] as $row)
                                <tr><td>{{ $row['method'] }} /{{ $row['endpoint'] }}</td><td>{{ number_format($row['requests']) }}</td><td>{{ number_format($row['errors']) }}</td><td>{{ $row['avg_latency_ms'] }} ms</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="ac-panel ac-stack" aria-labelledby="ap-bykey">
            <h2 id="ap-bykey" class="ac-h3">By key this month</h2>
            @forelse ($usage['by_key'] as $row)
                <p class="ac-row"><span>{{ $row['name'] }}</span><b>{{ number_format($row['requests']) }}</b></p>
            @empty
                <p class="ac-lead">No requests yet this month.</p>
            @endforelse
        </section>
    </div>
</x-account.shell>
