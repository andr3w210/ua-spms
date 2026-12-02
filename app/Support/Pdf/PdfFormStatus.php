<?php

namespace App\Support\Pdf;

class PdfFormStatus
{
    public static function watermark(string $status, bool $isReversed): ?string
    {
        if ($isReversed) {
            return 'REVERSED';
        }

        return $status === 'posted' ? null : 'DRAFT - NOT POSTED';
    }
}
