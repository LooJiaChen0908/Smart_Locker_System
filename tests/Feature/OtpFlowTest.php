<?php

namespace Tests\Feature;

use App\Mail\ParcelPickupMail;
use App\Models\NotificationLog;
use App\Models\Parcel;
use App\Models\User;
use App\Services\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

class OtpFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['portal.otp_secret' => bin2hex(random_bytes(32))]);
        $this->seed(\Database\Seeders\LockerSeeder::class);
        Mail::fake();
    }

    public function test_ready_email_and_secure_otp_storage(): void
    {
        [$parcel, $otp, $code] = $this->readyParcel();

        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $code);
        $this->assertSame(hash_hmac('sha256', $parcel->id.'|'.$otp->challenge_id.'|'.$code, hex2bin(config('portal.otp_secret'))), $otp->otp_hash);
        $this->assertArrayNotHasKey('otp_hash', $otp->toArray());
        $this->assertEquals(300, $otp->created_at->diffInSeconds($otp->expires_at));
        Mail::assertSentCount(2);
        Mail::assertSent(ParcelPickupMail::class, fn ($mail) => $mail->hasTo($parcel->recipient_email));
        $this->assertSame(2, $parcel->notificationLogs()->where('status', 'sent')->count());
        $this->assertDatabaseHas('notification_logs', ['parcel_otp_id' => $otp->id, 'type' => NotificationLog::INITIAL]);
    }

    public function test_correct_code_is_consumed_once_and_parcel_is_collected(): void
    {
        $this->withoutVite();
        [$parcel, $otp, $code] = $this->readyParcel();
        $payload = ['pickup_reference' => strtolower($parcel->pickup_reference), 'otp' => $code];

        $this->postJson('/verify', $payload)->assertOk()->assertExactJson(['redirect' => route('otp.success')]);
        $this->get('/verify/success')->assertOk();
        $this->assertNotNull($otp->fresh()->used_at);
        $this->assertSame(Parcel::COLLECTED, $parcel->fresh()->status);
        $this->postJson('/verify', $payload)->assertUnprocessable();
    }

    public function test_failed_attempts_persist_and_stop_the_sixth_attempt(): void
    {
        [$parcel, $otp, $code] = $this->readyParcel();
        $payload = ['pickup_reference' => $parcel->pickup_reference];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/verify', $payload + ['otp' => $this->wrongCode($code)])->assertUnprocessable();
        }

        $this->assertSame(5, $otp->fresh()->attempts);
        $this->postJson('/verify', $payload + ['otp' => $code])->assertUnprocessable();
        $this->assertNull($otp->fresh()->used_at);
    }

    public function test_expiration_and_unknown_reference_return_same_failure(): void
    {
        [$parcel, $otp, $code] = $this->readyParcel();
        $this->travel(5)->minutes();

        $expired = $this->postJson('/verify', ['pickup_reference' => $parcel->pickup_reference, 'otp' => $code]);
        $unknown = $this->postJson('/verify', ['pickup_reference' => str_repeat('F', 32), 'otp' => $code]);

        $expired->assertUnprocessable();
        $unknown->assertUnprocessable()->assertExactJson($expired->json());
        $this->assertSame(0, $otp->fresh()->attempts);
    }

    public function test_resend_cooldown_and_rolling_limit_survive_replacement(): void
    {
        [$parcel, $initial] = $this->readyParcel();
        $payload = ['pickup_reference' => $parcel->pickup_reference];

        $blocked = $this->postJson('/verify/resend', $payload)->assertOk();
        $this->assertSame(1, $parcel->otps()->count());

        $this->travel(59)->seconds();
        $this->postJson('/verify/resend', $payload)->assertExactJson($blocked->json());
        $this->assertSame(1, $parcel->otps()->count());
        $this->travel(1)->seconds();

        for ($issued = 1; $issued <= 3; $issued++) {
            $this->postJson('/verify/resend', $payload)->assertExactJson($blocked->json());
            $this->assertSame($issued + 1, $parcel->otps()->count());
            $this->travel(60)->seconds();
        }

        $this->assertNotNull($initial->fresh()->invalidated_at);
        $this->assertSame(3, $parcel->notificationLogs()->where('type', NotificationLog::REPLACEMENT)->count());
        $this->postJson('/verify/resend', $payload)->assertExactJson($blocked->json());
        $this->assertSame(4, $parcel->otps()->count());
        $this->postJson('/verify/resend', ['pickup_reference' => str_repeat('F', 32)])
            ->assertExactJson($blocked->json());
        $this->travel(15)->minutes();
        $this->postJson('/verify/resend', $payload)->assertOk();
        $this->assertSame(5, $parcel->otps()->count());
        Mail::assertSentCount(6);
        $this->assertSame(4, $parcel->notificationLogs()
            ->where('type', NotificationLog::REPLACEMENT)->where('status', NotificationLog::SENT)->count());
    }

    public function test_cancellation_and_email_change_invalidate_otps(): void
    {
        [$parcel, $initial, $code] = $this->readyParcel();
        $payload = [
            'tracking_number' => $parcel->tracking_number,
            'recipient_name' => $parcel->recipient_name,
            'recipient_email' => 'updated@example.test',
        ];

        $this->put('/admin/parcels/'.$parcel->id, $payload)->assertRedirect();
        $this->assertNotNull($initial->fresh()->invalidated_at);
        $updated = $parcel->fresh();
        $this->assertNotSame($updated->pickup_reference, $parcel->pickup_reference);
        Mail::assertSent(ParcelPickupMail::class, fn ($mail) => $mail->hasTo('updated@example.test'));
        $this->postJson('/verify', ['pickup_reference' => $parcel->pickup_reference, 'otp' => $code])->assertUnprocessable();

        $replacement = $parcel->otps()->latest('id')->firstOrFail();
        $this->post('/admin/parcels/'.$parcel->id.'/cancel')->assertRedirect();
        $this->assertNotNull($replacement->fresh()->invalidated_at);
        $this->travel(60)->seconds();
        $this->postJson('/verify/resend', ['pickup_reference' => $updated->pickup_reference])->assertOk();
        $this->assertSame(2, $parcel->otps()->count());
    }

    public function test_mail_failure_is_sanitized_and_does_not_undo_readiness(): void
    {
        Mail::shouldReceive('mailer')->twice()->andThrow(new RuntimeException('SMTP exception with sensitive details'));
        $parcel = $this->createParcel();
        $this->post('/admin/parcels/'.$parcel->id.'/ready')->assertRedirect();

        $this->assertSame(Parcel::READY, $parcel->fresh()->status);
        $this->assertSame(2, $parcel->notificationLogs()->where('status', 'failed')
            ->where('failure_reason', 'The mail transport could not deliver the notification.')->count());
    }

    public function test_otp_and_mail_are_discarded_when_transaction_rolls_back(): void
    {
        $parcel = $this->createParcel();
        DB::beginTransaction();

        try {
            $parcel = Parcel::query()->lockForUpdate()->findOrFail($parcel->id);
            $parcel->forceFill(['status' => Parcel::READY])->save();
            app(OtpService::class)->issueForLockedParcel($parcel, NotificationLog::INITIAL);
            Mail::assertNothingSent();
        } finally {
            DB::rollBack();
        }

        Mail::assertNothingSent();
        $this->assertSame(0, $parcel->otps()->count());
        $this->assertSame(0, $parcel->notificationLogs()->count());
    }

    private function readyParcel(): array
    {
        $parcel = $this->createParcel();
        $this->post('/admin/parcels/'.$parcel->id.'/ready')->assertRedirect();

        $codeMail = Mail::sent(ParcelPickupMail::class)->first(fn ($mail) => $mail->content()->with['code'] !== null);

        return [$parcel->refresh(), $parcel->otps()->sole(), $codeMail->content()->with['code']];
    }

    private function createParcel(): Parcel
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post('/admin/parcels', [
                'tracking_number' => 'DEMO-002',
                'recipient_name' => 'Sample Recipient',
                'recipient_email' => 'recipient@example.test',
            ])->assertRedirect();

        return Parcel::sole();
    }

    private function wrongCode(string $code): string
    {
        return $code === '000000' ? '000001' : '000000';
    }
}
