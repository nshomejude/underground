@php
    $links = [
        ['Tableau de bord', route('admin.finance.dashboard')],
        ['Écritures', route('admin.finance.index', 'entries')],
        ['Plan comptable', route('admin.finance.index', 'accounts')],
        ['Factures / reçus', route('admin.finance.index', 'documents')],
        ['Relevés', route('admin.finance.index', 'statement-lines')],
        ['Budgets', route('admin.finance.index', 'budgets')],
        ['Périodes', route('admin.finance.index', 'periods')],
        ['Audit', route('admin.finance.index', 'audit')],
    ];
@endphp
<nav class="mb-6 flex flex-wrap gap-2 text-xs font-semibold uppercase tracking-wider" aria-label="Finance">
    @foreach ($links as [$label, $href])
        <a href="{{ $href }}" class="rounded-adm border border-hairline px-3 py-1.5 {{ url()->current() === $href ? 'bg-surface-raised text-gold' : 'text-body hover:text-gold' }}">{{ $label }}</a>
    @endforeach
</nav>
@if (session('status'))
    <p class="mb-4 rounded-adm border border-hairline bg-surface-raised px-4 py-2 text-sm text-cream" role="status">{{ session('status') }}</p>
@endif
@if ($errors->any())
    <div class="mb-4 rounded-adm border border-danger/40 px-4 py-2 text-sm text-danger" role="alert">
        @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
    </div>
@endif
