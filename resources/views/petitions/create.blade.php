<x-account.shell title="Start a petition" active="petitions">
    <div class="vt">
        <a href="{{ route('petitions.index') }}" class="vt-back"><x-icon name="arrow-left" class="h-4 w-4" />All petitions</a>
        <header class="vt-head">
            <div>
                <p class="vt-eyebrow">New petition</p>
                <h1>Start a petition</h1>
                <p class="vt-lead">A moderator reviews every petition before it opens for signatures.</p>
            </div>
        </header>

        @if ($errors->any())
            <div class="vt-alert vt-alert-error" role="alert"><x-icon name="triangle-alert" /><span>{{ $errors->first() }}</span></div>
        @endif

        <form method="POST" action="{{ route('petitions.store') }}" class="vt-form vt-panel">
            @csrf
            <div class="vt-field">
                <label class="vt-label" for="title">Title</label>
                <input class="vt-input" id="title" name="title" value="{{ old('title') }}" required minlength="10" maxlength="160">
                @error('title')<p class="vt-err">{{ $message }}</p>@enderror
            </div>
            <div class="vt-field">
                <label class="vt-label" for="summary">Summary</label>
                <textarea class="vt-textarea" id="summary" name="summary" rows="3" required minlength="20" maxlength="500">{{ old('summary') }}</textarea>
                @error('summary')<p class="vt-err">{{ $message }}</p>@enderror
            </div>
            <div class="vt-field">
                <label class="vt-label" for="demands">Demands</label>
                <textarea class="vt-textarea" id="demands" name="demands" rows="8" required minlength="20" maxlength="10000">{{ old('demands') }}</textarea>
                @error('demands')<p class="vt-err">{{ $message }}</p>@enderror
            </div>
            <div class="vt-row">
                <div class="vt-field">
                    <label class="vt-label" for="target_authority">Addressed to</label>
                    <input class="vt-input" id="target_authority" name="target_authority" value="{{ old('target_authority') }}" required maxlength="160" placeholder="e.g. Ministry of Trade">
                    @error('target_authority')<p class="vt-err">{{ $message }}</p>@enderror
                </div>
                <div class="vt-field">
                    <label class="vt-label" for="category">Sector</label>
                    <select class="vt-select" id="category" name="category">
                        <option value="">Cross-sector</option>
                        @foreach ($categories as $slug => $name)
                            <option value="{{ $slug }}" @selected(old('category') === $slug)>{{ $name }}</option>
                        @endforeach
                    </select>
                    @error('category')<p class="vt-err">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="vt-row">
                <div class="vt-field">
                    <label class="vt-label" for="signature_goal">Signature goal</label>
                    <input class="vt-input" id="signature_goal" name="signature_goal" type="number" min="1" max="1000000" value="{{ old('signature_goal', 100) }}" required>
                    @error('signature_goal')<p class="vt-err">{{ $message }}</p>@enderror
                </div>
                <div class="vt-field">
                    <label class="vt-label" for="closes_at">Deadline</label>
                    <input class="vt-input" id="closes_at" name="closes_at" type="datetime-local" value="{{ old('closes_at') }}" required>
                    @error('closes_at')<p class="vt-err">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="vt-actions"><button type="submit" class="vt-btn vt-btn-solid">Submit for moderation</button></div>
        </form>
    </div>
</x-account.shell>
