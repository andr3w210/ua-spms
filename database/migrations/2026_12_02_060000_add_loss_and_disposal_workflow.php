<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_assignments', function (Blueprint $table): void {
            $table->string('custody_state')->default('active');
        });
        Schema::table('disposals', function (Blueprint $table): void {
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users');
            $table->string('mode')->nullable();
            $table->text('mode_details')->nullable();
            $table->date('approved_on')->nullable();
        });
        Schema::table('disposal_items', function (Blueprint $table): void {
            $table->decimal('appraised_value', 18, 2)->nullable();
            $table->foreignId('property_assignment_id')->nullable()->constrained('property_assignments');
            $table->string('status_before')->nullable();
        });
        Schema::create('loss_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->unique()->constrained();
            $table->foreignId('property_record_id')->constrained();
            $table->foreignId('property_assignment_id')->constrained('property_assignments');
            $table->string('incident_type');
            $table->text('circumstances');
            $table->string('evidence_reference');
            $table->string('status_before');
            $table->date('approved_on')->nullable();
            $table->timestamps();
        });
        Schema::create('accountability_reliefs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->unique()->constrained();
            $table->foreignId('loss_report_id')->constrained();
            $table->string('authority_reference');
            $table->text('remarks')->nullable();
            $table->timestamps();
        });
        Schema::create('disposal_inspections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('disposal_id')->constrained();
            $table->foreignId('employee_id')->constrained();
            $table->text('findings');
            $table->timestamps();
            $table->unique(['disposal_id', 'employee_id']);
        });
        Schema::create('disposal_accounting_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained();
            $table->foreignId('disposal_item_id')->constrained();
            $table->date('disposal_date');
            $table->decimal('amount', 18, 2);
            $table->text('evidence');
            $table->timestamps();
            $table->unique(['document_id', 'disposal_item_id']);
        });
        Schema::create('disposal_finalizations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->unique()->constrained();
            $table->foreignId('disposal_id')->constrained();
            $table->date('disposal_date');
            $table->text('evidence');
            $table->timestamps();
        });
        Schema::create('disposal_finalization_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained();
            $table->foreignId('disposal_item_id')->constrained();
            $table->foreignId('accounting_entry_id')->nullable()->constrained('disposal_accounting_entries');
            $table->foreignId('reverses_item_id')->nullable()->constrained('disposal_finalization_items');
            $table->decimal('month_depreciation', 18, 2);
            $table->decimal('carrying_amount', 18, 2)->nullable();
            $table->timestamps();
            $table->unique(['document_id', 'disposal_item_id']);
        });
        Schema::create('waste_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained();
            $table->foreignId('item_id')->constrained();
            $table->decimal('quantity', 18, 3);
            $table->text('reason');
            $table->timestamps();
            $table->unique(['document_id', 'item_id']);
        });
        if (DB::getDriverName() === 'mysql') {
            foreach ([
                'loss_reports' => 'document_id',
                'accountability_reliefs' => 'document_id',
                'disposal_inspections' => null,
                'disposal_accounting_entries' => 'document_id',
                'disposal_finalizations' => 'document_id',
                'disposal_finalization_items' => 'document_id',
                'waste_items' => 'document_id',
            ] as $table => $column) {
                foreach (['UPDATE', 'DELETE'] as $operation) {
                    $old = $column ? "OLD.$column" : '(SELECT document_id FROM disposals WHERE id = OLD.disposal_id)';
                    $condition = "EXISTS (SELECT 1 FROM documents WHERE id = $old AND (posted_at IS NOT NULL OR status = 'posted'))";
                    if ($operation === 'UPDATE') {
                        $new = $column ? "NEW.$column" : '(SELECT document_id FROM disposals WHERE id = NEW.disposal_id)';
                        $condition .= " OR EXISTS (SELECT 1 FROM documents WHERE id = $new AND (posted_at IS NOT NULL OR status = 'posted'))";
                    }
                    $name = 'guard_'.$table.'_'.strtolower($operation);
                    DB::unprepared("CREATE TRIGGER `$name` BEFORE $operation ON `$table` FOR EACH ROW BEGIN IF $condition THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Posted document records cannot be changed'; END IF; END");
                }
            }
        }
    }

    public function down(): void
    {
        if (DB::table('loss_reports')->exists() || DB::table('accountability_reliefs')->exists()
            || DB::table('disposal_inspections')->exists() || DB::table('waste_items')->exists()
            || DB::table('disposal_accounting_entries')->exists() || DB::table('disposal_finalizations')->exists()
            || DB::table('disposal_finalization_items')->exists()
            || DB::table('property_assignments')->where('custody_state', '!=', 'active')->exists()
            || DB::table('disposals')->whereNotNull('reviewed_by_user_id')->orWhereNotNull('mode')->exists()
            || DB::table('disposal_items')->whereNotNull('appraised_value')->exists()) {
            throw new RuntimeException('Stage 7 records prevent rolling back this migration.');
        }
        if (DB::getDriverName() === 'mysql') {
            foreach (['loss_reports', 'accountability_reliefs', 'disposal_inspections', 'disposal_accounting_entries', 'disposal_finalizations', 'disposal_finalization_items', 'waste_items'] as $table) {
                foreach (['update', 'delete'] as $operation) {
                    DB::unprepared('DROP TRIGGER IF EXISTS `guard_'.$table.'_'.$operation.'`');
                }
            }
        }
        Schema::dropIfExists('waste_items');
        Schema::dropIfExists('disposal_finalization_items');
        Schema::dropIfExists('disposal_finalizations');
        Schema::dropIfExists('disposal_accounting_entries');
        Schema::dropIfExists('disposal_inspections');
        Schema::dropIfExists('accountability_reliefs');
        Schema::dropIfExists('loss_reports');
        Schema::table('disposal_items', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('property_assignment_id');
            $table->dropColumn(['appraised_value', 'status_before']);
        });
        Schema::table('disposals', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reviewed_by_user_id');
            $table->dropColumn(['mode', 'mode_details', 'approved_on']);
        });
        Schema::table('property_assignments', fn (Blueprint $table) => $table->dropColumn('custody_state'));
    }
};
