<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Office;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\IarService;
use App\Services\RisService;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MySqlConcurrencyTest extends TestCase
{
    public function test_two_simultaneous_issues_cannot_consume_the_same_stock(): void
    {
        if (getenv('SPMS_RUN_MYSQL_CONCURRENCY') !== '1') {
            $this->markTestSkipped('Requires an explicitly enabled isolated MySQL database.');
        }
        $database = (string) config('database.connections.mysql.database');
        if (config('database.default') !== 'mysql' || ! preg_match('/^ua_spms_test_[a-f0-9]{16}$/', $database)) {
            $this->fail('Refusing to run concurrency test on an unexpected database.');
        }
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        Setting::create(['key' => 'entity_name', 'value' => 'University of Antique']);
        Role::findOrCreate('Supply Officer');
        Role::findOrCreate('Approving Authority');
        $user = User::factory()->create();
        $user->assignRole('Supply Officer');
        $approver = User::factory()->create();
        $approver->assignRole('Approving Authority');
        $employee = Employee::factory()->create(['user_id' => $user->id]);
        $approverEmployee = Employee::factory()->create(['user_id' => $approver->id]);
        $office = Office::factory()->create();
        $po = PurchaseOrder::factory()->create();
        $line = PurchaseOrderItem::factory()->create(['purchase_order_id' => $po->id, 'quantity' => '1']);
        $iarService = app(IarService::class);
        $iar = $iarService->create($po, [
            'document_date' => '2026-01-01', 'office_id' => $office->id, 'responsibility_center_code' => 'RC-01',
            'inspector_id' => $employee->id, 'receiver_id' => $employee->id,
            'items' => [['purchase_order_item_id' => $line->id, 'quantity' => '1', 'new_stock_number' => 'TEST-STOCK']],
        ], $user);
        $iarService->advance($iar, 'for_inspection', $user);
        $iarService->advance($iar, 'accepted', $user);
        $iarService->post($iar, $user);
        $itemId = $line->fresh()->item_id;
        $risService = app(RisService::class);
        $risIds = [];
        for ($i = 0; $i < 2; $i++) {
            $ris = $risService->create([
                'document_date' => '2026-01-02', 'fund_id' => $po->fund_id, 'office_id' => $office->id,
                'responsibility_center_code' => 'RC-01', 'purpose' => 'Concurrency test',
                'requested_by' => $employee->id, 'approved_by' => $approverEmployee->id,
                'issued_by' => $employee->id, 'received_by' => $employee->id,
                'items' => [['item_id' => $itemId, 'quantity_requested' => '1']],
            ], $user);
            $risService->advance($ris, 'submitted', $user);
            $risService->advance($ris, 'approved', $approver);
            $risIds[] = $ris->id;
        }
        $worker = dirname(__DIR__).DIRECTORY_SEPARATOR.'Support'.DIRECTORY_SEPARATOR.'issue_stock_worker.php';
        $processes = [];
        foreach ($risIds as $id) {
            $process = proc_open([PHP_BINARY, $worker, (string) $id, (string) $user->id], [
                0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
            ], $pipes);
            $this->assertIsResource($process);
            $processes[] = [$process, $pipes];
        }
        foreach ($processes as [, $pipes]) {
            $this->assertSame("READY\n", str_replace("\r\n", "\n", (string) fgets($pipes[1])));
        }
        foreach ($processes as [, $pipes]) {
            fwrite($pipes[0], "GO\n");
            fclose($pipes[0]);
        }
        $results = [];
        foreach ($processes as [$process, $pipes]) {
            $results[] = trim((string) stream_get_contents($pipes[1]));
            $error = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $this->assertSame(0, proc_close($process), $error);
        }
        sort($results);
        $this->assertSame(['ISSUED', 'REJECTED'], $results);
        $balance = '0.000';
        foreach (StockMovement::where('fund_id', $po->fund_id)->where('item_id', $itemId)->get() as $movement) {
            $balance = bcadd($balance, (string) $movement->quantity, 3);
        }
        $this->assertSame('0.000', $balance);
    }
}
