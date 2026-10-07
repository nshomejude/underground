<?php

return [

    /*
    | Schedule `outbox:relay` every minute. Set OUTBOX_SCHEDULE=false where a
    | dedicated `outbox:relay --loop` worker runs (the Docker `outbox` service).
    */
    'schedule' => (bool) env('OUTBOX_SCHEDULE', true),

    'max_attempts' => (int) env('OUTBOX_MAX_ATTEMPTS', 8),

];
