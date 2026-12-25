<?php

return [

    /*
    | On-demand ZIP export limits for project Data Books (no queue/Redis).
    | Omitted files remain in the manifest with a signed URL.
    */

    'signed_url_ttl_seconds' => (int) env('DATA_BOOK_SIGNED_URL_TTL_SECONDS', 900),

    'max_pdf_files' => (int) env('DATA_BOOK_MAX_PDF_FILES', 25),

    'max_single_pdf_bytes' => (int) env('DATA_BOOK_MAX_SINGLE_PDF_BYTES', 10485760),

    'max_total_pdf_bytes' => (int) env('DATA_BOOK_MAX_TOTAL_PDF_BYTES', 26214400),

];
