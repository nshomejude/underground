<?php

declare(strict_types=1);

namespace Interfaces\Http\Projects;

use Domain\Projects\Catalog;
use Domain\Projects\ProjectStatus;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

/** Validation rules and upload storage shared by the admin web pages and the admin API. */
final class AdminRules
{
    private const FILE_MIMES = 'pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv';

    /** @return array<string, mixed> */
    public static function funding(): array
    {
        return [
            'funding_goal_minor' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'currency' => ['nullable', 'string', 'size:3', 'alpha'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'region' => ['nullable', 'string', 'max:120'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'is_public' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, mixed> */
    public static function status(): array
    {
        return ['status' => ['required', Rule::enum(ProjectStatus::class)]];
    }

    /** @return array<string, mixed> */
    public static function update(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:20000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:10240', 'mimes:'.self::FILE_MIMES],
        ];
    }

    /** @return array<string, mixed> */
    public static function expense(): array
    {
        return [
            'amount_minor' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'category' => ['required', Rule::in(array_keys(Catalog::EXPENSE_CATEGORIES))],
            'supplier' => ['nullable', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:500'],
            'spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'receipt' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'],
        ];
    }

    /** @return array<string, mixed> */
    public static function kpi(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'unit' => ['nullable', 'string', 'max:40'],
            'baseline' => ['nullable', 'numeric'],
            'target' => ['required', 'numeric'],
        ];
    }

    /** @return array<string, mixed> */
    public static function reading(): array
    {
        return ['value' => ['required', 'numeric'], 'as_of' => ['required', 'date_format:Y-m-d']];
    }

    /** @return array<string, mixed> */
    public static function beneficiaries(): array
    {
        return [
            'category' => ['required', Rule::in(array_keys(Catalog::BENEFICIARY_CATEGORIES))],
            'label' => ['nullable', 'required_if:category,region', 'string', 'max:120'],
            'planned' => ['required', 'integer', 'min:0'],
            'actual' => ['required', 'integer', 'min:0'],
        ];
    }

    /** @return list<array{path: string, original_name: string, mime: string, size: int}> */
    public static function storeAttachments(Request $request): array
    {
        $files = $request->file('attachments', []);

        return array_values(array_map(fn (UploadedFile $f): array => [
            'path' => $f->store('projects/updates', (string) config('projects.disk', 'public')),
            'original_name' => mb_substr($f->getClientOriginalName(), 0, 255),
            'mime' => (string) $f->getMimeType(),
            'size' => (int) $f->getSize(),
        ], is_array($files) ? $files : [$files]));
    }

    public static function storeReceipt(Request $request): ?string
    {
        $file = $request->file('receipt');

        return $file instanceof UploadedFile
            ? $file->store('projects/receipts', (string) config('projects.receipts_disk', 'local'))
            : null;
    }
}
