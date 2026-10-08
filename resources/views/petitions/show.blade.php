@php($petition = $view->petition)
<x-account.shell :title="$petition->title" active="petitions">
    @vite('resources/css/fx/directory.css')
    <div class="fx-directory-theme">
    <div class="vt">
        <a href="{{ route('petitions.index') }}" class="vt-back"><x-icon name="arrow-left" class="h-4 w-4" />All petitions</a>

        @if (session('status'))
            <div class="vt-alert" role="status"><x-icon name="check-circle" /><span>{{ session('status') }}</span></div>
        @endif
        @if ($errors->any())
            <div class="vt-alert vt-alert-error" role="alert"><x-icon name="triangle-alert" /><span>{{ $errors->first() }}</span></div>
        @endif

        <section class="vt-panel">
            <div class="vt-chips">
                <span class="vt-chip vt-chip-gold">{{ \Domain\Petitions\PetitionStatus::from($petition->status)->label() }}</span>
                @if ($petition->outcome)<span class="vt-chip">{{ ucfirst($petition->outcome) }}</span>@endif
            </div>
            <h1 class="vt-title">{{ $petition->title }}</h1>
            <p class="vt-summary-text">{{ $petition->summary }}</p>
            <div class="vt-prose">{!! nl2br(e($petition->demands)) !!}</div>

            <div class="vt-meter">
                <div class="vt-meter-bar"><div class="vt-meter-fill" style="width: {{ $petition->progressPercent() }}%"></div></div>
                <span class="vt-meter-text">{{ number_format($petition->signatures_count) }} of {{ number_format($petition->signature_goal) }} signatures</span>
            </div>

            <dl class="vt-facts">
                <div><dt>Addressed to</dt><dd>{{ $petition->target_authority }}</dd></div>
                <div><dt>Closes</dt><dd>{{ $petition->closes_at->format('j M Y, H:i') }}</dd></div>
                @if ($petition->delivered_at)<div><dt>Delivered</dt><dd>{{ $petition->delivered_at->format('j M Y') }}</dd></div>@endif
                @if ($petition->status === 'rejected' && $petition->moderation_note)<div><dt>Moderator note</dt><dd>{{ $petition->moderation_note }}</dd></div>@endif
            </dl>
        </section>

        @if ($view->mySignature)
            <section class="vt-panel">
                <p>You signed on {{ $view->mySignature->signed_at->format('j M Y') }}.</p>
                @if ($petition->status === 'open')
                    <form method="POST" action="{{ route('petitions.unsign', $petition->slug) }}">
                        @csrf @method('DELETE')
                        <button type="submit" class="vt-btn vt-btn-danger">Withdraw my signature</button>
                    </form>
                @endif
            </section>
        @elseif ($view->canSign)
            <section class="vt-panel" aria-labelledby="sign-h">
                <h2 id="sign-h">Sign this petition</h2>
                <form method="POST" action="{{ route('petitions.sign', $petition->slug) }}" class="vt-form">
                    @csrf
                    <div class="vt-field">
                        <label class="vt-label" for="signer_role">Your role (optional)</label>
                        <input class="vt-input" id="signer_role" name="signer_role" maxlength="120" value="{{ old('signer_role') }}" placeholder="e.g. Managing director">
                    </div>
                    <div class="vt-field">
                        <label class="vt-label" for="comment">Comment (optional)</label>
                        <textarea class="vt-textarea" id="comment" name="comment" rows="3" maxlength="500">{{ old('comment') }}</textarea>
                    </div>
                    <div class="vt-actions"><button type="submit" class="vt-btn vt-btn-solid">Sign</button></div>
                </form>
            </section>
        @endif

        @if ($view->canDownloadRecord || $view->canDownloadParticipation)
            <section class="vt-panel" aria-labelledby="cert-h">
                <h2 id="cert-h">Certificates</h2>
                <div class="vt-actions">
                    @if ($view->canDownloadRecord)
                        <a class="vt-btn" href="{{ route('petitions.certificate', $petition->slug) }}"><x-icon name="download" />Petition record (PDF)</a>
                    @endif
                    @if ($view->canDownloadParticipation)
                        <form method="post" action="{{ route('petitions.participation.issue', $petition->slug) }}">
                            @csrf
                            <button type="submit" class="vt-btn"><x-icon name="download" />My participation certificate (PDF)</button>
                        </form>
                    @endif
                </div>
                @if ($view->recordCertificate)
                    <p class="vt-hint">Serial {{ $view->recordCertificate->serial }} · SHA-256 <code>{{ $view->recordCertificate->content_hash }}</code></p>
                @endif
            </section>
        @endif
    </div>
    </div>
</x-account.shell>
