<?php

namespace Tests\Feature;

use App\Enums\ItemClassification;
use App\Models\Employee;
use App\Models\Office;
use App\Models\PropertyAssignment;
use App\Models\PropertyRecord;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Setting;
use App\Models\User;
use App\Services\DocumentReversalService;
use App\Services\IarService;
use App\Services\PropertyNumberService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class SemiExpendableReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_posting_creates_one_numbered_record_per_unit_with_receiving_custody(): void
    {
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        Setting::create(['key' => 'semi_property_number_format', 'value' => 'SEMI-YEAR-SERIAL']);
        $po = PurchaseOrder::factory()->create();
        $line = PurchaseOrderItem::factory()->create([
            'purchase_order_id' => $po->id, 'quantity' => 3,
            'classification' => ItemClassification::SemiExpendableLow,
        ]);
        $receiver = Employee::factory()->create();
        $service = app(IarService::class);
        $iar = $service->create($po, [
            'document_date' => '2026-01-02', 'office_id' => Office::factory()->create()->id,
            'responsibility_center_code' => 'RC-01', 'inspector_id' => $receiver->id,
            'receiver_id' => $receiver->id,
            'items' => [['purchase_order_item_id' => $line->id, 'quantity' => '2', 'new_stock_number' => 'SEMI-TEST']],
        ], User::factory()->create());
        $actor = User::findOrFail($iar->document->created_by);
        $service->advance($iar, 'for_inspection', $actor);
        $service->advance($iar, 'accepted', $actor);
        $service->post($iar, $actor);

        $records = PropertyRecord::orderBy('id')->get();
        $this->assertSame(['SEMI-2026-0001', 'SEMI-2026-0002'], $records->pluck('property_number')->all());
        foreach ($records as $record) {
            $assignment = $record->assignments()->sole();
            $this->assertEquals($receiver->id, $assignment->employee_id);
            $this->assertEquals($receiver->office_id, $assignment->office_id);
            $this->assertEquals($iar->document_id, $assignment->document_id);
            $this->assertEquals('100.00', $record->acquisition_cost);
        }
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertSame('2.000', $line->fresh()->quantity_received);

        app(DocumentReversalService::class)->reverse($iar->document, [
            'document_date' => '2026-01-03', 'reason' => 'Incorrect receipt', 'signatory_id' => $receiver->id,
        ], User::factory()->create());
        $this->assertSame(['reversed', 'reversed'], PropertyRecord::orderBy('id')->pluck('status')->all());
        $this->assertSame('0.000', $line->fresh()->quantity_received);
        $this->assertSame(2, PropertyRecord::count());
    }

    public function test_property_and_custody_history_cannot_be_permanently_deleted(): void
    {
        $record = PropertyRecord::factory()->create();
        $assignment = PropertyAssignment::factory()->create(['property_record_id' => $record->id]);
        foreach ([
            fn () => $record->forceDelete(),
            fn () => $assignment->update(['ended_at' => '2026-01-01']),
            fn () => $assignment->delete(),
        ] as $action) {
            try {
                $action();
                $this->fail('Protected property history was changed.');
            } catch (LogicException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
    }

    public function test_property_numbers_reset_annually_and_rollback_with_transaction(): void
    {
        Setting::create(['key' => 'semi_property_number_format', 'value' => 'SEMI-YEAR-SERIAL']);
        $numbers = app(PropertyNumberService::class);
        $this->assertSame('SEMI-2026-0001', DB::transaction(fn () => $numbers->nextSemiExpendable(2026)));
        try {
            DB::transaction(function () use ($numbers): void {
                $this->assertSame('SEMI-2026-0002', $numbers->nextSemiExpendable(2026));
                throw new LogicException('Rollback');
            });
        } catch (LogicException $exception) {
            $this->assertSame('Rollback', $exception->getMessage());
        }
        $this->assertSame('SEMI-2026-0002', DB::transaction(fn () => $numbers->nextSemiExpendable(2026)));
        $this->assertSame('SEMI-2027-0001', DB::transaction(fn () => $numbers->nextSemiExpendable(2027)));
    }
}
