<?php

namespace Tests\Feature;

use App\Mail\ParcelPickupMail;
use App\Models\NotificationLog;
use App\Models\Parcel;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ConcurrentOtpVerificationTest extends TestCase
{
    public function test_two_concurrent_requests_can_only_consume_one_otp(): void
    {
        if (getenv('PARCEL_MYSQL_TEST') !== '1') {
            $this->markTestSkipped('Enable the integration test with PARCEL_MYSQL_TEST=1 and a dedicated MySQL database.');
        }

        $this->assertSame('mysql', DB::connection()->getDriverName());
        $this->assertMatchesRegularExpression('/\Aparcel_portal_test(?:_[a-z0-9]+)?\z/', DB::connection()->getDatabaseName());
        $this->artisan('migrate')->assertSuccessful();
        $secret = bin2hex(random_bytes(32));
        config(['portal.otp_secret' => $secret]);
        $mail = Mail::fake();

        $registrar = User::factory()->create(['role' => 'admin']);
        $parcel = new Parcel([
            'tracking_number' => 'RACE-'.bin2hex(random_bytes(8)),
            'recipient_name' => 'Test Recipient',
            'recipient_email' => 'pickup@example.test',
        ]);
        $parcel->forceFill([
            'registered_by' => $registrar->id,
            'pickup_reference' => strtoupper(bin2hex(random_bytes(16))),
            'status' => Parcel::READY,
            'ready_at' => now(),
        ])->save();

        $processes = [];

        try {
            DB::transaction(function () use ($parcel) {
                $locked = Parcel::query()->lockForUpdate()->findOrFail($parcel->id);
                app(OtpService::class)->issueForLockedParcel($locked, NotificationLog::INITIAL);
            });

            $code = $mail->sent(ParcelPickupMail::class)->sole()->content()->with['code'];

            DB::transaction(function () use ($parcel, $secret, $code, &$processes) {
                Parcel::query()->lockForUpdate()->findOrFail($parcel->id);

                for ($worker = 0; $worker < 2; $worker++) {
                    $process = new Process([PHP_BINARY, base_path('tests/Support/verify-otp-worker.php')], base_path(), [
                        'APP_ENV' => 'testing',
                        'DB_URL' => '',
                    ]);
                    $process->setInput(json_encode([$parcel->pickup_reference, $code, $secret], JSON_THROW_ON_ERROR));
                    $process->setTimeout(15);
                    $process->start();
                    $processes[] = $process;
                }

                foreach ($processes as $process) {
                    $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'ready')));
                }

                foreach ($processes as $process) {
                    $this->assertTrue($process->isRunning(), 'Both workers should be waiting for the parcel lock.');
                }
            });

            $results = [];

            foreach ($processes as $process) {
                $process->wait();
                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
                $this->assertMatchesRegularExpression('/result:[01]/', $process->getOutput());
                $results[] = str_contains($process->getOutput(), 'result:1');
            }

            $this->assertSame(1, count(array_filter($results)));
            $this->assertNotNull($parcel->otps()->sole()->used_at);
            $this->assertSame(Parcel::READY, $parcel->fresh()->status);
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }

            $parcel->notificationLogs()->delete();
            $parcel->otps()->delete();
            $parcel->delete();
            $registrar->delete();
        }
    }
}
