<?php

return [

    /*
    | Inclusive number of days from today (UTC) used to include upcoming
    | deadlines in the Timeline. Invalid/non-negative values fall back to 90
    | in TimelineService.
    */

    'window_days' => env('TIMELINE_WINDOW_DAYS', 90),

];
