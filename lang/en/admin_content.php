<?php

declare(strict_types=1);

/* Admin > Content: public statistics and media library. */
return [
    'save' => 'Save',
    'stats' => [
        'title' => 'Public statistics',
        'eyebrow' => 'Content',
        'intro' => 'Figures shown on the homepage, About, Adhésion and digital services bands. “Live” computes the figure from real data (active member companies, regions with members, sectors, programmes, active partners); “Manual” shows the value you enter, with its “as of” date. When a live count is zero, the editorial default is shown.',
        'mode' => 'Mode',
        'live' => 'Live (real data)',
        'manual' => 'Manual',
        'value' => 'Manual value (e.g. 2 500+, 95 %)',
        'as_of' => 'As of',
        'shown' => 'Shown now:',
        'live_now' => 'Live count: :n',
        'no_live' => 'No live source: manual only.',
        'members' => 'Members',
        'regions' => 'Regions',
        'sectors' => 'Sectors',
        'programmes' => 'Programmes',
        'partnerships' => 'Partners',
        'years' => 'Years of engagement',
        'satisfaction' => 'Satisfaction',
        'secure' => 'Security / availability',
    ],
    'media' => [
        'title' => 'Media library',
        'eyebrow' => 'Content',
        'intro' => 'Replace the INTERIM photos of the public pages, slot by slot. Uploads are resized (≤ 1920 px) and re-encoded. Give each one its credit/licence so docs/design/photo-credits.md can be updated (copy the table at the bottom).',
        'image' => 'Image',
        'credit' => 'Credit / licence',
        'upload' => 'Upload replacement',
        'reset' => 'Back to the interim photo',
        'replaced' => 'Replaced',
        'interim' => 'INTERIM',
        'saved' => 'Photo replaced.',
        'reset_done' => 'Slot reset to the interim photo.',
        'credits_title' => 'Credits of replaced photos (for docs/design/photo-credits.md)',
        'credits_help' => 'Markdown table of every replaced slot with its credit/licence.',
    ],
];
