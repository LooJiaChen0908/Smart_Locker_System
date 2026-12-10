<?php

use App\Services\OtpService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$reference, $code, $secret] = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
config(['portal.otp_secret' => $secret]);
DB::connection()->getPdo();

echo "ready\n";
flush();

$accepted = $app->make(OtpService::class)->verify($reference, $code);

echo 'result:'.(int) $accepted;
