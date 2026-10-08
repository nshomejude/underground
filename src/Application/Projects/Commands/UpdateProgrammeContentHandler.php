<?php

declare(strict_types=1);

namespace Application\Projects\Commands;

use Infrastructure\Projects\ProjectAudit;
use Infrastructure\Projects\ProjectsAccess;

final class UpdateProgrammeContentHandler
{
    public const FIELDS = [
        'tagline', 'features', 'objectives', 'activities', 'partners', 'video_url', 'video_poster', 'brochure_path',
        'launch_date', 'duration', 'zone', 'target_audience', 'contact_email', 'faq', 'documents',
    ];

    private const LISTS = ['features', 'objectives', 'activities', 'partners', 'faq', 'documents'];

    public function __construct(private readonly ProjectsAccess $access, private readonly ProjectAudit $audit) {}

    public function __invoke(UpdateProgrammeContent $c): void
    {
        $this->access->assertAdmin($c->actorId);

        $values = [];
        foreach (self::FIELDS as $field) {
            $value = $c->content[$field] ?? null;
            if (in_array($field, self::LISTS, true)) {
                $value = is_array($value) && $value !== [] ? array_values($value) : null;
            } elseif (is_string($value)) {
                $value = trim($value) === '' ? null : trim($value);
            }
            $values[$field] = $value;
        }

        $project = $this->access->managed($c->projectId, lock: true);
        $project->forceFill($values)->save();

        $this->audit->record($project->id, $c->actorId, 'programme.updated', [
            'project_id' => $project->id,
            'fields' => array_keys(array_filter($values, fn ($v) => $v !== null)),
        ]);
    }
}
