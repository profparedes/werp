<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Exportação de Data Book por Projeto (WERP-035)
    |--------------------------------------------------------------------------
    |
    | O pacote é gerado sob demanda na requisição (sem fila/Redis) e devolvido
    | como ZIP com PDF-resumo, manifesto de links assinados e os PDFs vinculados
    | baixados do Object Storage. Para respeitar o Render free tier, os limites
    | abaixo restringem quantos PDFs entram no ZIP e o volume total baixado.
    | Arquivos omitidos continuam no índice/manifesto com link assinado.
    |
    */

    'signed_url_ttl_seconds' => (int) env('DATA_BOOK_SIGNED_URL_TTL_SECONDS', 900),

    'max_pdf_files' => (int) env('DATA_BOOK_MAX_PDF_FILES', 25),

    'max_single_pdf_bytes' => (int) env('DATA_BOOK_MAX_SINGLE_PDF_BYTES', 10485760),

    'max_total_pdf_bytes' => (int) env('DATA_BOOK_MAX_TOTAL_PDF_BYTES', 26214400),

];
