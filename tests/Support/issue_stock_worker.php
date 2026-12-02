<?php

use App\Models\Ris;
use App\Models\User;
use App\Services\RisService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'autoload.php';
$app = require dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'bootstrap'.DIRECTORY_SEPARATOR.'app.php';
$app->make(Kernel::class)->bootstrap();

if (! preg_match('/^ua_spms_test_[a-f0-9]{16}$/', (string) config('database.connections.mysql.database'))
    || config('database.default') !== 'mysql') {
    fwrite(STDERR, "Unsafe test database configuration.\n");
    exit(1);
}

$ris = Ris::findOrFail((int) $argv[1]);
$line = $ris->items()->firstOrFail();
fwrite(STDOUT, "READY\n");
fflush(STDOUT);
if (trim((string) fgets(STDIN)) !== 'GO') {
    exit(1);
}
try {
    app(RisService::class)->issue($ris, [$line->id => '1'], User::findOrFail((int) $argv[2]));
    fwrite(STDOUT, "ISSUED\n");
} catch (ValidationException $exception) {
    if (! array_key_exists('quantity', $exception->errors())) {
        fwrite(STDERR, "Unexpected validation error.\n");
        exit(1);
    }
    fwrite(STDOUT, "REJECTED\n");
}
