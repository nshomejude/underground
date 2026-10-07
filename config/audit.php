<?php

return [
    // audit_logs rows older than this are deleted by `audit:prune` (scheduled daily).
    'retention_days' => (int) env('AUDIT_RETENTION_DAYS', 400),
];
