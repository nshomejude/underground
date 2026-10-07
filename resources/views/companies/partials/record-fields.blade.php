@php
    /** $kind: offering|person|branch; $r: existing record or null */
    $r = $r ?? null;
@endphp
<div class="co-grid">
    @if ($kind === 'offering')
        <label class="co-field"><span>Type *</span>
            <select name="kind" required>
                @foreach (['product' => 'Product', 'service' => 'Service'] as $v => $t)
                    <option value="{{ $v }}" @selected(($r?->kind ?? 'product') === $v)>{{ $t }}</option>
                @endforeach
            </select>
        </label>
        <label class="co-field"><span>Name *</span><input name="name" value="{{ $r?->name }}" required maxlength="200"></label>
        <label class="co-field"><span>Category</span><input name="category" value="{{ $r?->category }}" maxlength="120"></label>
        <label class="co-field"><span>HS code</span><input name="hs_code" value="{{ $r?->hs_code }}" pattern="\d{4,10}"></label>
        <label class="co-field"><span>Unit</span><input name="unit" value="{{ $r?->unit }}" maxlength="32"></label>
        <label class="co-field"><span>Price from (XAF)</span><input type="number" min="0" name="price_from_minor" value="{{ $r?->price_from_minor }}"></label>
        <input type="hidden" name="currency" value="{{ $r?->currency ?? 'XAF' }}">
        <label class="co-field co-wide"><span>Description</span><textarea name="description" rows="2" maxlength="2000">{{ $r?->description }}</textarea></label>
        <label><input type="checkbox" name="is_export" value="1" @checked($r?->is_export)> Exported</label>
        <label><input type="checkbox" name="is_published" value="1" @checked($r?->is_published ?? true)> Published</label>
    @elseif ($kind === 'person')
        <label class="co-field"><span>Full name *</span><input name="full_name" value="{{ $r?->full_name }}" required maxlength="160"></label>
        <label class="co-field"><span>Role *</span>
            <select name="role" required>
                @foreach (\Domain\Companies\ValueObjects\PersonRole::values() as $v)
                    <option value="{{ $v }}" @selected($r?->role === $v)>{{ ucfirst($v) }}</option>
                @endforeach
            </select>
        </label>
        <label class="co-field"><span>Title</span><input name="title" value="{{ $r?->title }}" maxlength="160"></label>
        <label class="co-field"><span>Email (private)</span><input type="email" name="email" value="{{ $r?->email }}"></label>
        <label class="co-field"><span>Phone (private)</span><input name="phone" value="{{ $r?->phone }}" maxlength="40"></label>
        <label><input type="checkbox" name="is_public" value="1" @checked($r?->is_public)> Show name and role to other members</label>
    @else
        <label class="co-field"><span>Name *</span><input name="name" value="{{ $r?->name }}" required maxlength="160"></label>
        <label class="co-field"><span>Region</span>
            <select name="region">
                <option value="">—</option>
                @foreach ((array) config('companies.regions') as $v => $t)
                    <option value="{{ $v }}" @selected($r?->region === $v)>{{ $t }}</option>
                @endforeach
            </select>
        </label>
        <label class="co-field"><span>City</span><input name="city" value="{{ $r?->city }}" maxlength="120"></label>
        <label class="co-field"><span>Phone</span><input name="phone" value="{{ $r?->phone }}" maxlength="40"></label>
        <label class="co-field co-wide"><span>Address</span><textarea name="address" rows="2" maxlength="500">{{ $r?->address }}</textarea></label>
        <label><input type="checkbox" name="is_headquarters" value="1" @checked($r?->is_headquarters)> Headquarters</label>
    @endif
</div>
