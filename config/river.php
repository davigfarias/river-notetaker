<?php

return [

    /*
     * Static bearer token that protects POST /api/v1/users.
     * Empty = user registration switched off (503).
     */
    'admin_token' => env('RIVER_ADMIN_TOKEN'),

    /*
     * Lifetime, in days, of the login token issued by POST /api/v1/sessions.
     */
    'session_token_days' => (int) env('RIVER_SESSION_TOKEN_DAYS', 30),

];
