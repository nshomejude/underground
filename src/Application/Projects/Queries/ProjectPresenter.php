<?php

declare(strict_types=1);

namespace Application\Projects\Queries;

use Domain\Projects\Catalog;
use Domain\Projects\KpiProgress;
use Domain\Projects\ProgrammeFileRules;
use Domain\Projects\ProgrammeVideo;
use Illuminate\Support\Facades\Storage;
use Infrastructure\Projects\Models\FundedProject;
use Infrastructure\Projects\Models\ProgrammeFile;
use Infrastructure\Projects\Models\ProjectBeneficiary;
use Infrastructure\Projects\Models\ProjectBeneficiaryReport;
use Infrastructure\Projects\Models\ProjectContribution;
use Infrastructure\Projects\Models\ProjectExpense;
use Infrastructure\Projects\Models\ProjectKpi;
use Infrastructure\Projects\Models\ProjectMilestone;
use Infrastructure\Projects\Models\ProjectUpdate;
use Infrastructure\Projects\Models\ProjectUpdateAttachment;

/** Public read models. Never exposes contributor identity unless they chose a display name. */
final class ProjectPresenter
{
    /** @return array<string, mixed> */
    public static function summary(FundedProject $p, bool $exact = false): array
    {
        return [
            'id' => (int) $p->id,
            'slug' => $p->slug,
            'title' => $p->title,
            'sector' => $p->sector,
            'summary' => $p->summary ?? $p->body,
            'region' => $p->region,
            'status' => $p->status->value,
            'start_date' => $p->start_date?->toDateString(),
            'end_date' => $p->end_date?->toDateString(),
            'funding' => ($exact ? $p->funding() : $p->cachedFunding())->toArray(),
            'url' => route('projects.show', $p->slug),
        ];
    }

    /** @return array<string, mixed> */
    public static function contribution(ProjectContribution $c): array
    {
        return [
            'id' => (int) $c->id,
            'contributor' => $c->is_anonymous || $c->display_name === null ? 'Anonymous' : $c->display_name,
            'amount_minor' => (int) $c->amount_minor,
            'currency' => $c->currency,
            'source' => $c->source,
            'confirmed_at' => $c->confirmed_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function expense(ProjectExpense $e): array
    {
        return [
            'id' => (int) $e->id,
            'amount_minor' => (int) $e->amount_minor,
            'currency' => $e->currency,
            'category' => $e->category,
            'category_label' => Catalog::EXPENSE_CATEGORIES[$e->category] ?? $e->category,
            'supplier' => $e->supplier,
            'description' => $e->description,
            'spent_on' => $e->spent_on?->toDateString(),
            'has_receipt' => $e->receipt_path !== null,
            'receipt_url' => $e->receipt_path !== null ? route('projects.expenses.receipt', $e->id) : null,
            'status' => $e->status,
        ];
    }

    /** @return array<string, mixed> */
    public static function update(ProjectUpdate $u): array
    {
        return [
            'id' => (int) $u->id,
            'title' => $u->title,
            'body' => $u->body,
            'published_at' => $u->published_at?->toIso8601String(),
            'attachments' => $u->attachments->map(fn (ProjectUpdateAttachment $a): array => [
                'name' => $a->original_name,
                'mime' => $a->mime,
                'size' => (int) $a->size,
                'url' => Storage::disk((string) config('projects.disk', 'public'))->url($a->path),
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function kpi(ProjectKpi $k): array
    {
        return [
            'id' => (int) $k->id,
            'name' => $k->name,
            'unit' => $k->unit,
            'baseline' => (float) $k->baseline,
            'target' => (float) $k->target,
            'actual' => (float) $k->current,
            'as_of' => $k->as_of?->toDateString(),
            'progress_percent' => KpiProgress::percent((float) $k->baseline, (float) $k->target, (float) $k->current),
            'history' => $k->readings->map(fn ($r): array => ['value' => (float) $r->value, 'as_of' => $r->as_of->toDateString()])->all(),
        ];
    }

    /** @return array{categories: list<array<string, mixed>>, regions: list<array<string, mixed>>, named: list<array<string, mixed>>} */
    public static function beneficiaries(FundedProject $p, bool $includePrivate = false): array
    {
        $reports = $p->beneficiaryReports()->orderBy('category')->orderBy('label')->get();
        $row = fn (ProjectBeneficiaryReport $r): array => [
            'category' => $r->category,
            'label' => $r->category === 'region' ? $r->label : Catalog::BENEFICIARY_CATEGORIES[$r->category],
            'planned' => (int) $r->planned,
            'actual' => (int) $r->actual,
        ];

        $named = $p->beneficiaries()->when(! $includePrivate, fn ($q) => $q->where('consent_public', true))->orderBy('name')->get();

        return [
            'categories' => $reports->where('category', '!=', 'region')->map($row)->values()->all(),
            'regions' => $reports->where('category', 'region')->map($row)->values()->all(),
            'named' => $named->map(fn (ProjectBeneficiary $b): array => [
                'name' => $b->name,
                'region' => $b->region,
                'company_id' => $b->company_id,
            ] + ($includePrivate ? ['id' => (int) $b->id, 'consent_public' => (bool) $b->consent_public] : []))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function transparency(FundedProject $p): array
    {
        $spending = $p->expenses()->where('status', 'recorded')
            ->selectRaw('category, SUM(amount_minor) as total')->groupBy('category')->orderBy('category')->get()
            ->map(fn ($r): array => [
                'category' => $r->category,
                'label' => Catalog::EXPENSE_CATEGORIES[$r->category] ?? $r->category,
                'total_minor' => (int) $r->total,
            ])->all();

        return self::summary($p, exact: true) + [
            'body' => $p->body,
            'milestones' => $p->milestones()->orderBy('position')->get()->map(fn (ProjectMilestone $m): array => [
                'title' => $m->title,
                'due_date' => $m->due_date?->toDateString(),
                'completed_at' => $m->completed_at?->toIso8601String(),
            ])->all(),
            'kpis' => $p->kpis()->with('readings')->orderBy('id')->get()->map(fn (ProjectKpi $k) => self::kpi($k))->all(),
            'beneficiaries' => self::beneficiaries($p),
            'spending_by_category' => $spending,
            'contributors_count' => $p->contributions()->where('status', 'confirmed')->count(),
            'programme' => self::programme($p),
        ];
    }

    /** Programme detail content (all optional; empty lists hide their section). @return array<string, mixed> */
    public static function programme(FundedProject $p): array
    {
        $files = ProgrammeFile::query()->where('project_id', $p->id)->orderBy('position')->orderBy('id')->get()->groupBy('kind');
        $url = fn (ProgrammeFile $f): ?string => $f->hasFile() ? route('projects.files.show', ['slug' => $p->slug, 'file' => $f->id]) : null;
        $locale = app()->getLocale();
        $brochure = $files->get(ProgrammeFileRules::BROCHURE)?->last();
        $poster = $files->get(ProgrammeFileRules::POSTER)?->last();
        $video = ProgrammeVideo::tryFrom($p->video_url);

        $documents = collect($files->get(ProgrammeFileRules::DOCUMENT, []))->map(fn (ProgrammeFile $f): array => [
            'title' => (string) $f->title,
            'url' => $url($f),
            'type' => ProgrammeFileRules::DOCUMENT_MIMES[(string) $f->mime] ?? null,
            'size' => $f->size !== null ? ProgrammeFileRules::humanSize((int) $f->size, $locale) : null,
            'uploaded' => true,
        ])->all();
        $partners = collect($files->get(ProgrammeFileRules::PARTNER, []))->map(fn (ProgrammeFile $f): array => [
            'name' => (string) $f->title,
            'logo' => $url($f) ?? '',
            'url' => (string) $f->partner_url,
        ])->all();

        return [
            'icon' => $p->icon,
            'tagline' => $p->tagline,
            'features' => $p->features ?? [],
            'objectives' => $p->objectives ?? [],
            'activities' => $p->activities ?? [],
            'partners' => array_merge($partners, $p->partners ?? []),
            'faq' => $p->faq ?? [],
            'documents' => array_merge($documents, $p->documents ?? []),
            'video_url' => $video?->source,
            'video' => $video !== null ? ['kind' => $video->kind, 'url' => $video->url, 'embed' => $video->isEmbed()] : null,
            'video_poster' => $poster !== null ? $url($poster) : $p->video_poster,
            'brochure_url' => $brochure !== null ? $url($brochure) : $p->brochure_path,
            'brochure_meta' => $brochure !== null ? ProgrammeFileRules::describe($brochure->mime, $brochure->size, $locale) : null,
            'launch_date' => $p->launch_date?->toDateString(),
            'duration' => $p->duration,
            'zone' => $p->zone,
            'target_audience' => $p->target_audience,
            'contact_email' => $p->contact_email,
        ];
    }
}
