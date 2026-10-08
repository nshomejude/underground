{{-- The branded error panel. Needs: $code, $headline, $message. Optional: $actions
     (list of [label, url, solid?]), $hint, $reference, $standalone. --}}
@php
    $standalone = $standalone ?? false;
    $actions = $actions ?? [];
@endphp
<section class="er" aria-labelledby="er-title">
    <p class="er-code" aria-hidden="true">{{ $code }}</p>

    <div class="er-panel">
        @if ($standalone)
            <img class="er-seal" src="/images/brand/seal-variants/fecapme-seal-official-128.png" srcset="/images/brand/seal-variants/fecapme-seal-official-128.png 1x, /images/brand/seal-variants/fecapme-seal-official-256.png 2x" width="96" height="96" alt="{{ __('documents.seal_alt') }}">
        @else
            <x-seal :size="96" class="er-seal" :alt="__('documents.seal_alt')" />
        @endif

        <p class="er-eyebrow">{{ __('documents.errors.eyebrow', ['code' => $code]) }}</p>
        <h1 id="er-title" class="er-title">{{ $headline }}</h1>
        <hr class="er-rule">
        <p class="er-text">{{ $message }}</p>

        @if (! empty($hint))
            <p class="er-hint">{{ $hint }}</p>
        @endif

        @if (count($actions) > 0)
            <div class="er-actions">
                @foreach ($actions as $action)
                    <a class="er-btn {{ ($action[2] ?? false) ? 'er-btn-solid' : '' }}" href="{{ $action[1] }}">{{ $action[0] }}</a>
                @endforeach
            </div>
        @endif

        @if (! empty($reference))
            <p class="er-ref">{{ __('documents.errors.reference') }} <code>{{ $reference }}</code></p>
        @endif

        <p class="er-org">{{ __('documents.motto') }}</p>
    </div>
</section>
