<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('disposal_items', function (Blueprint $table): void {
            $table->decimal('carrying_amount', 18, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('disposal_items', function (Blueprint $table): void {
            $table->dropColumn('carrying_amount');
        });
    }
};
