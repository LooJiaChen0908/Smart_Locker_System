<?php

namespace Tests\Feature;

use App\Mail\ParcelPickupMail;
use App\Models\Locker;
use App\Models\NotificationLog;
use App\Models\Parcel;
use App\Models\User;
use App\Services\ParcelService;
use Database\Seeders\LockerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PortalIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private Parcel $parcel;
    private User $admin;
    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['portal.otp_secret' => bin2hex(random_bytes(32))]);
        Mail::fake();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($this->admin);
        $this->parcel = app(ParcelService::class)->register([
            'tracking_number' => 'INTEGRATION-001',
            'recipient_name' => 'Example',
            'recipient_email' => 'recipient@example.test',
        ], $this->admin);
        $this->url = '/admin/parcels/'.$this->parcel->id;
    }

    private function ready(): string
    {
        $this->seed(LockerSeeder::class);
        $this->post($this->url.'/ready')->assertRedirect($this->url);
        $this->parcel->refresh();

        return Mail::sent(ParcelPickupMail::class)->last()->content()->with['code'];
    }

    public function test_missing_lockers_block_readiness_and_legacy_pickup(): void
    {
        $this->postJson($this->url.'/ready')->assertJsonValidationErrors('locker_id');
        $this->assertSame(Parcel::PENDING, $this->parcel->fresh()->status);
        Mail::assertNothingSent();
        $this->assertDatabaseCount('parcel_otps', 0);

        $code = $this->ready();
        // Model a legacy ready parcel without a current assignment.
        $this->parcel->activeLockerAssignment()->delete();
        $this->postJson('/verify', ['pickup_reference' => $this->parcel->pickup_reference, 'otp' => $code])
            ->assertUnprocessable();
        $this->assertNull($this->parcel->otps()->sole()->used_at);
        $this->assertSame(Parcel::READY, $this->parcel->fresh()->status);
    }

    public function test_failed_delivery_has_an_admin_only_rate_limited_recovery(): void
    {
        $this->seed(LockerSeeder::class);
        config(['mail.default' => 'log']);
        $this->post($this->url.'/ready')->assertSessionMissing('status');
        $this->get($this->url)->assertViewHas('data.deliveryFailed', true);
        $this->assertSame(2, $this->parcel->notificationLogs()->where('status', 'failed')->count());
        $initial = $this->parcel->otps()->sole();
        $this->actingAs(User::factory()->create(['role' => 'security_admin']))
            ->post($this->url.'/retry')->assertForbidden();
        $this->actingAs($this->admin)->post($this->url.'/retry')->assertSessionHasErrors('retry');
        $this->travel(61)->seconds();
        config(['mail.default' => 'array']);
        $this->post($this->url.'/retry')->assertSessionHas('status');
        $this->get($this->url)->assertViewHas('data.deliveryFailed', false);
        $this->assertNotNull($initial->fresh()->invalidated_at);
        $this->assertSame(1, Locker::where('status', Locker::OCCUPIED)->count());
        $mail = Mail::sent(ParcelPickupMail::class)->sole();
        $this->assertStringContainsString($this->parcel->pickup_reference, $mail->render());
        $this->assertStringContainsString('Lobby North', $mail->render());
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $mail->content()->with['code']);
        $this->travel(61)->seconds();
        $this->post($this->url.'/retry')->assertSessionHasErrors('retry');
        Mail::assertSentCount(1);
    }

    public function test_retry_and_public_resend_share_the_same_limit(): void
    {
        $this->ready();
        config(['mail.default' => 'log']);
        $this->parcel->notificationLogs()->where('type', NotificationLog::READY)->update(['status' => 'failed']);
        $this->get($this->url)->assertViewHas('data.deliveryFailed', true);
        for ($i = 0; $i < 3; $i++) {
            $this->travel(61)->seconds();
            $this->post($this->url.'/retry')->assertSessionMissing('status');
        }
        $this->travel(61)->seconds();
        $this->postJson('/verify/resend', ['pickup_reference' => $this->parcel->pickup_reference])->assertOk();
        $this->post($this->url.'/retry')->assertSessionHasErrors('retry');
        $this->assertSame(4, $this->parcel->otps()->count());
    }

    public function test_ready_tracking_number_is_locked_and_location_is_in_both_messages(): void
    {
        $this->ready();
        foreach (Mail::sent(ParcelPickupMail::class) as $mail) {
            $this->assertStringContainsString('Lobby North - Zone A', $mail->render());
            $this->assertStringNotContainsString('L-A01', $mail->render());
        }
        $this->putJson($this->url, [
            'tracking_number' => 'CHANGED',
            'recipient_name' => 'Example',
            'recipient_email' => 'recipient@example.test',
        ])->assertJsonValidationErrors('tracking_number');
        $this->assertSame('INTEGRATION-001', $this->parcel->fresh()->tracking_number);
        Mail::assertSentCount(2);
    }

    public function test_history_and_reference_are_scoped_and_receipt_can_be_closed(): void
    {
        $code = $this->ready();
        $reference = $this->parcel->pickup_reference;
        $link = '/verify?parcel='.$this->parcel->id;
        $this->get($link)->assertDontSee($reference);
        $other = User::factory()->create(['role' => 'customer']);
        $this->actingAs($other)->get($link)->assertDontSee($reference);
        $owner = User::factory()->create(['role' => 'customer', 'email' => $this->parcel->recipient_email]);
        $this->actingAs($owner)->get($link)->assertViewHas('data.reference', $reference);
        $this->postJson('/verify', ['pickup_reference' => $reference, 'otp' => $code])->assertOk();
        $this->get('/verify/success')->assertOk()->assertDontSee($reference);
        $this->post('/verify/dismiss')->assertRedirect('/verify');
        $this->get('/verify/success')->assertRedirect('/verify');
        $this->get('/customer/dashboard')->assertViewHas('data.parcels', fn ($items) => $items->sole()['locker_code'] === 'L-A01');
        $this->actingAs($other)->get('/customer/dashboard')->assertDontSee('L-A01');
        $this->actingAs($this->admin)->get($this->url)
            ->assertViewHas('data.previousAssignment', fn ($assignment) => $assignment->locker->code === 'L-A01' && $assignment->released_at);
    }
}
