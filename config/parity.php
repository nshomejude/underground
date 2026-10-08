<?php

return [
    /*
     * Dev-only parity login (GET /__parity/login/{email}). The route is only
     * registered when APP_ENV=local AND this flag is true; requests must also
     * come from 127.0.0.1. Used by the design parity harness for logged-in
     * screenshots. Never enable outside a developer machine.
     */
    'enabled' => (bool) env('PARITY_LOGIN', false),
];
