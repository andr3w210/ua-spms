<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table): void {
            $table->unsignedInteger('useful_life_months')->nullable();
        });
        Schema::table('property_records', function (Blueprint $table): void {
            $table->date('available_for_use_date')->nullable();
        });
        Schema::table('depreciation_entries', function (Blueprint $table): void {
            $table->unsignedInteger('revision')->default(1);
            $table->index(['property_record_id', 'period'], 'depreciation_asset_period_idx');
        });
        Schema::table('depreciation_entries', function (Blueprint $table): void {
            $table->dropUnique(['property_record_id', 'period']);
            $table->unique(['property_record_id', 'period', 'revision'], 'depreciation_asset_period_revision_unique');
        });
        Schema::create('depreciation_reversals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('depreciation_entry_id')->unique()->constrained('depreciation_entries');
            $table->foreignId('document_id')->constrained();
            $table->decimal('amount', 18, 2);
            $table->timestamps();
        });
        if (DB::getDriverName() === 'mysql') {
            foreach (['depreciation_entries', 'depreciation_reversals'] as $table) {
                foreach (['UPDATE', 'DELETE'] as $operation) {
                    $name = 'guard_'.$table.'_'.strtolower($operation);
                    DB::unprepared("CREATE TRIGGER `$name` BEFORE $operation ON `$table` FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Depreciation records cannot be changed'");
                }
            }
        }
    }

    public function down(): void
    {
        if (DB::table('property_records')->whereNotNull('available_for_use_date')->exists()
            || DB::table('categories')->whereNotNull('useful_life_months')->exists()
            || DB::table('depreciation_reversals')->exists()
            || DB::table('depreciation_entries')->where('revision', '>', 1)->exists()) {
            throw new RuntimeException('Configured estimates, depreciation activation, reversal or repost history prevents rolling back this migration.');
        }
        if (DB::getDriverName() === 'mysql') {
            foreach (['depreciation_entries', 'depreciation_reversals'] as $table) {
                foreach (['update', 'delete'] as $operation) {
                    DB::unprepared('DROP TRIGGER IF EXISTS `guard_'.$table.'_'.$operation.'`');
                }
            }
        }
        Schema::dropIfExists('depreciation_reversals');
        Schema::table('depreciation_entries', function (Blueprint $table): void {
            $table->dropUnique('depreciation_asset_period_revision_unique');
            $table->unique(['property_record_id', 'period']);
            $table->dropIndex('depreciation_asset_period_idx');
            $table->dropColumn('revision');
        });
        Schema::table('property_records', function (Blueprint $table): void {
            $table->dropColumn('available_for_use_date');
        });
        Schema::table('categories', function (Blueprint $table): void {
            $table->dropColumn('useful_life_months');
        });
    }
};
