<x-layout :title="__('directory.verify_title')" :description="__('directory.verify_lead')">
    @vite('resources/css/fx/directory.css')
    <section class="fx-directory">
        <div class="fx-directory-verify">
            <div class="fx-directory-title">
                <p class="fx-directory-eyebrow">{{ __('directory.verify_eyebrow') }}</p>
                <h1 class="fx-directory-h1">{{ __('directory.verify_title') }}</h1>
            </div>
            <p class="fx-directory-lead" style="margin-top:12px">{{ __('directory.verify_lead') }}</p>

            <form method="GET" action="{{ route('verify.index') }}">
                <label for="fx-verify-token">{{ __('directory.verify_label') }}</label>
                <input id="fx-verify-token" class="fx-directory-input" name="token" value="{{ old('token', $token) }}" required maxlength="64" pattern="[A-Za-z0-9]+" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="{{ __('directory.verify_placeholder') }}" @error('token') aria-invalid="true" aria-describedby="fx-verify-err" @enderror>
                <button class="fx-directory-btn fx-directory-btn--primary" type="submit"><x-icon name="shield-check" />{{ __('directory.verify_submit') }}</button>
            </form>
            @error('token')<p id="fx-verify-err" class="fx-directory-error" style="margin-top:8px">{{ $message }}</p>@enderror
            <p class="fx-directory-hint"><x-icon name="scan-line" style="width:14px;height:14px;vertical-align:-2px" /> {{ __('directory.verify_hint') }}</p>

            <p class="fx-directory-eyebrow" style="margin-top:22px">{{ __('directory.verify_states') }}</p>
            <ul class="fx-directory-states">
                @foreach (['valid', 'expired', 'revoked', 'not_found'] as $st)
                    <li class="fx-directory-state fx-directory-state--{{ $st }}">{{ __('directory.state_'.$st) }}</li>
                @endforeach
            </ul>
        </div>
    </section>
</x-layout>
