<?php

use App\Models\Setting;
use App\Models\User;
use App\Services\DepreciationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('po:purge-previews', function () {
    $disk = Storage::disk('local');
    $failed = false;
    foreach ($disk->files('po-previews') as $path) {
        if ($disk->lastModified($path) < now()->subDay()->timestamp && ! $disk->delete($path)) {
            Log::error('Unable to remove an expired PO preview.', ['path' => $path]);
            $this->error("Unable to remove expired preview: {$path}");
            $failed = true;
        }
    }

    return $failed ? 1 : 0;
})->purpose('Remove PO preview uploads older than 24 hours');

Schedule::command('po:purge-previews')->daily();

Artisan::command('ppe:depreciate {period? : Period in YYYY-MM format} {--repost-reversed : Explicitly repost reversed periods}', function (DepreciationService $service) {
    $period = $this->argument('period') ?? CarbonImmutable::now('Asia/Manila')->subMonthNoOverflow()->format('Y-m');
    if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
        $this->error('Period must use YYYY-MM format.');

        return 1;
    }
    $actorId = Setting::where('key', 'depreciation_actor_user_id')->value('value');
    if (! is_string($actorId) || ! ctype_digit($actorId) || ! ($actor = User::find((int) $actorId))) {
        Log::error('Scheduled depreciation actor is not configured or no longer exists.');
        $this->error('Configure a valid scheduled depreciation actor in Settings.');

        return 1;
    }
    $result = $service->postThrough(CarbonImmutable::createFromFormat('!Y-m', $period, 'Asia/Manila'), $actor, (bool) $this->option('repost-reversed'));
    $this->info("Posted {$result['posted']} depreciation entries.");
    if ($result['not_activated'] > 0) {
        $this->warn("{$result['not_activated']} PPE assets have no available-for-use date and were not depreciated.");
    }
    if ($result['blocked'] !== []) {
        $this->error('Reversed periods require an explicit repost: '.implode(', ', $result['blocked']));
        Log::warning('Depreciation stopped for assets with reversed periods.', ['periods' => $result['blocked']]);

        return 1;
    }

    return 0;
})->purpose('Post monthly PPE depreciation through the requested period');

Schedule::command('ppe:depreciate')->monthlyOn(1, '01:00')->timezone('Asia/Manila')->withoutOverlapping();
