<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classification_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained();
            $table->foreignId('chart_of_account_id')->constrained('chart_of_accounts');
            $table->string('classification');
            $table->timestamps();
            $table->unique(['category_id', 'chart_of_account_id']);
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('po_number')->unique();
            $table->date('po_date');
            $table->foreignId('document_id')->unique()->constrained();
            $table->foreignId('supplier_id')->constrained();
            $table->foreignId('fund_id')->constrained();
            $table->foreignId('created_by')->constrained('users');
            $table->string('mode_of_procurement');
            $table->date('delivery_date')->nullable();
            $table->string('delivery_place')->nullable();
            $table->string('status')->default('imported')->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('po_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->unique()->constrained();
            $table->foreignId('imported_by')->constrained('users');
            $table->string('original_name');
            $table->string('stored_path');
            $table->char('sha256', 64)->unique();
            $table->timestamps();
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained();
            $table->unsignedInteger('line_number');
            $table->foreignId('item_id')->nullable()->constrained();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('category_id')->constrained();
            $table->foreignId('chart_of_account_id')->constrained('chart_of_accounts');
            $table->text('description');
            $table->decimal('quantity', 18, 3);
            $table->decimal('unit_cost', 18, 2);
            $table->decimal('total', 18, 2);
            $table->string('classification');
            $table->boolean('classification_overridden')->default(false);
            $table->timestamps();
            $table->unique(['purchase_order_id', 'line_number']);
        });

        Schema::table('iars', function (Blueprint $table) {
            $table->foreignId('purchase_order_id')->nullable()->constrained();
        });
        Schema::table('iar_items', function (Blueprint $table) {
            $table->foreignId('purchase_order_item_id')->nullable()->constrained();
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('iar_item_id')->nullable()->constrained('iar_items');
            $table->foreignId('ris_item_id')->nullable()->constrained('ris_items');
            $table->softDeletes();
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->softDeletes();
        });

        Schema::create('stock_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('receipt_movement_id')->constrained('stock_movements');
            $table->foreignId('issue_movement_id')->constrained('stock_movements');
            $table->decimal('quantity', 18, 3);
            $table->timestamps();
            $table->unique(['receipt_movement_id', 'issue_movement_id']);
        });

        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('document_type');
            $table->string('period');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['document_type', 'period']);
        });

        Schema::create('property_number_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('property_type');
            $table->unsignedSmallInteger('year');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['property_type', 'year']);
        });

        Schema::create('depreciation_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_record_id')->constrained();
            $table->foreignId('document_id')->constrained();
            $table->date('period');
            $table->decimal('amount', 18, 2);
            $table->timestamps();
            $table->unique(['property_record_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('depreciation_entries');
        Schema::dropIfExists('property_number_sequences');
        Schema::dropIfExists('document_sequences');
        Schema::dropIfExists('stock_allocations');
        Schema::table('documents', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('iar_item_id');
            $table->dropConstrainedForeignId('ris_item_id');
            $table->dropSoftDeletes();
        });
        Schema::table('iar_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('purchase_order_item_id');
        });
        Schema::table('iars', function (Blueprint $table) {
            $table->dropConstrainedForeignId('purchase_order_id');
        });
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('po_imports');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('classification_mappings');
    }
};
