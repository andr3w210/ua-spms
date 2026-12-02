<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('physical_counts', function (Blueprint $table): void {
            $table->foreignId('submitted_by_user_id')->nullable()->constrained('users');
        });
        Schema::table('property_physical_count_items', function (Blueprint $table): void {
            $table->string('status_at_count')->nullable();
        });
        Schema::create('ppe_count_surpluses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('physical_count_id')->constrained();
            $table->foreignId('item_id')->constrained();
            $table->foreignId('custodian_id')->constrained('employees');
            $table->date('acquisition_date');
            $table->decimal('valuation', 18, 2);
            $table->text('valuation_basis');
            $table->text('evidence');
            $table->foreignId('property_record_id')->nullable()->unique()->constrained();
            $table->timestamps();
        });
        if (DB::getDriverName() === 'mysql') {
            foreach (['UPDATE', 'DELETE'] as $operation) {
                $name = 'guard_ppe_count_surpluses_'.strtolower($operation);
                $condition = "EXISTS (SELECT 1 FROM physical_counts c JOIN documents d ON d.id = c.document_id WHERE c.id = OLD.physical_count_id AND (d.posted_at IS NOT NULL OR d.status = 'posted'))";
                if ($operation === 'UPDATE') {
                    $condition .= " OR EXISTS (SELECT 1 FROM physical_counts c JOIN documents d ON d.id = c.document_id WHERE c.id = NEW.physical_count_id AND (d.posted_at IS NOT NULL OR d.status = 'posted'))";
                }
                DB::unprepared("CREATE TRIGGER `$name` BEFORE $operation ON `ppe_count_surpluses` FOR EACH ROW BEGIN IF $condition THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Posted document records cannot be changed'; END IF; END");
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (['update', 'delete'] as $operation) {
                DB::unprepared('DROP TRIGGER IF EXISTS `guard_ppe_count_surpluses_'.$operation.'`');
            }
        }
        Schema::dropIfExists('ppe_count_surpluses');
        Schema::table('property_physical_count_items', function (Blueprint $table): void {
            $table->dropColumn('status_at_count');
        });
        Schema::table('physical_counts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('submitted_by_user_id');
        });
    }
};
