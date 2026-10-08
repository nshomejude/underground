{{-- Action dialogs of the member page (native <dialog>; each form posts to an audited bus command). --}}
<dialog id="fx-am-dlg-category" class="fx-am-dialog" aria-labelledby="fx-am-dlg-category-t">
    <form method="POST" action="{{ route('admin.members.category', $ref) }}" class="fx-am-dialog__form">
        @csrf
        <input type="hidden" name="_dialog" value="fx-am-dlg-category">
        <h2 id="fx-am-dlg-category-t" class="fx-am-dialog__title">{{ __('admin_member.actions.change_category') }}</h2>
        <label class="fx-am-field"><span>{{ __('admin_member.forms.category') }}</span>
            <select name="tier" required>
                @foreach ($tiers as $tier)
                    <option value="{{ $tier->slug->value }}" @selected($tier->slug->value === $member->tierSlug())>{{ $tier->name }}</option>
                @endforeach
            </select>
        </label>
        <div class="fx-am-dialog__foot">
            <button type="button" class="fx-am-btn" data-fx-am-close>{{ __('admin_member.cancel') }}</button>
            <button type="submit" class="fx-am-btn fx-am-btn--primary">{{ __('admin_member.save') }}</button>
        </div>
    </form>
</dialog>

<dialog id="fx-am-dlg-notice" class="fx-am-dialog" aria-labelledby="fx-am-dlg-notice-t">
    <form method="POST" action="{{ route('admin.members.notice', $ref) }}" class="fx-am-dialog__form">
        @csrf
        <input type="hidden" name="_dialog" value="fx-am-dlg-notice">
        <h2 id="fx-am-dlg-notice-t" class="fx-am-dialog__title">{{ __('admin_member.actions.send_notice') }}</h2>
        <p class="fx-am-dialog__lead">{{ $member->application->email }}</p>
        <label class="fx-am-field"><span>{{ __('admin_member.forms.subject') }}</span>
            <input type="text" name="subject" maxlength="150" required value="{{ old('subject') }}"></label>
        <label class="fx-am-field"><span>{{ __('admin_member.forms.message') }}</span>
            <textarea name="body" rows="6" maxlength="5000" required>{{ old('body') }}</textarea></label>
        <div class="fx-am-dialog__foot">
            <button type="button" class="fx-am-btn" data-fx-am-close>{{ __('admin_member.cancel') }}</button>
            <button type="submit" class="fx-am-btn fx-am-btn--primary">{{ __('admin_member.send') }}</button>
        </div>
    </form>
</dialog>

<dialog id="fx-am-dlg-note" class="fx-am-dialog" aria-labelledby="fx-am-dlg-note-t">
    <form method="POST" action="{{ route('admin.members.note', $ref) }}" class="fx-am-dialog__form">
        @csrf
        <input type="hidden" name="_dialog" value="fx-am-dlg-note">
        <h2 id="fx-am-dlg-note-t" class="fx-am-dialog__title">{{ __('admin_member.actions.add_note') }}</h2>
        <label class="fx-am-field"><span>{{ __('admin_member.forms.note') }}</span>
            <textarea name="body" rows="5" maxlength="5000" required></textarea></label>
        <div class="fx-am-dialog__foot">
            <button type="button" class="fx-am-btn" data-fx-am-close>{{ __('admin_member.cancel') }}</button>
            <button type="submit" class="fx-am-btn fx-am-btn--primary">{{ __('admin_member.save') }}</button>
        </div>
    </form>
</dialog>

<dialog id="fx-am-dlg-manager" class="fx-am-dialog" aria-labelledby="fx-am-dlg-manager-t">
    <form method="POST" action="{{ route('admin.members.manager', $ref) }}" class="fx-am-dialog__form">
        @csrf
        <input type="hidden" name="_dialog" value="fx-am-dlg-manager">
        <h2 id="fx-am-dlg-manager-t" class="fx-am-dialog__title">{{ __('admin_member.actions.assign_manager') }}</h2>
        <label class="fx-am-field"><span>{{ __('admin_member.forms.manager') }}</span>
            <select name="manager_id">
                <option value="">{{ __('admin_member.forms.none') }}</option>
                @foreach ($staff as $person)
                    <option value="{{ $person->id }}" @selected((int) $member->application->account_manager_id === $person->id)>{{ $person->name }} ({{ $person->email }})</option>
                @endforeach
            </select>
        </label>
        <div class="fx-am-dialog__foot">
            <button type="button" class="fx-am-btn" data-fx-am-close>{{ __('admin_member.cancel') }}</button>
            <button type="submit" class="fx-am-btn fx-am-btn--primary">{{ __('admin_member.save') }}</button>
        </div>
    </form>
</dialog>

{{-- Standing changes: reason always; typed reference for suspend / revoke / archive. --}}
@foreach (['active' => 'actions.reinstate', 'suspended' => 'danger.suspend', 'revoked' => 'danger.revoke', 'archived' => 'danger.archive'] as $target => $label)
    @php($allowed = \Domain\Membership\ValueObjects\MemberStanding::from($standing)->canTransitionTo(\Domain\Membership\ValueObjects\MemberStanding::from($target)))
    @if ($allowed)
        <dialog id="fx-am-dlg-{{ $target }}" class="fx-am-dialog {{ $target !== 'active' ? 'fx-am-dialog--danger' : '' }}" aria-labelledby="fx-am-dlg-{{ $target }}-t">
            <form method="POST" action="{{ route('admin.members.standing', $ref) }}" class="fx-am-dialog__form">
                @csrf
                <input type="hidden" name="_dialog" value="fx-am-dlg-{{ $target }}">
                <input type="hidden" name="standing" value="{{ $target }}">
                <h2 id="fx-am-dlg-{{ $target }}-t" class="fx-am-dialog__title">{{ __('admin_member.'.$label) }}</h2>
                <p class="fx-am-dialog__lead">{{ __('admin_member.danger.warning_'.$target) }}</p>
                <label class="fx-am-field"><span>{{ __('admin_member.danger.reason') }}</span>
                    <textarea name="reason" rows="3" minlength="5" maxlength="2000" required>{{ old('_dialog') === 'fx-am-dlg-'.$target ? old('reason') : '' }}</textarea></label>
                @if ($target !== 'active')
                    <label class="fx-am-field"><span>{{ __('admin_member.danger.confirm_label', ['reference' => $ref]) }}</span>
                        <input type="text" name="confirm" autocomplete="off" required data-fx-am-confirm="{{ $ref }}"></label>
                @endif
                <div class="fx-am-dialog__foot">
                    <button type="button" class="fx-am-btn" data-fx-am-close>{{ __('admin_member.cancel') }}</button>
                    <button type="submit" class="fx-am-btn {{ $target !== 'active' ? 'fx-am-btn--danger' : 'fx-am-btn--primary' }}">{{ __('admin_member.danger.submit') }}</button>
                </div>
            </form>
        </dialog>
    @endif
@endforeach
