<?php

use App\Models\PropertyRecord;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_records', function (Blueprint $table): void {
            $table->foreignId('depreciation_activated_by_user_id')->nullable()->constrained('users');
        });
        DB::table('property_records')->whereNotNull('available_for_use_date')->orderBy('id')->chunkById(100, function ($records): void {
            foreach ($records as $record) {
                $activities = DB::table('activity_log')->where('subject_type', PropertyRecord::class)
                    ->where('subject_id', $record->id)->where('event', 'updated')->orderBy('id')->get();
                $candidates = [];
                foreach ($activities as $activity) {
                    $properties = json_decode((string) $activity->properties, true, 512, JSON_THROW_ON_ERROR);
                    $attributes = $properties['attributes'] ?? [];
                    $old = $properties['old'] ?? [];
                    if (array_key_exists('available_for_use_date', $attributes)
                        && $attributes['available_for_use_date'] !== null
                        && substr((string) $attributes['available_for_use_date'], 0, 10) === $record->available_for_use_date
                        && ($old['available_for_use_date'] ?? null) === null) {
                        $candidates[] = $activity->causer_type === User::class && $activity->causer_id !== null
                            && DB::table('users')->where('id', $activity->causer_id)->exists()
                            ? (int) $activity->causer_id : null;
                    }
                }
                if (count($candidates) === 1 && $candidates[0] !== null) {
                    DB::table('property_records')->where('id', $record->id)
                        ->update(['depreciation_activated_by_user_id' => $candidates[0]]);
                }
            }
        });
    }

    public function down(): void
    {
        if (DB::table('property_records')->whereNotNull('depreciation_activated_by_user_id')->exists()) {
            throw new RuntimeException('Recorded depreciation activation history prevents rolling back this migration.');
        }
        Schema::table('property_records', fn (Blueprint $table) => $table->dropConstrainedForeignId('depreciation_activated_by_user_id'));
    }
};
