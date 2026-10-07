FECAPME — {{ __('documents.motto') }}

{{ strtoupper($heading.(! empty($headingEm) ? ' '.$headingEm : '')) }}

@foreach ($intro as $line)
{{ $line }}

@endforeach
@foreach ($summary as $row)
{{ $row[0] }}: {{ $row[1] }}
@endforeach
@if (! empty($summary))

@endif
@if (! empty($actionUrl))
{{ $actionText }}:
{{ $actionUrl }}

@endif
@if (! empty($steps))
{{ strtoupper(__('documents.email.where_to_begin')) }}
@foreach ($steps as $step)
{{ $loop->iteration }}. {{ $step[0] }}. {{ $step[1] }}
@endforeach

@endif
@foreach ($outro as $line)
{{ $line }}

@endforeach
{{ __('documents.email.regards') }}
@if (! empty($signedBy))
{{ $signedBy }}, {{ $signedTitle }}
@else
{{ __('documents.email.team', ['app' => $appName]) }}
@endif

--
{{ config('documents.legal_name') }}
{{ config('documents.address') }} · {{ config('documents.email') }}@if (config('documents.phone')) · {{ config('documents.phone') }}@endif

(c) {{ now()->year }} {{ config('app.legal_name') }}
