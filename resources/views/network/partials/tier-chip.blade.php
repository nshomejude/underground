@if (! empty($tier))
    @php($tierRank = (int) config('network.tier_ranks.'.$tier, 1))
    <span class="nw-tier nw-tier--{{ $tier }} nw-tier--rank-{{ $tierRank }}">
        <x-icon name="{{ $tierRank === 3 ? 'gem' : ($tierRank === 2 ? 'star' : 'building-2') }}" />
        {{ $tierNames[$tier] ?? \Illuminate\Support\Str::headline($tier) }}
    </span>
@endif
