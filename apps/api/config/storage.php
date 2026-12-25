<?php

return [

    /*
    | S3-compatible disk configured in config/filesystems.php (`supabase`).
    | Signed URLs are issued by the API; clients never receive bucket credentials.
    */

    'disk' => env('FILE_STORAGE_DISK', 'supabase'),

    'url_ttl_seconds' => (int) env('FILE_STORAGE_URL_TTL', 900),

    'max_upload_bytes' => (int) env('FILE_STORAGE_MAX_UPLOAD_BYTES', 20971520),

];
