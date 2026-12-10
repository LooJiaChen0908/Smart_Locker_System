<?php

namespace Tests\Feature;

use App\Models\Parcel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ParcelManagementTest extends TestCase
{
    use RefreshDatabase;

    private array $details = [
        'tracking_number' => 'DEMO-001',
        'recipient_name' => 'Sample Recipient',
        'recipient_email' => 'recipient@example.test',
        'recipient_phone' => null,
        'description' => 'Sample shipment',
    ];

    public function test_parcel_registration_validation_edit_and_cancel(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post('/admin/parcels', $this->details + ['status' => 'collected'])
            ->assertRedirect();

        $parcel = Parcel::sole();
        $this->assertSame($admin->id, $parcel->registered_by);
        $this->assertSame(Parcel::PENDING, $parcel->status);
        $this->assertMatchesRegularExpression('/^[A-F0-9]{32}$/', $parcel->pickup_reference);

        $this->postJson('/admin/parcels', $this->details)->assertJsonValidationErrors('tracking_number');
        $this->postJson('/admin/parcels', array_replace($this->details, ['recipient_email' => 'invalid']))
            ->assertJsonValidationErrors('recipient_email');

        $this->put('/admin/parcels/'.$parcel->id, array_replace($this->details, ['recipient_email' => 'new@example.test']))
            ->assertRedirect();
        $this->assertSame('new@example.test', $parcel->fresh()->recipient_email);
        $this->assertNotSame($parcel->pickup_reference, $parcel->fresh()->pickup_reference);

        $this->post('/admin/parcels/'.$parcel->id.'/cancel')->assertRedirect();
        $this->assertSame(Parcel::CANCELLED, $parcel->fresh()->status);
        $this->put('/admin/parcels/'.$parcel->id, $this->details)->assertForbidden();
    }

    public function test_parcel_routes_require_admin_role(): void
    {
        $this->post('/admin/parcels', $this->details)->assertRedirect('/login');

        $this->withoutVite()->actingAs(User::factory()->create(['role' => 'security_admin']));
        $this->get('/admin')->assertOk();
        $this->get('/admin/parcels')->assertForbidden();
        $this->post('/admin/parcels', $this->details)->assertForbidden();
        $this->get('/admin/notifications')->assertForbidden();
    }

    public function test_collected_parcel_cannot_be_edited_or_cancelled(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post('/admin/parcels', $this->details)->assertRedirect();
        $parcel = Parcel::sole();
        $parcel->forceFill(['status' => Parcel::COLLECTED])->save();

        $this->put('/admin/parcels/'.$parcel->id, $this->details)->assertForbidden();
        $this->post('/admin/parcels/'.$parcel->id.'/cancel')->assertForbidden();
    }
}
