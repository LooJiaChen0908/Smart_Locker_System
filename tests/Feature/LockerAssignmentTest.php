<?php

namespace Tests\Feature;

use App\Events\LockerAssigned;
use App\Events\LockerReleased;
use App\Models\Locker;
use App\Models\LockerAssignment;
use App\Models\Parcel;
use App\Models\User;
use App\Services\LockerService;
use App\Services\ParcelService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class LockerAssignmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['portal.otp_secret' => bin2hex(random_bytes(32))]);
        Mail::fake();
    }

    public function test_admin_can_assign_available_locker_and_duplicates_are_prevented(): void
    {
        Event::fake([LockerAssigned::class]);

        $admin = User::factory()->create(['role' => 'admin']);
        $locker1 = app(LockerService::class)->create(['code' => 'L-A01', 'location' => 'Zone A', 'size' => Locker::SMALL]);
        $locker2 = app(LockerService::class)->create(['code' => 'L-A02', 'location' => 'Zone A', 'size' => Locker::SMALL]);
        $maintenanceLocker = app(LockerService::class)->create(['code' => 'L-M01', 'location' => 'Zone M', 'size' => Locker::SMALL]);
        app(LockerService::class)->updateStatus($maintenanceLocker, Locker::MAINTENANCE);

        $parcel1 = $this->registerParcel($admin, 'DUP-001');
        $parcel2 = $this->registerParcel($admin, 'DUP-002');

        $this->actingAs($admin);

        // Cannot assign a maintenance locker
        $this->postJson('/admin/parcels/'.$parcel1->id.'/assign-locker', [
            'locker_id' => $maintenanceLocker->id,
        ])->assertJsonValidationErrors('locker_id');

        // Assign locker1 to parcel1
        $this->post('/admin/parcels/'.$parcel1->id.'/assign-locker', [
            'locker_id' => $locker1->id,
        ])->assertRedirect('/admin/parcels/'.$parcel1->id);

        $this->assertSame(Locker::OCCUPIED, $locker1->fresh()->status);
        $this->assertDatabaseHas('locker_assignments', [
            'locker_id' => $locker1->id,
            'parcel_id' => $parcel1->id,
            'status' => LockerAssignment::ACTIVE,
            'active_locker_id' => $locker1->id,
            'active_parcel_id' => $parcel1->id,
        ]);
        Event::assertDispatched(LockerAssigned::class, fn (LockerAssigned $e) => $e->locker->id === $locker1->id && $e->parcel->id === $parcel1->id);

        // Duplicate locker assignment (same occupied locker to parcel2) is rejected
        $this->postJson('/admin/parcels/'.$parcel2->id.'/assign-locker', [
            'locker_id' => $locker1->id,
        ])->assertJsonValidationErrors('locker_id');

        // Duplicate parcel assignment (second locker to parcel1) is rejected
        $this->postJson('/admin/parcels/'.$parcel1->id.'/assign-locker', [
            'locker_id' => $locker2->id,
        ])->assertJsonValidationErrors('locker_id');
        $this->assertSame(Locker::AVAILABLE, $locker2->fresh()->status);
    }

    public function test_database_unique_active_columns_block_duplicate_active_assignments(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $locker = app(LockerService::class)->create(['code' => 'L-DB01', 'location' => 'Zone A', 'size' => Locker::MEDIUM]);
        $parcel1 = $this->registerParcel($admin, 'DB-001');
        $parcel2 = $this->registerParcel($admin, 'DB-002');

        app(LockerService::class)->assignToParcel($parcel1, $locker, $admin);

        $this->expectException(UniqueConstraintViolationException::class);

        $duplicate = new LockerAssignment;
        $duplicate->forceFill([
            'locker_id' => $locker->id,
            'parcel_id' => $parcel2->id,
            'assigned_by' => $admin->id,
            'status' => LockerAssignment::ACTIVE,
            'active_locker_id' => $locker->id,
            'active_parcel_id' => $parcel2->id,
            'assigned_at' => now(),
        ])->save();
    }

    public function test_ready_auto_assigns_locker_and_cancel_releases_it_for_reuse(): void
    {
        Event::fake([LockerAssigned::class, LockerReleased::class]);

        $admin = User::factory()->create(['role' => 'admin']);
        $locker = app(LockerService::class)->create(['code' => 'L-AUTO1', 'location' => 'Zone B', 'size' => Locker::MEDIUM]);
        $parcel1 = $this->registerParcel($admin, 'READY-001');
        $parcel2 = $this->registerParcel($admin, 'READY-002');

        $this->actingAs($admin);

        // Marking parcel1 ready auto-assigns the available locker
        $this->post('/admin/parcels/'.$parcel1->id.'/ready')->assertRedirect('/admin/parcels/'.$parcel1->id);
        $this->assertSame(Parcel::READY, $parcel1->fresh()->status);
        $this->assertSame(Locker::OCCUPIED, $locker->fresh()->status);
        $this->assertSame($locker->id, $parcel1->activeLockerAssignment()->value('locker_id'));

        // No lockers left -> marking parcel2 ready fails cleanly without leaving parcel2 ready
        $this->postJson('/admin/parcels/'.$parcel2->id.'/ready')->assertJsonValidationErrors('locker_id');
        $this->assertSame(Parcel::PENDING, $parcel2->fresh()->status);

        // Cancelling parcel1 releases the locker back to available and clears unique active columns
        $this->post('/admin/parcels/'.$parcel1->id.'/cancel')->assertRedirect('/admin/parcels/'.$parcel1->id);
        $this->assertSame(Parcel::CANCELLED, $parcel1->fresh()->status);
        $this->assertSame(Locker::AVAILABLE, $locker->fresh()->status);

        $assignment = LockerAssignment::query()->where('parcel_id', $parcel1->id)->sole();
        $this->assertSame(LockerAssignment::CANCELLED, $assignment->status);
        $this->assertSame(LockerAssignment::REASON_CANCELLED, $assignment->release_reason);
        $this->assertNull($assignment->active_locker_id);
        $this->assertNull($assignment->active_parcel_id);
        $this->assertNotNull($assignment->released_at);

        Event::assertDispatched(LockerReleased::class, fn (LockerReleased $e) => $e->reason === LockerAssignment::REASON_CANCELLED);

        // Released locker can now be assigned to parcel2
        $this->post('/admin/parcels/'.$parcel2->id.'/ready')->assertRedirect('/admin/parcels/'.$parcel2->id);
        $this->assertSame(Parcel::READY, $parcel2->fresh()->status);
        $this->assertSame(Locker::OCCUPIED, $locker->fresh()->status);
        $this->assertSame($locker->id, $parcel2->activeLockerAssignment()->value('locker_id'));
    }

    public function test_cancelled_or_collected_parcel_cannot_be_assigned_a_locker(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $locker = app(LockerService::class)->create(['code' => 'L-TERM1', 'location' => 'Zone C', 'size' => Locker::LARGE]);
        $parcel = $this->registerParcel($admin, 'TERM-001');
        $parcel->forceFill(['status' => Parcel::COLLECTED, 'collected_at' => now()])->save();

        $this->actingAs($admin)
            ->postJson('/admin/parcels/'.$parcel->id.'/assign-locker', ['locker_id' => $locker->id])
            ->assertForbidden();

        $this->assertSame(Locker::AVAILABLE, $locker->fresh()->status);
    }

    private function registerParcel(User $admin, string $tracking): Parcel
    {
        return app(ParcelService::class)->register([
            'tracking_number' => $tracking,
            'recipient_name' => 'Sample Recipient',
            'recipient_email' => 'recipient@example.test',
        ], $admin);
    }
}
