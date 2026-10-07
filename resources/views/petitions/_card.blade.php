<article class="vt-card">
    <div class="vt-chips">
        <span class="vt-chip vt-chip-gold">{{ \Domain\Petitions\PetitionStatus::from($petition->status)->label() }}</span>
        @if ($petition->outcome)<span class="vt-chip">{{ ucfirst($petition->outcome) }}</span>@endif
    </div>
    <h3><a href="{{ route('petitions.show', $petition->slug) }}">{{ $petition->title }}</a></h3>
    <p>{{ \Illuminate\Support\Str::limit($petition->summary, 160) }}</p>
    <div class="vt-meter">
        <div class="vt-meter-bar"><div class="vt-meter-fill" style="width: {{ $petition->progressPercent() }}%"></div></div>
        <span class="vt-meter-text">{{ number_format($petition->signatures_count) }} / {{ number_format($petition->signature_goal) }} signatures</span>
    </div>
    <p class="vt-time">To {{ $petition->target_authority }} · closes {{ $petition->closes_at->format('j M Y') }}</p>
</article>
