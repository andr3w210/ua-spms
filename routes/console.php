<?php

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
