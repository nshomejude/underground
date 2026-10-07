@php($p = $view->petition)
<x-admin.shell title="Petition" max-width="max-w-5xl">
    <div class="vt">
        <a href="{{ route('admin.petitions.index') }}" class="vt-back"><x-icon name="arrow-left" class="h-4 w-4" />All petitions</a>

        @if (session('status'))
            <div class="vt-alert" role="status"><x-icon name="check-circle" /><span>{{ session('status') }}</span></div>
        @endif
        @if ($errors->any())
            <div class="vt-alert vt-alert-error" role="alert"><x-icon name="triangle-alert" /><span>{{ $errors->first() }}</span></div>
        @endif

        <section class="vt-panel">
            <div class="vt-chips">
                <span class="vt-chip vt-chip-gold">{{ ucfirst($p->status) }}</span>
                @if ($p->outcome)<span class="vt-chip">{{ ucfirst($p->outcome) }}</span>@endif
            </div>
            <h2 class="vt-title">{{ $p->title }}</h2>
            <p class="vt-summary-text">{{ $p->summary }}</p>
            <div class="vt-prose">{!! nl2br(e($p->demands)) !!}</div>
            <dl class="vt-facts">
                <div><dt>Author</dt><dd>{{ $p->author?->name ?? 'Unknown' }}</dd></div>
                <div><dt>Addressed to</dt><dd>{{ $p->target_authority }}</dd></div>
                <div><dt>Signatures</dt><dd>{{ number_format($p->signatures_count) }} / {{ number_format($p->signature_goal) }}</dd></div>
                <div><dt>Closes</dt><dd>{{ $p->closes_at->format('j M Y, H:i') }}</dd></div>
                @if ($p->delivery_note)<div><dt>Delivery</dt><dd>{{ $p->delivery_note }}</dd></div>@endif
            </dl>
        </section>

        @if ($p->status === 'draft')
            <section class="vt-panel">
                <h3>Moderation</h3>
                <form method="POST" action="{{ route('admin.petitions.moderate', $p->id) }}" class="vt-form">
                    @csrf
                    <div class="vt-field">
                        <label class="vt-label" for="note">Note to the author (required to reject)</label>
                        <textarea class="vt-textarea" id="note" name="note" rows="2" maxlength="500"></textarea>
                    </div>
                    <div class="vt-actions">
                        <button type="submit" name="decision" value="approve" class="vt-btn vt-btn-solid">Approve and open</button>
                        <button type="submit" name="decision" value="reject" class="vt-btn vt-btn-danger">Reject</button>
                    </div>
                </form>
            </section>
        @elseif ($p->status === 'open')
            <section class="vt-panel">
                <form method="POST" action="{{ route('admin.petitions.close', $p->id) }}">
                    @csrf
                    <button type="submit" class="vt-btn">Close now</button>
                </form>
            </section>
        @elseif ($p->status === 'closed' && $p->outcome === 'succeeded')
            <section class="vt-panel">
                <h3>Record delivery</h3>
                <form method="POST" action="{{ route('admin.petitions.deliver', $p->id) }}" class="vt-form">
                    @csrf
                    <div class="vt-field">
                        <label class="vt-label" for="dnote">How and to whom was it delivered?</label>
                        <textarea class="vt-textarea" id="dnote" name="note" rows="3" maxlength="2000" required></textarea>
                    </div>
                    <div class="vt-actions"><button type="submit" class="vt-btn vt-btn-solid">Mark delivered</button></div>
                </form>
            </section>
        @endif

        <section class="vt-panel">
            <h3>Certificates</h3>
            @if ($certificates->isEmpty())
                <p class="vt-empty">None issued.</p>
            @else
                @if ($view->recordCertificate)
                    <p><a class="vt-btn" href="{{ route('admin.petitions.certificate', $p->id) }}"><x-icon name="download" />Record PDF</a></p>
                @endif
                <table class="vt-table">
                    <thead><tr><th>Serial</th><th>Kind</th><th>Issued</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($certificates as $c)
                            <tr>
                                <td><code>{{ $c->serial }}</code></td>
                                <td>{{ $c->kind === 'petition_record' ? 'Record' : 'Participation' }}</td>
                                <td>{{ $c->issued_at->format('j M Y') }}</td>
                                <td>{{ $c->revoked_at ? 'Revoked: '.$c->revoked_reason : 'Valid' }}</td>
                                <td>
                                    @unless ($c->revoked_at)
                                        <form method="POST" action="{{ route('admin.petitions.certificates.revoke', $c->id) }}">
                                            @csrf
                                            <input class="vt-input" name="reason" required maxlength="255" placeholder="Reason" aria-label="Revocation reason for {{ $c->serial }}">
                                            <button type="submit" class="vt-btn vt-btn-danger">Revoke</button>
                                        </form>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <section class="vt-panel">
            <h3>History</h3>
            <ul>
                @foreach ($history as $h)
                    <li>{{ \Illuminate\Support\Carbon::parse($h->created_at)->format('j M Y H:i') }} · {{ $h->action }}@if ($h->note) · {{ $h->note }}@endif</li>
                @endforeach
            </ul>
        </section>
    </div>
</x-admin.shell>
