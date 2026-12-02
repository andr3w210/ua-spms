<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_document_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained();
            $table->foreignId('property_record_id')->constrained();
            $table->timestamps();
            $table->unique(['document_id', 'property_record_id']);
        });
        Schema::create('property_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->unique()->constrained();
            $table->foreignId('iar_id')->constrained('iars');
            $table->text('reason');
            $table->timestamps();
        });
        Schema::create('property_physical_count_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('physical_count_id')->constrained();
            $table->foreignId('property_record_id')->constrained();
            $table->foreignId('property_assignment_id')->constrained();
            $table->boolean('found');
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->unique(['physical_count_id', 'property_record_id'], 'property_count_record_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_physical_count_items');
        Schema::dropIfExists('property_reconciliations');
        Schema::dropIfExists('property_document_items');
    }
};
