<?php

declare(strict_types=1);

namespace Interfaces\Http\Projects;

use Domain\Projects\Catalog;
use Domain\Projects\ProgrammeVideo;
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

    /** Line formats of the programme list textareas (pipe-separated columns, one item per line). */
    public const PROGRAMME_LISTS = [
        'features' => ['icon', 'title', 'text'],
        'objectives' => ['icon', 'title'],
        'activities' => ['icon', 'title', 'text'],
        'partners' => ['name', 'logo', 'url'],
        'faq' => ['question', 'answer'],
        'documents' => ['title', 'url', 'type', 'size'],
    ];

    /** Columns that become links or images: only http(s) or site-relative paths are kept. */
    private const LINK_COLUMNS = ['logo', 'url'];

    /** @return array<string, mixed> */
    public static function programme(): array
    {
        $link = ['nullable', 'string', 'max:500', 'regex:#^(https?://|/)#i'];

        return [
            'tagline' => ['nullable', 'string', 'max:255'],
            'video_url' => ['nullable', 'url:https', 'max:500', static function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && $value !== '' && ProgrammeVideo::tryFrom($value) === null) {
                    $fail(__('programmes.files.bad_video'));
                }
            }],
            'video_poster' => $link,
            'brochure_path' => $link,
            'launch_date' => ['nullable', 'date_format:Y-m-d'],
            'duration' => ['nullable', 'string', 'max:120'],
            'zone' => ['nullable', 'string', 'max:160'],
            'target_audience' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:190'],
        ] + array_fill_keys(array_keys(self::PROGRAMME_LISTS), ['nullable', 'string', 'max:10000']);
    }

    /** Turns "a | b | c" lines into keyed rows; unsafe link columns are dropped. @return list<array<string, string>> */
    public static function parseLines(string $field, ?string $text): array
    {
        $columns = self::PROGRAMME_LISTS[$field];
        $rows = [];
        foreach (preg_split('/\R/', (string) $text) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line, count($columns)));
            $row = [];
            foreach ($columns as $i => $column) {
                $value = mb_substr($parts[$i] ?? '', 0, 1000);
                if (in_array($column, self::LINK_COLUMNS, true) && $value !== '' && ! preg_match('#^(https?://|/)#i', $value)) {
                    $value = '';
                }
                $row[$column] = $value;
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** The inverse of parseLines, for pre-filling the admin form. @param list<array<string, string>>|null $rows */
    public static function toLines(string $field, ?array $rows): string
    {
        return collect($rows ?? [])->map(fn (array $row): string => collect(self::PROGRAMME_LISTS[$field])
            ->map(fn (string $c): string => (string) ($row[$c] ?? ''))->join(' | '))->join("\n");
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
