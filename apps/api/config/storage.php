<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Central de Arquivos — Object Storage
    |--------------------------------------------------------------------------
    |
    | O disk S3-compatible usado fica em config/filesystems.php (`supabase`).
    | Todas as URLs assinadas são emitidas pela API; o front nunca recebe
    | credenciais do bucket. A expiração padrão das URLs é de 15 minutos.
    |
    */

    'disk' => env('FILE_STORAGE_DISK', 'supabase'),

    'url_ttl_seconds' => (int) env('FILE_STORAGE_URL_TTL', 900),

    'max_upload_bytes' => (int) env('FILE_STORAGE_MAX_UPLOAD_BYTES', 20971520),

];
