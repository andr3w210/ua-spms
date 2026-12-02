<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private function documentExpressions(string $row): array
    {
        return [
            'document_signatories' => "$row.document_id",
            'iars' => "$row.document_id",
            'iar_items' => "(SELECT document_id FROM iars WHERE id = $row.iar_id)",
            'ris' => "$row.document_id",
            'ris_items' => "(SELECT document_id FROM ris WHERE id = $row.ris_id)",
            'purchase_orders' => "$row.document_id",
            'purchase_order_items' => "(SELECT document_id FROM purchase_orders WHERE id = $row.purchase_order_id)",
            'po_imports' => "(SELECT document_id FROM purchase_orders WHERE id = $row.purchase_order_id)",
            'physical_counts' => "$row.document_id",
            'physical_count_items' => "(SELECT document_id FROM physical_counts WHERE id = $row.physical_count_id)",
            'property_physical_count_items' => "(SELECT document_id FROM physical_counts WHERE id = $row.physical_count_id)",
            'property_document_items' => "$row.document_id",
            'property_reconciliations' => "$row.document_id",
            'property_transfers' => "$row.document_id",
            'disposals' => "$row.document_id",
            'disposal_items' => "(SELECT document_id FROM disposals WHERE id = $row.disposal_id)",
        ];
    }

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (['stock_movements', 'stock_allocations', 'property_assignments'] as $table) {
            foreach (['UPDATE', 'DELETE'] as $operation) {
                $name = 'guard_'.$table.'_'.strtolower($operation);
                DB::unprepared("CREATE TRIGGER `$name` BEFORE $operation ON `$table` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Append-only records cannot be changed'");
            }
        }
        foreach (['UPDATE', 'DELETE'] as $operation) {
            $name = 'guard_documents_'.strtolower($operation);
            DB::unprepared("CREATE TRIGGER `$name` BEFORE $operation ON `documents` FOR EACH ROW BEGIN IF OLD.posted_at IS NOT NULL OR OLD.status = 'posted' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Posted documents cannot be changed'; END IF; END");
        }
        foreach ($this->documentExpressions('OLD') as $table => $oldDocument) {
            foreach (['UPDATE', 'DELETE'] as $operation) {
                $name = 'guard_'.$table.'_'.strtolower($operation);
                $condition = "EXISTS (SELECT 1 FROM documents WHERE id = $oldDocument AND (posted_at IS NOT NULL OR status = 'posted'))";
                if ($operation === 'UPDATE') {
                    $newDocument = $this->documentExpressions('NEW')[$table];
                    $condition .= " OR EXISTS (SELECT 1 FROM documents WHERE id = $newDocument AND (posted_at IS NOT NULL OR status = 'posted'))";
                }
                DB::unprepared("CREATE TRIGGER `$name` BEFORE $operation ON `$table` FOR EACH ROW BEGIN IF $condition THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Posted document records cannot be changed'; END IF; END");
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        foreach (array_merge(['stock_movements', 'stock_allocations', 'property_assignments', 'documents'], array_keys($this->documentExpressions('OLD'))) as $table) {
            foreach (['update', 'delete'] as $operation) {
                DB::unprepared('DROP TRIGGER IF EXISTS `guard_'.$table.'_'.$operation.'`');
            }
        }
    }
};
