<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ParcelService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_publish_only_the_expected_portal_data(): void
    {
        $this->withoutVite();
        $this->get('/verify')->assertOk()->assertViewHas('page', 'verify');
        $this->get('/verify/success')->assertRedirect('/verify');

        $user = User::factory()->create(['role' => 'admin']);
        $parcel = app(ParcelService::class)->register([
            'tracking_number' => 'TRACK-UI',
            'recipient_name' => 'Example Recipient',
            'recipient_email' => 'recipient@example.test',
        ], $user);

        $this->actingAs($user)->get('/admin')->assertViewHas('data.total', 1);
        $this->get('/admin/parcels?q=TRACK&status=pending')->assertViewHas('data.parcels', fn ($results) => $results->total() === 1);
        $this->get('/admin/parcels?q=missing')->assertViewHas('data.parcels', fn ($results) => $results->total() === 0);
        $this->get('/admin/parcels/create')->assertViewHas('page', 'parcel-form');
        $this->get('/admin/parcels/'.$parcel->id)->assertViewHas('data.parcel', $parcel->fresh('registrar'));
        $this->get('/admin/parcels/'.$parcel->id.'/edit')->assertViewHas('page', 'parcel-form');
        $this->get('/admin/parcels/'.$parcel->id.'/notifications')->assertViewHas('data.parcel', $parcel);
        $this->get('/admin/notifications')->assertViewHas('page', 'notifications');
        $this->get('/verify')->assertDontSee('recipient@example.test')->assertDontSee($parcel->pickup_reference);
    }
}
