@php
    /** @var \Infrastructure\Companies\Models\Company|null $company */
    $c = $company ?? null;
    $opt = fn (string $key) => (array) config('companies.'.$key);
@endphp
<div class="co-grid">
    @foreach ([
        ['legal_name', 'Legal name', 'text', true],
        ['trade_name', 'Trade name', 'text', false],
        ['registration_number', 'RCCM number', 'text', false],
        ['city', 'City', 'text', false],
        ['website', 'Website', 'url', false],
        ['phone', 'Phone', 'text', false],
        ['email', 'Company email', 'email', false],
        ['employees_count', 'Employees', 'number', false],
        ['founded_year', 'Founded (year)', 'number', false],
    ] as [$name, $label, $type, $required])
        <label class="co-field">
            <span>{{ $label }}@if ($required) *@endif</span>
            <input type="{{ $type }}" name="{{ $name }}" value="{{ old($name, $c?->{$name}) }}" @required($required)>
            @error($name)<small class="co-err">{{ $message }}</small>@enderror
        </label>
    @endforeach

    <label class="co-field">
        <span>NIU (tax id)</span>
        <input type="text" name="tax_id" value="" autocomplete="off" placeholder="{{ $c?->tax_id_last4 ? 'Stored: ••••'.$c->tax_id_last4.' (leave blank to keep)' : 'e.g. M041200012345A' }}">
        @error('tax_id')<small class="co-err">{{ $message }}</small>@enderror
    </label>

    @foreach ([['region', 'Region', 'regions'], ['legal_form', 'Legal form', 'legal_forms'], ['size_band', 'Size', 'size_bands']] as [$name, $label, $key])
        <label class="co-field">
            <span>{{ $label }}</span>
            <select name="{{ $name }}">
                <option value="">—</option>
                @foreach ($opt($key) as $value => $text)
                    <option value="{{ $value }}" @selected(old($name, $c?->{$name}) === $value)>{{ $text }}</option>
                @endforeach
            </select>
            @error($name)<small class="co-err">{{ $message }}</small>@enderror
        </label>
    @endforeach

    <label class="co-field co-wide">
        <span>Address</span>
        <textarea name="address" rows="2">{{ old('address', $c?->address) }}</textarea>
        @error('address')<small class="co-err">{{ $message }}</small>@enderror
    </label>
    <label class="co-field co-wide">
        <span>Description</span>
        <textarea name="description" rows="4">{{ old('description', $c?->description) }}</textarea>
        @error('description')<small class="co-err">{{ $message }}</small>@enderror
    </label>

    <fieldset class="co-field co-wide">
        <legend>Sectors (the first ticked is primary)</legend>
        <div class="co-checks">
            @foreach ($sectorOptions as $slug => $name)
                <label><input type="checkbox" name="sectors[]" value="{{ $slug }}" @checked(in_array($slug, old('sectors', $selectedSectors ?? []), true))> {{ $name }}</label>
            @endforeach
        </div>
        @error('sectors')<small class="co-err">{{ $message }}</small>@enderror
    </fieldset>
    <div class="co-field co-wide">
        <input type="hidden" name="public_listing" value="0">
        <label><input type="checkbox" name="public_listing" value="1" @checked(old('public_listing', $c?->public_listing ?? false))> {{ __('directory.public_listing_label') }}</label>
        <small class="co-muted">{{ __('directory.public_listing_help') }}</small>
    </div>
</div>
