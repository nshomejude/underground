<x-admin.shell title="Nouvelle écriture" eyebrow="Finance · Écritures" description="Saisie manuelle : le total des débits doit égaler le total des crédits. Une écriture comptabilisée ne se modifie plus ; on la contre-passe.">
    @include('admin.finance._nav')

    <form method="POST" action="{{ route('admin.finance.entries.store') }}" class="space-y-6">
        @csrf
        <div class="grid gap-4 md:grid-cols-4">
            <div class="flex flex-col gap-1.5">
                <label for="journal" class="text-[13px] font-medium text-body">Journal</label>
                <select id="journal" name="journal" class="rounded-adm border border-hairline bg-surface px-3 py-2 text-sm text-cream">
                    @foreach ($journals as $code => $name)<option value="{{ $code }}" @selected(old('journal', 'OD') === $code)>{{ $code }} — {{ $name }}</option>@endforeach
                </select>
            </div>
            <x-admin.field name="date" label="Date" type="date" :value="now()->format('Y-m-d')" />
            <x-admin.field name="reference" label="Référence" :required="false" />
            <x-admin.field name="currency" label="Devise" value="XAF" />
        </div>
        <x-admin.field name="description" label="Libellé" />

        <datalist id="accounts">
            @foreach ($accounts as $account)<option value="{{ $account->code }}">{{ $account->code }} — {{ $account->name }}</option>@endforeach
        </datalist>

        <table class="w-full text-sm">
            <thead><tr class="text-left text-[11px] uppercase tracking-wider text-muted"><th>Compte</th><th>Débit</th><th>Crédit</th><th>Projet</th><th>Libellé</th></tr></thead>
            <tbody>
                @for ($i = 0; $i < 6; $i++)
                    <tr>
                        <td><input list="accounts" name="lines[{{ $i }}][account_code]" value="{{ old("lines.$i.account_code") }}" aria-label="Compte ligne {{ $i + 1 }}" class="w-full rounded-adm border border-hairline bg-surface px-2 py-1 text-cream"></td>
                        <td><input type="number" min="0" name="lines[{{ $i }}][debit_minor]" value="{{ old("lines.$i.debit_minor") }}" aria-label="Débit ligne {{ $i + 1 }}" class="w-full rounded-adm border border-hairline bg-surface px-2 py-1 text-right text-cream"></td>
                        <td><input type="number" min="0" name="lines[{{ $i }}][credit_minor]" value="{{ old("lines.$i.credit_minor") }}" aria-label="Crédit ligne {{ $i + 1 }}" class="w-full rounded-adm border border-hairline bg-surface px-2 py-1 text-right text-cream"></td>
                        <td><input type="number" min="1" name="lines[{{ $i }}][project_id]" value="{{ old("lines.$i.project_id") }}" aria-label="Projet ligne {{ $i + 1 }}" class="w-full rounded-adm border border-hairline bg-surface px-2 py-1 text-cream"></td>
                        <td><input name="lines[{{ $i }}][memo]" value="{{ old("lines.$i.memo") }}" aria-label="Libellé ligne {{ $i + 1 }}" class="w-full rounded-adm border border-hairline bg-surface px-2 py-1 text-cream"></td>
                    </tr>
                @endfor
            </tbody>
        </table>

        <x-button variant="primary" type="submit">Comptabiliser</x-button>
    </form>
</x-admin.shell>
