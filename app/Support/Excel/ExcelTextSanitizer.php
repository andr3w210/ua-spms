<?php

namespace App\Support\Excel;

class ExcelTextSanitizer
{
    public static function sanitize(mixed $value): mixed
    {
        if (is_string($value) && preg_match('/^[=+\-@]/', $value)) {
            return "'".$value;
        }

        return $value;
    }
}
