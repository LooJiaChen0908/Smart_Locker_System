<?php

namespace Tests\Feature;

use App\Events\LockerReleased;
use App\Events\ParcelPickupCompleted;
use App\Events\ParcelPickupFailed;
use App\Mail\ParcelPickupMail;
use App\Models\Locker;
use App\Models\LockerAssignment;
use App\Models\Parcel;
use App\Models\User;
use App\Services\LockerService;
use App\Services\ParcelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ParcelPickupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['portal.otp_secret' => bin2hex(random_bytes(32))]);
        Mail::fake();
    }

    public function test_pickup_redirect_route_points_to_verify(): void
    {
        $this->get('/pickup')->assertRedirect('/verify');
    }

    public function test_normal_pickup_consumes_otp_marks_collected_releases_locker_and_allows_reuse(): void
    {
        $this->withoutVite();
        Event::fake([LockerReleased::class, ParcelPickupCompleted::class]);

        [$admin, $parcel, $locker, $otp, $code] = $this->readyParcelWithLocker('PICK-001', 'L-P01');

        // Customer dashboard displays read-only locker code while parcel is ready_for_pickup
        $customer = User::factory()->create(['role' => 'customer', 'email' => $parcel->recipient_email]);
        $this->actingAs($customer)
            ->get('/customer/dashboard')
            ->assertOk()
            ->assertViewHas('data.parcels', fn ($parcels) => $parcels->first()['locker_code'] === 'L-P01');
        auth()->logout();

        // Complete pickup via /verify
        $this->postJson('/verify', [
            'pickup_reference' => strtolower($parcel->pickup_reference),
            'otp' => $code,
        ])->assertOk()->assertExactJson(['redirect' => route('otp.success')]);

        // Parcel marked collected with timestamp, OTP consumed, locker released back to available
        $parcel->refresh();
        $locker->refresh();
        $otp->refresh();
        $assignment = LockerAssignment::query()->where('parcel_id', $parcel->id)->sole();

        $this->assertSame(Parcel::COLLECTED, $parcel->status);
        $this->assertNotNull($parcel->collected_at);
        $this->assertNotNull($otp->used_at);
        $this->assertSame(Locker::AVAILABLE, $locker->status);
        $this->assertSame(LockerAssignment::RELEASED, $assignment->status);
        $this->assertSame(LockerAssignment::REASON_COLLECTED, $assignment->release_reason);
        $this->assertNull($assignment->active_locker_id);
        $this->assertNull($assignment->active_parcel_id);
        $this->assertNotNull($assignment->released_at);

        Event::assertDispatched(LockerReleased::class, fn (LockerReleased $e) => $e->locker->id === $locker->id && $e->reason === LockerAssignment::REASON_COLLECTED);
        Event::assertDispatched(ParcelPickupCompleted::class, fn (ParcelPickupCompleted $e) => $e->parcel->id === $parcel->id && $e->locker?->id === $locker->id);

        // The receipt can be refreshed without replaying the pickup.
        $this->get('/verify/success')
            ->assertOk()
            ->assertViewHas('page', 'verified')
            ->assertViewHas('data.confirmation.locker_code', 'L-P01')
            ->assertViewHas('data.confirmation.tracking_number', 'PICK-001');

        $this->get('/verify/success')->assertOk()->assertViewHas('data.confirmation.locker_code', 'L-P01');
        $this->travel(5)->minutes();
        $this->get('/verify/success')->assertRedirect('/verify');

        // Released locker can immediately be reused for another parcel
        $parcel2 = app(ParcelService::class)->register([
            'tracking_number' => 'PICK-002',
            'recipient_name' => 'Second Recipient',
            'recipient_email' => 'second@example.test',
        ], $admin);

        app(LockerService::class)->assignToParcel($parcel2, $locker, $admin);
        $this->assertSame(Locker::OCCUPIED, $locker->fresh()->status);
        $this->assertSame($parcel2->id, $locker->activeAssignment()->value('parcel_id'));
    }

    public function test_duplicate_pickup_is_blocked_and_does_not_release_reassigned_locker(): void
    {
        Event::fake([ParcelPickupFailed::class]);

        [$admin, $parcel1, $locker, $otp, $code] = $this->readyParcelWithLocker('DUP-PICK-1', 'L-P02');

        $payload = [
            'pickup_reference' => $parcel1->pickup_reference,
            'otp' => $code,
        ];

        $this->postJson('/verify', $payload)->assertOk();
        $firstCollectedAt = $parcel1->fresh()->collected_at;

        // Reassign the freed locker to a second parcel
        $parcel2 = app(ParcelService::class)->register([
            'tracking_number' => 'DUP-PICK-2',
            'recipient_name' => 'Another Recipient',
            'recipient_email' => 'another@example.test',
        ], $admin);
        app(LockerService::class)->assignToParcel($parcel2, $locker, $admin);

        // Replay the first pickup request
        $replay = $this->postJson('/verify', $payload)->assertUnprocessable();

        // Parcel 1 collected_at unchanged; Parcel 2's locker remains occupied
        $this->assertTrue($firstCollectedAt->equalTo($parcel1->fresh()->collected_at));
        $this->assertSame(Locker::OCCUPIED, $locker->fresh()->status);
        $this->assertSame($parcel2->id, $locker->activeAssignment()->value('parcel_id'));

        Event::assertDispatched(ParcelPickupFailed::class, function (ParcelPickupFailed $event) use ($parcel1, $code) {
            return $event->parcelId === $parcel1->id
                && $event->reason === 'already_collected'
                && ! str_contains($event->maskedReference, substr($parcel1->pickup_reference, 4, 24))
                && $event->referenceHash === hash('sha256', $parcel1->pickup_reference)
                && ! property_exists($event, 'otp')
                && $event->maskedReference !== $code;
        });

        // Generic anti-enumeration response matches unknown reference response
        $unknown = $this->postJson('/verify', [
            'pickup_reference' => str_repeat('A', 32),
            'otp' => $code,
        ])->assertUnprocessable();
        $unknown->assertExactJson($replay->json());
    }

    public function test_failed_otp_attempts_persist_locker_stays_occupied_and_anti_enumeration_holds(): void
    {
        Event::fake([ParcelPickupFailed::class]);

        [$admin, $parcel, $locker, $otp, $code] = $this->readyParcelWithLocker('FAIL-PICK-1', 'L-P03');
        $wrongCode = $code === '000000' ? '000001' : '000000';

        $failedAttempt = $this->postJson('/verify', [
            'pickup_reference' => $parcel->pickup_reference,
            'otp' => $wrongCode,
        ])->assertUnprocessable();

        $this->assertSame(1, $otp->fresh()->attempts);
        $this->assertSame(Parcel::READY, $parcel->fresh()->status);
        $this->assertSame(Locker::OCCUPIED, $locker->fresh()->status);

        // Pending parcel and cancelled parcel return the exact same 422 JSON payload
        $pendingParcel = app(ParcelService::class)->register([
            'tracking_number' => 'PEND-001',
            'recipient_name' => 'Pending User',
            'recipient_email' => 'pending@example.test',
        ], $admin);

        $pendingResponse = $this->postJson('/verify', [
            'pickup_reference' => $pendingParcel->pickup_reference,
            'otp' => $code,
        ])->assertUnprocessable();
        $pendingResponse->assertExactJson($failedAttempt->json());

        // Exhaust remaining 4 attempts -> 6th attempt with correct code still rejected & locker stays occupied
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/verify', [
                'pickup_reference' => $parcel->pickup_reference,
                'otp' => $wrongCode,
            ])->assertUnprocessable();
        }

        $this->assertSame(5, $otp->fresh()->attempts);
        $this->postJson('/verify', [
            'pickup_reference' => $parcel->pickup_reference,
            'otp' => $code,
        ])->assertUnprocessable();

        $this->assertSame(Parcel::READY, $parcel->fresh()->status);
        $this->assertSame(Locker::OCCUPIED, $locker->fresh()->status);
        $this->assertNull($otp->fresh()->used_at);
    }

    private function readyParcelWithLocker(string $tracking, string $lockerCode): array
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $locker = app(LockerService::class)->create([
            'code' => $lockerCode,
            'location' => 'Lobby North - Zone A',
            'size' => Locker::MEDIUM,
        ]);
        $parcel = app(ParcelService::class)->register([
            'tracking_number' => $tracking,
            'recipient_name' => 'Pickup Recipient',
            'recipient_email' => 'pickup@example.test',
        ], $admin);

        app(ParcelService::class)->ready($parcel, $locker->id, $admin);
        $codeMail = Mail::sent(ParcelPickupMail::class)->last(fn ($mail) => $mail->content()->with['code'] !== null);

        return [$admin, $parcel->refresh(), $locker->refresh(), $parcel->otps()->sole(), $codeMail->content()->with['code']];
    }
}
