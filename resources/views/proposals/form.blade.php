@php
    $editing = $proposal !== null;
    $attachments = array_pad(array_values((array) old('attachments', $proposal['attachments'] ?? [])), 3, ['name' => '', 'url' => '']);
@endphp

<x-account.shell :title="$editing ? 'Edit proposal' : 'New proposal'" active="proposals">
    <div class="vt">
        <a class="vt-back" href="{{ $editing ? route('proposals.show', $proposal['id']) : route('proposals.index') }}"><x-icon name="arrow-left" />Back</a>
        <header class="vt-head">
            <div>
                <p class="vt-eyebrow">Member proposals</p>
                <h1>{{ $editing ? 'Edit proposal' : 'Suggest a policy change' }}</h1>
                @if ($editing && ($proposal['review']['note'] ?? null))
                    <p class="vt-lead">Secretariat note: {{ $proposal['review']['note'] }}</p>
                @endif
            </div>
        </header>

        @if ($errors->any())
            <div class="vt-alert vt-alert-error" role="alert"><x-icon name="triangle-alert" /><span>{{ $errors->first() }}</span></div>
        @endif

        <form method="POST" action="{{ $editing ? route('proposals.update', $proposal['id']) : route('proposals.store') }}" class="vt-form" novalidate>
            @csrf
            @if ($editing) @method('PUT') @endif

            <fieldset class="vt-panel">
                <legend class="vt-legend">The proposal</legend>
                <div class="vt-field">
                    <label class="vt-label" for="pr-title">Title</label>
                    <input class="vt-input" id="pr-title" name="title" type="text" required minlength="5" maxlength="160" value="{{ old('title', $proposal['title'] ?? '') }}">
                    @error('title')<p class="vt-err">{{ $message }}</p>@enderror
                </div>
                <div class="vt-field">
                    <label class="vt-label" for="pr-category">Category</label>
                    <select class="vt-select" id="pr-category" name="category" required>
                        @foreach ($categories as $c)
                            <option value="{{ $c }}" @selected(old('category', $proposal['category'] ?? 'policy') === $c)>{{ ucfirst($c) }}</option>
                        @endforeach
                    </select>
                    @error('category')<p class="vt-err">{{ $message }}</p>@enderror
                </div>
                <div class="vt-field">
                    <label class="vt-label" for="pr-sector">Sector <span class="vt-hint">(optional)</span></label>
                    <input class="vt-input" id="pr-sector" name="sector" type="text" maxlength="80" value="{{ old('sector', $proposal['sector'] ?? '') }}">
                </div>
                <div class="vt-field">
                    <label class="vt-label" for="pr-problem">The problem</label>
                    <textarea class="vt-textarea" id="pr-problem" name="problem" rows="5" required minlength="20" maxlength="5000">{{ old('problem', $proposal['problem'] ?? '') }}</textarea>
                    @error('problem')<p class="vt-err">{{ $message }}</p>@enderror
                </div>
                <div class="vt-field">
                    <label class="vt-label" for="pr-change">The change you propose</label>
                    <textarea class="vt-textarea" id="pr-change" name="proposed_change" rows="5" required minlength="20" maxlength="5000">{{ old('proposed_change', $proposal['proposed_change'] ?? '') }}</textarea>
                    @error('proposed_change')<p class="vt-err">{{ $message }}</p>@enderror
                </div>
                <div class="vt-field">
                    <label class="vt-label" for="pr-rationale">Rationale <span class="vt-hint">(optional)</span></label>
                    <textarea class="vt-textarea" id="pr-rationale" name="rationale" rows="4" maxlength="5000">{{ old('rationale', $proposal['rationale'] ?? '') }}</textarea>
                </div>
            </fieldset>

            <fieldset class="vt-panel">
                <legend class="vt-legend">Supporting documents <span class="vt-hint">(optional https links)</span></legend>
                @foreach ($attachments as $i => $a)
                    <div class="vt-row">
                        <div class="vt-field">
                            <label class="vt-label" for="pr-att-name-{{ $i }}">Name</label>
                            <input class="vt-input" id="pr-att-name-{{ $i }}" name="attachments[{{ $i }}][name]" type="text" maxlength="120" value="{{ $a['name'] ?? '' }}">
                        </div>
                        <div class="vt-field">
                            <label class="vt-label" for="pr-att-url-{{ $i }}">Link</label>
                            <input class="vt-input" id="pr-att-url-{{ $i }}" name="attachments[{{ $i }}][url]" type="url" maxlength="500" value="{{ $a['url'] ?? '' }}">
                            @error("attachments.$i.url")<p class="vt-err">{{ $message }}</p>@enderror
                        </div>
                    </div>
                @endforeach
            </fieldset>

            <div class="vt-actions">
                <button type="submit" class="vt-btn">Save draft</button>
                <button type="submit" name="submit" value="1" class="vt-btn vt-btn-solid">Submit to the membership</button>
            </div>
        </form>
    </div>
</x-account.shell>
