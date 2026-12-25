<?php

return [

    /*
    | Shared secret for POST /api/jobs/expiration-alerts (x-cron-secret header
    | or Bearer). Calls are rejected when unset (fail closed).
    */

    'secret' => env('CRON_SECRET'),

    /*
    | Inclusive number of days from today (UTC) used to classify records as
    | "expiring"; earlier dates are classified as "expired".
    */

    'window_days' => env('EXPIRATION_ALERT_WINDOW_DAYS', 30),

];
