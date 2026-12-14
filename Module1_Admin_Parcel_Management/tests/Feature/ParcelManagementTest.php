<?php

namespace Tests\Feature;

use App\Models\Parcel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ParcelManagementTest extends TestCase
{
    use RefreshDatabase;

    // Test 1: Admin can access Parcel Management
    public function test_admin_can_access_parcel_management(): void
    {
        $admin = User::factory()->create();

        $admin->forceFill([
            'role' => 'admin',
        ])->save();

        $response = $this->actingAs($admin)
            ->get(route('admin.parcels.index'));

        $response->assertOk();
    }

    // Test 2: Admin can create a parcel
    public function test_admin_can_create_a_parcel(): void
    {
        $admin = User::factory()->create();

        $admin->forceFill([
            'role' => 'admin',
        ])->save();

        $customer = User::factory()->create();

        $customer->forceFill([
            'role' => 'customer',
        ])->save();

        $response = $this->actingAs($admin)
            ->post(route('admin.parcels.store'), [
                'user_id' => $customer->id,
                'tracking_number' => 'TEST001',
                'recipient_name' => 'Test Customer',
                'recipient_phone' => '0123456789',
                'locker_number' => 'L001',
                'status' => 'Pending',
            ]);

        $response->assertSessionHasNoErrors();

        $this->assertDatabaseHas('parcels', [
            'tracking_number' => 'TEST001',
            'recipient_name' => 'Test Customer',
            'user_id' => $customer->id,
        ]);
    }

    // Test 3: Duplicate tracking number is rejected
    public function test_duplicate_tracking_number_is_rejected(): void
    {
        $admin = User::factory()->create();

        $admin->forceFill([
            'role' => 'admin',
        ])->save();

        $customer = User::factory()->create();

        $customer->forceFill([
            'role' => 'customer',
        ])->save();

        Parcel::create([
            'user_id' => $customer->id,
            'tracking_number' => 'TEST002',
            'recipient_name' => 'Existing Customer',
            'recipient_phone' => '0123456789',
            'locker_number' => 'L002',
            'status' => 'Pending',
        ]);

        $response = $this->actingAs($admin)
            ->post(route('admin.parcels.store'), [
                'user_id' => $customer->id,
                'tracking_number' => 'TEST002',
                'recipient_name' => 'Another Customer',
                'recipient_phone' => '0111111111',
                'locker_number' => 'L003',
                'status' => 'Pending',
            ]);

        $response->assertSessionHasErrors('tracking_number');

        $this->assertDatabaseCount('parcels', 1);
    }
}
