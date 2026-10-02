<x-account.shell title="API keys" active="api">
    <div class="ap-wrap">
        @include('account.api.partials.header', ['active' => 'keys', 'issued' => $issued])

        <section class="ac-panel ac-stack" aria-labelledby="ap-new">
            <div class="ac-ph"><x-icon name="key-round" class="ac-pi" /><h2 id="ap-new" class="ac-h3">Create a key</h2></div>

            <form method="POST" action="{{ route('account.api.keys.store') }}" class="ac-stack" novalidate>
                @csrf
                <div class="ac-field">
                    <label for="key-name" class="ac-label">Name</label>
                    <input id="key-name" name="name" class="ac-input" maxlength="60" required value="{{ old('name') }}" placeholder="e.g. ERP integration">
                    @error('name')<p class="ac-err">{{ $message }}</p>@enderror
                </div>

                <fieldset class="ac-field">
                    <legend class="ac-label">Scopes</legend>
                    <div class="ap-checks">
                        @foreach ($scopes as $scope => $description)
                            <label class="ap-check">
                                <input type="checkbox" name="scopes[]" value="{{ $scope }}" @checked(in_array($scope, (array) old('scopes', [])))>
                                <span>{{ $scope }}<small>{{ $description }}</small></span>
                            </label>
                        @endforeach
                    </div>
                    @error('scopes')<p class="ac-err">{{ $message }}</p>@enderror
                </fieldset>

                <div class="ac-field">
                    <label for="key-expiry" class="ac-label">Expires</label>
                    <select id="key-expiry" name="expires_in_days" class="ac-input">
                        <option value="">Never</option>
                        @foreach ([30 => 'In 30 days', 90 => 'In 90 days', 180 => 'In 180 days', 365 => 'In 1 year'] as $days => $label)
                            <option value="{{ $days }}" @selected((string) old('expires_in_days') === (string) $days)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div><button type="submit" class="ac-btn ac-btn-solid">Create key <x-icon name="plus" class="h-4 w-4" /></button></div>
            </form>
        </section>

        <section class="ac-panel ac-stack" aria-labelledby="ap-keys">
            <div class="ac-ph"><x-icon name="shield-check" class="ac-pi" /><h2 id="ap-keys" class="ac-h3">Your keys <span class="ap-meta">({{ count($keys) }} of {{ $limit }})</span></h2></div>

            @forelse ($keys as $key)
                <div class="ap-item">
                    <div class="ap-item-head">
                        <b>{{ $key['name'] }}</b>
                        <div class="ap-actions">
                            <form method="POST" action="{{ route('account.api.keys.rotate', $key['id']) }}" onsubmit="return confirm('Rotate this key? The current secret stops working immediately.');">
                                @csrf
                                <button type="submit" class="ac-btn"><x-icon name="rotate-cw" class="h-4 w-4" /> Rotate</button>
                            </form>
                            <form method="POST" action="{{ route('account.api.keys.revoke', $key['id']) }}" onsubmit="return confirm('Revoke this key? Integrations using it will stop working.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="ac-btn ac-btn-danger"><x-icon name="trash-2" class="h-4 w-4" /> Revoke</button>
                            </form>
                        </div>
                    </div>
                    <div class="ap-chips">
                        @foreach ($key['abilities'] as $ability)<span class="ap-chip">{{ $ability }}</span>@endforeach
                    </div>
                    <p class="ap-meta">
                        Created {{ $key['created_at']?->format('j M Y') }}
                        &middot; {{ $key['last_used_at'] ? 'Last used '.$key['last_used_at']->diffForHumans() : 'Never used' }}
                        &middot; {{ $key['expires_at'] ? 'Expires '.$key['expires_at']->format('j M Y') : 'No expiry' }}
                    </p>
                </div>
            @empty
                <p class="ac-lead">You have no API keys yet. Create one above to start calling the API.</p>
            @endforelse
        </section>
    </div>
</x-account.shell>
