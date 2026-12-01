<?php

namespace App\Models\Concerns;

use App\Models\Document;
use LogicException;

trait ProtectsDocumentRecords
{
    protected static function bootProtectsDocumentRecords(): void
    {
        static::creating(function ($record): void {
            $record->assertDocumentIsMutable(false);
        });
        static::updating(function ($record): void {
            $record->assertDocumentIsMutable(true);
            $record->assertDocumentIsMutable(false);
        });
        static::deleting(function (): void {
            throw new LogicException('Document records cannot be permanently deleted.');
        });
    }

    private function assertDocumentIsMutable(bool $original): void
    {
        $documentId = $this->documentIdForGuard($original);
        if ($documentId === null) {
            return;
        }
        $document = Document::withTrashed()->find($documentId);
        if ($document && ($document->posted_at !== null || $document->status === 'posted')) {
            throw new LogicException('Records belonging to posted documents cannot be modified.');
        }
    }

    abstract protected function documentIdForGuard(bool $original): ?int;
}
