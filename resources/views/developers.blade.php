<x-layout title="Developers" description="Connect your own systems to the FECAPME member API: authentication, scopes, endpoints, limits and webhooks.">
    @vite('resources/css/fx/directory.css')
    <div class="fx-directory-theme">
    <section class="mx-auto flex max-w-4xl flex-col gap-12 px-4 py-16 sm:px-6 lg:px-8 lg:py-24">
        <div class="flex flex-col gap-3">
            <x-section-heading tag="h1" eyebrow="Developers">
                Member API
            </x-section-heading>
            <p class="text-base leading-relaxed text-body">
                The FECAPME API lets approved members integrate their own systems. It is versioned in the URL
                (<span class="text-cream">/api/v1</span>), returns JSON, and reports errors as <span class="text-cream">application/problem+json</span>.
                The machine-readable <a class="text-gold hover:text-gold-bright" href="{{ url('/api/v1/openapi.json') }}">OpenAPI 3.1 spec</a> is the source of this page.
            </p>
        </div>

        <div class="flex flex-col gap-4" id="authentication">
            <x-section-heading>Authentication</x-section-heading>
            <p class="text-sm leading-relaxed text-body">
                Create a key in your member area under
                @auth
                    <a class="text-gold hover:text-gold-bright" href="{{ \Illuminate\Support\Facades\Route::has('account.api') ? route('account.api') : route('account.show') }}">API &amp; Webhooks</a>.
                @else
                    <a class="text-gold hover:text-gold-bright" href="{{ route('login') }}">API &amp; Webhooks</a> (sign in first).
                @endauth
                Send it as a bearer token. A key is shown once when created; we store only a hash. Each key carries scopes, and your tier caps which scopes you may grant.
            </p>
            <pre class="dv-pre">curl {{ $docs['server'] }}/verification/status \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -H "Accept: application/json"</pre>
        </div>

        <div class="flex flex-col gap-4" id="limits">
            <x-section-heading>Limits and quotas</x-section-heading>
            <p class="text-sm leading-relaxed text-body">
                Every tier has a per-minute rate limit and a monthly request quota. Responses carry
                <span class="text-cream">X-Quota-Limit</span> and <span class="text-cream">X-Quota-Remaining</span>. When a limit is hit you receive
                <span class="text-cream">429</span> with a <span class="text-cream">Retry-After</span> header (seconds). The quota resets on the first day of each month.
            </p>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-cream">
                    <thead><tr class="text-body"><th class="py-2 pr-4">Tier</th><th class="py-2 pr-4">Requests per minute</th><th class="py-2">Requests per month</th></tr></thead>
                    <tbody>
                        @foreach (config('network.tier_ranks') as $slug => $rank)
                            <tr class="border-t border-hairline">
                                <td class="py-2 pr-4">{{ ucwords(str_replace('-', ' ', $slug)) }}</td>
                                <td class="py-2 pr-4">{{ number_format((int) config('api.rate_limits.'.$rank, 0)) }}</td>
                                <td class="py-2">{{ number_format((int) config('api.monthly_quota.'.$rank, 0)) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex flex-col gap-6" id="endpoints">
            <x-section-heading>Endpoints</x-section-heading>
            @forelse ($docs['groups'] as $tag => $operations)
                <div class="flex flex-col gap-4">
                    <h3 class="text-lg font-semibold text-cream">{{ $tag }}</h3>
                    @foreach ($operations as $op)
                        <article class="dv-op flex flex-col gap-3" id="{{ $op['operationId'] ?: \Illuminate\Support\Str::slug($op['method'].' '.$op['path']) }}">
                            <p><span class="dv-method">{{ $op['method'] }}</span><span class="dv-path">/api/v1{{ $op['path'] }}</span></p>
                            @if ($op['summary'])<p class="text-cream">{{ $op['summary'] }}</p>@endif
                            @if ($op['description'])<p class="text-sm leading-relaxed text-body">{{ $op['description'] }}</p>@endif
                            @if ($op['scope'])<p class="text-sm text-body">Required scope: <span class="text-cream">{{ $op['scope'] }}</span></p>@endif
                            @if ($op['responses'])
                                <ul class="text-sm text-body">
                                    @foreach ($op['responses'] as $code => $meaning)
                                        <li><span class="text-cream">{{ $code }}</span> {{ $meaning }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        </article>
                    @endforeach
                </div>
            @empty
                <p class="text-sm text-body">The endpoint catalogue is being published. Check the OpenAPI spec above.</p>
            @endforelse
        </div>

        <div class="flex flex-col gap-4" id="scopes">
            <x-section-heading>Scopes</x-section-heading>
            <ul class="flex flex-col gap-2 text-sm text-body">
                @foreach ($docs['scopes'] as $scope => $description)
                    <li><span class="text-cream">{{ $scope }}</span> &mdash; {{ $description }}</li>
                @endforeach
            </ul>
        </div>

        <div class="flex flex-col gap-4" id="webhooks">
            <x-section-heading>Webhooks</x-section-heading>
            <p class="text-sm leading-relaxed text-body">
                Register an HTTPS endpoint in your member area and subscribe to events. Only events about your own account are delivered.
                Deliveries are POSTed as JSON and signed with HMAC-SHA256. Failed deliveries are retried with exponential backoff
                (1 minute, 5 minutes, 30 minutes, 2 hours, 6 hours), every attempt is logged, and you can replay any delivery manually.
                Delivery is at least once, so deduplicate on the event id.
            </p>
            <ul class="flex flex-col gap-2 text-sm text-body">
                @foreach ($docs['events'] as $event => $scope)
                    <li><span class="text-cream">{{ $event }}</span> &mdash; needs scope <span class="text-cream">{{ $scope }}</span></li>
                @endforeach
            </ul>
            <p class="text-sm leading-relaxed text-body">Headers sent with every delivery:</p>
            <pre class="dv-pre">X-FECAPME-Event: verification.identity.verified.v1
X-FECAPME-Event-Id: 6f1c2f0e-...            # deduplicate on this
X-FECAPME-Delivery: 1042
X-FECAPME-Signature: t=1760000000,v1=9f2b...  # HMAC-SHA256("{t}.{raw body}", secret)</pre>
            <p class="text-sm leading-relaxed text-body">Verify a delivery (PHP):</p>
            <pre class="dv-pre">$expected = hash_hmac('sha256', $t.'.'.$rawBody, $secret);
$valid = hash_equals($expected, $v1) &amp;&amp; abs(time() - $t) &lt;= 300;</pre>
            <p class="text-sm leading-relaxed text-body">Body shape:</p>
            <pre class="dv-pre">{ "id": "uuid", "type": "verification.identity.verified.v1", "created_at": "2026-10-02T12:00:00+00:00", "data": { ... } }</pre>
        </div>
    </section>
    </div>
</x-layout>
