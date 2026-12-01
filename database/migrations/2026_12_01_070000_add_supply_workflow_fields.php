<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $existingReceipts = DB::table('iar_items')
            ->join('iars', 'iar_items.iar_id', '=', 'iars.id')
            ->join('documents', 'iars.document_id', '=', 'documents.id')
            ->whereNotNull('iar_items.purchase_order_item_id')
            ->where(function ($query) {
                $query->whereNotNull('documents.posted_at')->orWhere('documents.status', 'posted');
            })
            ->exists();
        if ($existingReceipts) {
            throw new RuntimeException('Existing posted PO receipts require reconciliation before adding received quantities.');
        }

        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->decimal('quantity_received', 18, 3)->default(0);
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->text('reversal_reason')->nullable();
        });
        Schema::table('stock_allocations', function (Blueprint $table) {
            $table->decimal('amount', 18, 2)->nullable();
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->decimal('amount', 18, 2)->nullable();
        });
        Schema::table('iar_items', function (Blueprint $table) {
            $table->decimal('received_before', 18, 3)->nullable();
        });
        Schema::table('physical_counts', function (Blueprint $table) {
            $table->foreignId('adjustment_document_id')->nullable()->constrained('documents');
        });
        Schema::table('physical_count_items', function (Blueprint $table) {
            $table->foreignId('last_movement_id')->nullable()->constrained('stock_movements');
            $table->decimal('adjustment_unit_cost', 18, 2)->nullable();
            $table->text('valuation_basis')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('iar_items', function (Blueprint $table) {
            $table->dropColumn('received_before');
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropColumn('amount');
        });
        Schema::table('physical_count_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('last_movement_id');
            $table->dropColumn(['adjustment_unit_cost', 'valuation_basis']);
        });
        Schema::table('physical_counts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('adjustment_document_id');
        });
        Schema::table('stock_allocations', function (Blueprint $table) {
            $table->dropColumn('amount');
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('reversal_reason');
        });
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropColumn('quantity_received');
        });
    }
};
