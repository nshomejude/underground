{{-- Generic finance table: $columns (key => label), $rows (list of arrays), optional $totals, optional $link (callable row => url) --}}
@php $money = fn ($v, string $key = '') => is_int($v) ? (str_ends_with($key, '_minor') ? \Shared\Money\Money::format($v) : number_format($v, 0, ',', ' ')) : $v; @endphp
<div class="overflow-x-auto rounded-adm border border-hairline bg-surface shadow-adm-xs">
    <table class="w-full min-w-[640px] border-collapse text-left text-sm">
        <thead>
            <tr class="border-b border-hairline bg-surface-raised/40 text-[11px] font-medium uppercase tracking-wider text-muted">
                @foreach ($columns as $label)<th class="px-4 py-3 font-semibold">{{ $label }}</th>@endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr class="border-b border-hairline last:border-b-0 hover:bg-surface-raised">
                    @foreach (array_keys($columns) as $i => $key)
                        @php $value = is_array($row[$key] ?? null) ? json_encode($row[$key]) : ($row[$key] ?? ''); @endphp
                        <td class="px-4 py-2 {{ str_ends_with($key, '_minor') ? 'text-right font-mono' : 'text-body' }}">
                            @if ($i === 0 && isset($link) && ($href = $link($row)))
                                <a href="{{ $href }}" class="text-gold hover:text-gold-bright">{{ $money($value, $key) }}</a>
                            @else
                                {{ $money($value, $key) }}
                            @endif
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) }}" class="px-4 py-6 text-center text-muted">Aucune donnée.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@if (! empty($totals))
    <dl class="mt-3 flex flex-wrap gap-x-6 gap-y-1 text-sm">
        @foreach ($totals as $key => $value)
            <div><dt class="inline text-muted">{{ str_replace('_minor', '', $key) }} :</dt> <dd class="inline font-mono text-cream">{{ $money($value, $key) }}</dd></div>
        @endforeach
    </dl>
@endif
