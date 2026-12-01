<?php

namespace App\Services;

use App\Models\DocumentSequence;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class DocumentNumberService
{
    public function next(string $type, DateTimeInterface $date): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Document numbers must be generated inside the document transaction.');
        }
        if (! preg_match('/^[A-Z]+$/', $type)) {
            throw new InvalidArgumentException('Document type must contain uppercase letters only.');
        }

        $period = $date->format('Y-m');
        $now = now();
        DB::table('document_sequences')->upsert(
            [['document_type' => $type, 'period' => $period, 'last_number' => 0, 'created_at' => $now, 'updated_at' => $now]],
            ['document_type', 'period'],
            ['document_type']
        );
        $sequence = DocumentSequence::where('document_type', $type)->where('period', $period)->lockForUpdate()->firstOrFail();
        $sequence->last_number++;
        $sequence->save();

        return $type.' '.$period.'-'.str_pad((string) $sequence->last_number, 4, '0', STR_PAD_LEFT);
    }
}
