@php
    use Infrastructure\Investment\Http\Web\OpportunityForm;
    $r = $round ?? [];
    $t = $r['traction'] ?? [];
@endphp
<div class="co-grid">
    <label class="co-field co-wide">Title<input name="title" required maxlength="160" value="{{ old('title', $r['title'] ?? '') }}"></label>
    <label class="co-field co-wide">Summary<textarea name="summary" rows="3" maxlength="5000">{{ old('summary', $r['summary'] ?? '') }}</textarea></label>
    <label class="co-field">Amount sought (XAF)<input name="amount_sought_minor" type="number" min="1" required value="{{ old('amount_sought_minor', $r['amount_sought_minor'] ?? '') }}"></label>
    <label class="co-field">Minimum ticket (XAF)<input name="min_ticket_minor" type="number" min="0" value="{{ old('min_ticket_minor', $r['min_ticket_minor'] ?? '') }}"></label>
    <label class="co-field">Instrument
        <select name="instrument" required>
            @foreach (\Domain\Investment\ValueObjects\Instrument::cases() as $i)<option value="{{ $i->value }}" @selected(old('instrument', $r['instrument'] ?? '') === $i->value)>{{ $i->label() }}</option>@endforeach
        </select>
    </label>
    <label class="co-field">Stage
        <select name="stage"><option value="">-</option>
            @foreach (\Application\Investment\Support\OpportunityInput::STAGES as $k => $v)<option value="{{ $k }}" @selected(old('stage', $r['stage'] ?? '') === $k)>{{ $v }}</option>@endforeach
        </select>
    </label>
    <label class="co-field">Deadline<input name="deadline" type="date" value="{{ old('deadline', $r['deadline'] ?? '') }}"></label>
    <label class="co-field">Revenue band
        <select name="revenue_band"><option value="">-</option>
            @foreach (\Application\Investment\Support\OpportunityInput::REVENUE_BANDS as $k => $v)<option value="{{ $k }}" @selected(old('revenue_band', $t['revenue_band'] ?? '') === $k)>{{ $v }}</option>@endforeach
        </select>
    </label>
    <label class="co-field">Employees<input name="employees" type="number" min="0" value="{{ old('employees', $t['employees'] ?? '') }}"></label>
    <label class="co-field co-wide">Use of funds <span class="co-muted">one per line: Label | amount</span><textarea name="use_of_funds_text" rows="3">{{ old('use_of_funds_text', OpportunityForm::text($r['use_of_funds'] ?? [], ['label', 'amount_minor'])) }}</textarea></label>
    <label class="co-field co-wide">Milestones achieved <span class="co-muted">Title | YYYY-MM-DD</span><textarea name="milestones_text" rows="3">{{ old('milestones_text', OpportunityForm::text($t['milestones'] ?? [], ['title', 'date'])) }}</textarea></label>
    <label class="co-field co-wide">Key customers<textarea name="customers" rows="2" maxlength="2000">{{ old('customers', $t['customers'] ?? '') }}</textarea></label>
    <label class="co-field">Certifications <span class="co-muted">one per line</span><textarea name="certifications_text" rows="2">{{ old('certifications_text', OpportunityForm::text($t['certifications'] ?? [], [])) }}</textarea></label>
    <label class="co-field">Awards <span class="co-muted">one per line</span><textarea name="awards_text" rows="2">{{ old('awards_text', OpportunityForm::text($t['awards'] ?? [], [])) }}</textarea></label>
    <label class="co-field co-wide">Past funding raised <span class="co-muted">Source | amount | YYYY-MM-DD</span><textarea name="past_funding_text" rows="2">{{ old('past_funding_text', OpportunityForm::text($t['past_funding'] ?? [], ['source', 'amount_minor', 'date'])) }}</textarea></label>
    <label class="co-field co-wide">Assets and resources in place<textarea name="assets" rows="2" maxlength="5000">{{ old('assets', $r['assets'] ?? '') }}</textarea></label>
    <label class="co-field co-wide">Team <span class="co-muted">Name | role</span><textarea name="team_text" rows="2">{{ old('team_text', OpportunityForm::text($r['team'] ?? [], ['name', 'role'])) }}</textarea></label>
    <label class="co-field co-wide"><span><input type="checkbox" name="share_financials" value="1" @checked(old('share_financials', $r['share_financials'] ?? false))> Share our submitted annual figures (revenue, profit, employees) on this profile</span></label>
</div>
@if ($errors->any())<ul class="co-err">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
