<?php

namespace Tests\Feature;

use App\Models\Locker;
use App\Models\Parcel;
use App\Models\User;
use App\Services\LockerService;
use App\Services\ParcelService;
use Database\Seeders\LockerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LockerManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_locker_routes_enforce_admin_rbac(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $locker = app(LockerService::class)->create([
            'code' => 'L-R01',
            'location' => 'Lobby North - Zone A',
            'size' => Locker::SMALL,
        ]);
        $parcel = app(ParcelService::class)->register([
            'tracking_number' => 'RBAC-001',
            'recipient_name' => 'Test Recipient',
            'recipient_email' => 'recipient@example.test',
        ], $admin);

        // Guest redirected to login
        $this->get('/admin/lockers')->assertRedirect('/login');
        $this->post('/admin/lockers', [
            'code' => 'L-G01',
            'location' => 'Zone A',
            'size' => Locker::MEDIUM,
        ])->assertRedirect('/login');
        $this->patch('/admin/lockers/'.$locker->id.'/status', ['status' => Locker::MAINTENANCE])->assertRedirect('/login');
        $this->post('/admin/parcels/'.$parcel->id.'/assign-locker', ['locker_id' => $locker->id])->assertRedirect('/login');

        // security_admin, customer, and roleless user are all denied with 403
        foreach (['security_admin', 'customer', null] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user);

            $this->get('/admin/lockers')->assertForbidden();
            $this->post('/admin/lockers', [
                'code' => 'L-DENY',
                'location' => 'Zone A',
                'size' => Locker::MEDIUM,
            ])->assertForbidden();
            $this->patch('/admin/lockers/'.$locker->id.'/status', ['status' => Locker::MAINTENANCE])->assertForbidden();
            $this->post('/admin/parcels/'.$parcel->id.'/assign-locker', ['locker_id' => $locker->id])->assertForbidden();
        }
    }

    public function test_admin_can_list_filter_create_and_toggle_locker_status(): void
    {
        $this->withoutVite();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $this->post('/admin/lockers', [
            'code' => 'l-x01',
            'location' => 'East Wing',
            'size' => Locker::LARGE,
            'notes' => 'Near main desk',
        ])->assertRedirect('/admin/lockers');

        $locker = Locker::sole();
        $this->assertSame('L-X01', $locker->code);
        $this->assertSame(Locker::AVAILABLE, $locker->status);

        // Duplicate locker code is rejected cleanly
        $this->postJson('/admin/lockers', [
            'code' => 'L-X01',
            'location' => 'East Wing',
            'size' => Locker::LARGE,
        ])->assertJsonValidationErrors('code');

        // Toggle available -> maintenance -> available
        $this->patch('/admin/lockers/'.$locker->id.'/status', [
            'status' => Locker::MAINTENANCE,
        ])->assertRedirect('/admin/lockers');
        $this->assertSame(Locker::MAINTENANCE, $locker->fresh()->status);

        $this->get('/admin/lockers?q=L-X01&status=maintenance')
            ->assertOk()
            ->assertViewHas('page', 'lockers')
            ->assertViewHas('data.lockers', fn ($rows) => $rows->count() === 1);

        $this->get('/admin/lockers?status=available')
            ->assertOk()
            ->assertViewHas('data.lockers', fn ($rows) => $rows->count() === 0);

        $this->patch('/admin/lockers/'.$locker->id.'/status', [
            'status' => Locker::AVAILABLE,
        ])->assertRedirect('/admin/lockers');
        $this->assertSame(Locker::AVAILABLE, $locker->fresh()->status);
    }

    public function test_occupied_locker_cannot_be_manually_switched_and_unassigned_cannot_be_marked_occupied(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $locker = app(LockerService::class)->create([
            'code' => 'L-OCC1',
            'location' => 'Zone B',
            'size' => Locker::MEDIUM,
        ]);
        $parcel = app(ParcelService::class)->register([
            'tracking_number' => 'LOCK-GUARD-1',
            'recipient_name' => 'Recipient',
            'recipient_email' => 'recipient@example.test',
        ], $admin);

        $this->actingAs($admin);

        // Cannot manually set an available locker to occupied without assigning a parcel
        $this->patchJson('/admin/lockers/'.$locker->id.'/status', [
            'status' => Locker::OCCUPIED,
        ])->assertJsonValidationErrors('status');
        $this->assertSame(Locker::AVAILABLE, $locker->fresh()->status);

        // Assign parcel so locker becomes occupied
        $this->post('/admin/parcels/'.$parcel->id.'/assign-locker', [
            'locker_id' => $locker->id,
        ])->assertRedirect('/admin/parcels/'.$parcel->id);
        $this->assertSame(Locker::OCCUPIED, $locker->fresh()->status);

        // Strictly block changing occupied locker to available or maintenance
        $this->patchJson('/admin/lockers/'.$locker->id.'/status', [
            'status' => Locker::AVAILABLE,
        ])->assertJsonValidationErrors('status');
        $this->patchJson('/admin/lockers/'.$locker->id.'/status', [
            'status' => Locker::MAINTENANCE,
        ])->assertJsonValidationErrors('status');
        $this->assertSame(Locker::OCCUPIED, $locker->fresh()->status);
    }

    public function test_locker_seeder_is_idempotent_and_creates_15_virtual_lockers(): void
    {
        $this->seed(LockerSeeder::class);
        $this->assertSame(15, Locker::query()->count());

        $locker = Locker::query()->where('code', 'L-A01')->firstOrFail();
        $locker->forceFill(['status' => Locker::MAINTENANCE])->save();

        // Re-seeding does not duplicate rows or clobber existing statuses
        $this->seed(LockerSeeder::class);
        $this->assertSame(15, Locker::query()->count());
        $this->assertSame(Locker::MAINTENANCE, $locker->fresh()->status);
    }
}
