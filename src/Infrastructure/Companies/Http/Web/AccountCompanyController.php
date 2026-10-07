<?php

declare(strict_types=1);

namespace Infrastructure\Companies\Http\Web;

use Application\Companies\Commands\AddCompanyMember;
use Application\Companies\Commands\ChangeCompanyLogo;
use Application\Companies\Commands\RegisterCompany;
use Application\Companies\Commands\RemoveCompanyDocument;
use Application\Companies\Commands\RemoveCompanyMember;
use Application\Companies\Commands\RemoveCompanyRecord;
use Application\Companies\Commands\SaveCompanyRecord;
use Application\Companies\Commands\UpdateCompanyProfile;
use Application\Companies\Commands\UploadCompanyDocument;
use Application\Companies\Queries\GetMyCompany;
use Application\Companies\Support\CompanyAccess;
use Application\Companies\Support\CompanyPresenter;
use Application\Companies\Support\CompanyProfile;
use Application\Companies\Support\CompanyRecords;
use Application\Companies\Support\CompanySectors;
use Domain\Companies\ValueObjects\CompanyRole;
use Domain\Shared\Exceptions\RuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Shared\Bus\CommandBus;
use Shared\Bus\QueryBus;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** /account/company: the member's own company pages (profile, sectors, catalogue, people, branches, documents, users). */
final class AccountCompanyController extends Controller
{
    use DispatchesCompanyCommands;
    use ServesCompanyDocuments;

    public const RECORDS = ['offerings' => CompanyRecords::OFFERING, 'people' => CompanyRecords::PERSON, 'branches' => CompanyRecords::BRANCH];

    public function __construct(
        private readonly CommandBus $commands,
        private readonly QueryBus $queries,
        private readonly CompanyAccess $access,
        private readonly CompanySectors $sectors,
    ) {}

    protected function bus(): CommandBus
    {
        return $this->commands;
    }

    public function show(Request $request): View
    {
        $details = $this->queries->ask(new GetMyCompany($request->user()->id));

        return view('companies.account.show', [
            'details' => $details,
            'plan' => $details === null ? null : CompanyPresenter::plan($details->company),
            'sectorOptions' => $this->sectors->options(),
            'selectedSectors' => $details === null ? [] : $this->sectors->slugsOf($details->company->id),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate(CompanyProfile::rules(creating: true) + $this->sectorRules());

        return $this->run(new RegisterCompany(
            $request->user()->id,
            array_intersect_key($input, array_flip(CompanyProfile::FIELDS)),
            array_values($input['sectors'] ?? []),
        ), 'Your company is registered.', route('account.company.show'));
    }

    public function update(Request $request): RedirectResponse
    {
        $input = $request->validate(CompanyProfile::rules(creating: false) + $this->sectorRules());
        $changes = array_intersect_key($input, array_flip(CompanyProfile::FIELDS));

        // An empty NIU box means "keep the stored one" (it is never shown back in full).
        if (($changes['tax_id'] ?? null) === null) {
            unset($changes['tax_id']);
        }

        return $this->run(new UpdateCompanyProfile(
            $this->myCompanyId($request), $request->user()->id, $changes, array_values($input['sectors'] ?? []),
        ), 'Company profile saved.');
    }

    public function logo(Request $request): RedirectResponse
    {
        $request->validate(['logo' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:2048']]);
        $file = $request->file('logo');

        return $this->run(new ChangeCompanyLogo($this->myCompanyId($request), $request->user()->id, $file?->getRealPath() ?: null), 'Logo updated.');
    }

    public function storeRecord(Request $request, string $records): RedirectResponse
    {
        $kind = self::RECORDS[$records];
        $input = $request->validate(CompanyRecords::rules($kind));

        return $this->run(new SaveCompanyRecord($kind, $this->myCompanyId($request), $request->user()->id, $this->booleans($request, $kind, $input)), 'Saved.');
    }

    public function updateRecord(Request $request, string $records, int $id): RedirectResponse
    {
        $kind = self::RECORDS[$records];
        $input = $request->validate(CompanyRecords::rules($kind));

        return $this->run(new SaveCompanyRecord($kind, $this->myCompanyId($request), $request->user()->id, $this->booleans($request, $kind, $input), $id), 'Saved.');
    }

    public function destroyRecord(Request $request, string $records, int $id): RedirectResponse
    {
        return $this->run(new RemoveCompanyRecord(self::RECORDS[$records], $this->myCompanyId($request), $request->user()->id, $id), 'Removed.');
    }

    public function storeDocument(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'type' => ['required', 'string', 'in:'.implode(',', array_keys((array) config('companies.document_types')))],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:'.(int) config('companies.documents_max_kb', 10240)],
            'issued_at' => ['nullable', 'date_format:Y-m-d'],
            'expires_at' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $file = $request->file('file');

        return $this->run(new UploadCompanyDocument(
            $this->myCompanyId($request), $request->user()->id, $input['type'], (string) $file->getRealPath(),
            $file->getClientOriginalName(), $input['issued_at'] ?? null, $input['expires_at'] ?? null,
        ), 'Document uploaded for review.');
    }

    public function destroyDocument(Request $request, int $document): RedirectResponse
    {
        return $this->run(new RemoveCompanyDocument($this->myCompanyId($request), $request->user()->id, $document), 'Document removed.');
    }

    public function downloadDocument(Request $request, int $document): StreamedResponse
    {
        return $this->streamDocument($this->myCompanyId($request), $document);
    }

    public function storeMember(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', 'in:'.CompanyRole::Admin->value.','.CompanyRole::Staff->value],
        ]);

        return $this->run(new AddCompanyMember($this->myCompanyId($request), $request->user()->id, $input['email'], $input['role']), 'User added.');
    }

    public function destroyMember(Request $request, int $user): RedirectResponse
    {
        return $this->run(new RemoveCompanyMember($this->myCompanyId($request), $request->user()->id, $user), 'User removed.');
    }

    private function myCompanyId(Request $request): int
    {
        return $this->access->companyIdFor($request->user()->id) ?? throw RuleViolation::notFound('You do not act for a company yet.');
    }

    /**
     * Unticked checkboxes are absent from a form post; a save replaces the record, so make them explicit.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function booleans(Request $request, string $kind, array $input): array
    {
        $flags = match ($kind) {
            CompanyRecords::OFFERING => ['is_export', 'is_published'],
            CompanyRecords::PERSON => ['is_public'],
            default => ['is_headquarters'],
        };

        foreach ($flags as $flag) {
            $input[$flag] = $request->boolean($flag);
        }

        return $input;
    }

    /** @return array<string, list<mixed>> */
    private function sectorRules(): array
    {
        return ['sectors' => ['sometimes', 'array', 'max:10'], 'sectors.*' => ['string', 'max:120']];
    }
}
