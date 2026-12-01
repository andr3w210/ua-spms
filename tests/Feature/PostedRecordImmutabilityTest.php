<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\DocumentSignatory;
use App\Models\Iar;
use App\Models\IarItem;
use App\Models\Ris;
use App\Models\RisItem;
use App\Models\StockAllocation;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class PostedRecordImmutabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_posted_documents_cannot_be_modified_or_deleted(): void
    {
        $document = Document::factory()->create(['status' => 'posted', 'posted_at' => now()]);

        foreach ([
            fn () => $document->update(['status' => 'draft']),
            fn () => $document->delete(),
            fn () => $document->forceDelete(),
        ] as $action) {
            try {
                $action();
                $this->fail('A posted document was changed.');
            } catch (LogicException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
        $this->assertDatabaseHas('documents', ['id' => $document->id, 'status' => 'posted', 'deleted_at' => null]);
    }

    public function test_draft_documents_cannot_be_force_deleted(): void
    {
        $document = Document::factory()->create();
        $this->expectException(LogicException::class);
        $document->forceDelete();
    }

    public function test_stale_draft_instance_cannot_change_a_posted_document(): void
    {
        $document = Document::factory()->create();
        $stale = Document::findOrFail($document->id);
        $document->update(['status' => 'posted', 'posted_at' => now()]);

        $this->expectException(LogicException::class);
        $stale->update(['status' => 'submitted']);
    }

    public function test_a_movement_cannot_be_added_to_a_posted_document(): void
    {
        $document = Document::factory()->create(['status' => 'posted', 'posted_at' => now()]);
        $this->expectException(LogicException::class);
        StockMovement::factory()->create(['document_id' => $document->id]);
    }

    public function test_stock_movements_and_allocations_are_append_only(): void
    {
        $movement = StockMovement::factory()->create();
        $allocation = StockAllocation::factory()->create();
        foreach ([
            fn () => $movement->update(['quantity' => '123456']),
            fn () => $movement->delete(),
            fn () => $movement->forceDelete(),
            fn () => $allocation->update(['quantity' => '123456']),
            fn () => $allocation->delete(),
        ] as $action) {
            try {
                $action();
                $this->fail('An immutable stock record was changed.');
            } catch (LogicException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
    }

    public function test_posted_iar_lines_cannot_be_changed_or_added(): void
    {
        $iar = Iar::factory()->create();
        $line = IarItem::factory()->create(['iar_id' => $iar->id]);
        $iar->document->update(['status' => 'posted', 'posted_at' => now()]);

        foreach ([
            fn () => $line->update(['quantity' => 999]),
            fn () => $line->delete(),
            fn () => IarItem::factory()->create(['iar_id' => $iar->id, 'purchase_order_item_id' => $line->purchase_order_item_id]),
        ] as $action) {
            try {
                $action();
                $this->fail('A posted IAR line was changed.');
            } catch (LogicException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
    }

    public function test_posted_ris_lines_and_signatories_cannot_be_changed(): void
    {
        $ris = Ris::factory()->create();
        $line = RisItem::factory()->create(['ris_id' => $ris->id]);
        $signatory = DocumentSignatory::factory()->create(['document_id' => $ris->document_id]);
        $ris->document->update(['status' => 'posted', 'posted_at' => now()]);

        foreach ([
            fn () => $line->update(['quantity_issued' => 999]),
            fn () => $ris->update(['purpose' => 'Changed']),
            fn () => $signatory->update(['name' => 'Changed']),
        ] as $action) {
            try {
                $action();
                $this->fail('A posted RIS record was changed.');
            } catch (LogicException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
    }
}
