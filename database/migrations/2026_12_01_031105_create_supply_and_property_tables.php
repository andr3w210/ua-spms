<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campuses', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('address')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('offices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campus_id')->constrained();
            $table->string('name');
            $table->string('responsibility_center_code')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['campus_id', 'name']);
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained();
            $table->foreignId('user_id')->nullable()->unique()->constrained();
            $table->string('employee_number')->unique();
            $table->string('name');
            $table->string('position')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->index();
            $table->string('address')->nullable();
            $table->string('contact_details')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('funds', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('fund_cluster')->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('chart_of_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('abbreviation')->unique();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('type')->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('chart_of_account_id')->constrained('chart_of_accounts');
            $table->string('stock_number')->unique();
            $table->string('name')->index();
            $table->text('description')->nullable();
            $table->decimal('reorder_level', 18, 3)->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->string('type')->index();
            $table->string('document_number')->unique();
            $table->date('document_date')->index();
            $table->foreignId('fund_id')->constrained();
            $table->foreignId('office_id')->constrained();
            $table->string('entity_name');
            $table->string('fund_cluster');
            $table->string('responsibility_center_code');
            $table->string('status')->default('draft')->index();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('reverses_document_id')->nullable()->constrained('documents');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('document_signatories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained();
            $table->foreignId('employee_id')->constrained();
            $table->string('role');
            $table->string('name');
            $table->string('position')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();
            $table->unique(['document_id', 'role']);
        });

        Schema::create('iars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->unique()->constrained();
            $table->foreignId('supplier_id')->constrained();
            $table->string('purchase_order_number')->nullable();
            $table->date('purchase_order_date')->nullable();
            $table->string('invoice_number')->nullable();
            $table->date('invoice_date')->nullable();
            $table->timestamps();
        });

        Schema::create('iar_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('iar_id')->constrained('iars');
            $table->foreignId('item_id')->constrained();
            $table->decimal('quantity', 18, 3);
            $table->decimal('unit_cost', 18, 2);
            $table->timestamps();
        });

        Schema::create('ris', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->unique()->constrained();
            $table->text('purpose')->nullable();
            $table->timestamps();
        });

        Schema::create('ris_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ris_id')->constrained('ris');
            $table->foreignId('item_id')->constrained();
            $table->decimal('quantity_requested', 18, 3);
            $table->decimal('quantity_issued', 18, 3)->default(0);
            $table->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained();
            $table->foreignId('item_id')->constrained();
            $table->foreignId('fund_id')->constrained();
            $table->decimal('quantity', 18, 3);
            $table->decimal('unit_cost', 18, 2)->nullable();
            $table->date('movement_date')->index();
            $table->foreignId('reverses_movement_id')->nullable()->constrained('stock_movements');
            $table->timestamps();
            $table->index(['item_id', 'fund_id', 'movement_date']);
        });

        Schema::create('property_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained();
            $table->foreignId('fund_id')->constrained();
            $table->foreignId('iar_item_id')->nullable()->constrained('iar_items');
            $table->string('property_number')->unique();
            $table->string('classification')->index();
            $table->date('acquisition_date');
            $table->decimal('acquisition_cost', 18, 2);
            $table->unsignedInteger('useful_life_months')->nullable();
            $table->decimal('residual_value', 18, 2)->nullable();
            $table->string('status')->default('draft')->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('property_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_record_id')->constrained();
            $table->foreignId('employee_id')->constrained();
            $table->foreignId('office_id')->constrained();
            $table->foreignId('document_id')->constrained();
            $table->date('assigned_at');
            $table->date('ended_at')->nullable();
            $table->timestamps();
            $table->index(['property_record_id', 'ended_at']);
        });

        Schema::create('property_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained();
            $table->foreignId('property_record_id')->constrained();
            $table->foreignId('from_employee_id')->constrained('employees');
            $table->foreignId('to_employee_id')->constrained('employees');
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->unique(['document_id', 'property_record_id']);
        });

        Schema::create('disposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->unique()->constrained();
            $table->string('approval_status')->default('draft')->index();
            $table->text('remarks')->nullable();
            $table->timestamps();
        });

        Schema::create('disposal_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('disposal_id')->constrained();
            $table->foreignId('property_record_id')->constrained();
            $table->string('condition');
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->unique(['disposal_id', 'property_record_id']);
        });

        Schema::create('physical_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->unique()->constrained();
            $table->date('count_date');
            $table->text('remarks')->nullable();
            $table->timestamps();
        });

        Schema::create('physical_count_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('physical_count_id')->constrained();
            $table->foreignId('item_id')->nullable()->constrained();
            $table->foreignId('property_record_id')->nullable()->constrained();
            $table->decimal('recorded_quantity', 18, 3);
            $table->decimal('counted_quantity', 18, 3);
            $table->text('remarks')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'settings', 'physical_count_items', 'physical_counts', 'disposal_items',
            'disposals', 'property_transfers', 'property_assignments', 'property_records',
            'stock_movements', 'ris_items', 'ris', 'iar_items', 'iars',
            'document_signatories', 'documents', 'items', 'categories', 'units',
            'chart_of_accounts', 'funds', 'suppliers', 'employees', 'offices', 'campuses',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
