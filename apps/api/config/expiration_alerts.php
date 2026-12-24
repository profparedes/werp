<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Endpoint de alertas de vencimento (WERP-034)
    |--------------------------------------------------------------------------
    |
    | `secret` é o segredo compartilhado exigido pelo endpoint protegido
    | `POST /api/jobs/expiration-alerts` (header `x-cron-secret` ou Bearer).
    | Sem valor configurado, todas as chamadas são rejeitadas (fail closed).
    |
    */

    'secret' => env('CRON_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | Janela de alertas
    |--------------------------------------------------------------------------
    |
    | Quantidade de dias (inclusiva, a partir de hoje em UTC) usada para
    | classificar registros como "vencendo". Registros com data anterior a
    | hoje são classificados como "vencidos".
    |
    */

    'window_days' => env('EXPIRATION_ALERT_WINDOW_DAYS', 30),

];
