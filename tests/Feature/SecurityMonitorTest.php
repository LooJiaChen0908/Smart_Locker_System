<?php

namespace Tests\Feature;

use App\Mail\ParcelPickupMail;
use App\Models\Locker;
use App\Models\User;
use App\Services\LockerService;
use App\Services\ParcelService;
use App\Services\SecurityMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SecurityMonitorTest extends TestCase
{
    use RefreshDatabase;

    public function test_failure_messages_match_and_identity_limit_is_audited(): void
    {
        $user = User::factory()->create();
        $attempt = fn ($email) => $this->postJson('/login', ['email' => $email, 'password' => 'WrongSecret123']);
        $failure = $attempt($user->email)->assertStatus(422)->json();
        $attempt('absent@example.test')->assertStatus(422)->assertExactJson($failure);
        for ($i = 0; $i < 4; $i++) {
            $attempt($user->email)->assertStatus(422);
        }
        $attempt(strtoupper($user->email))->assertStatus(429)->assertHeader('Retry-After');
        $this->assertDatabaseHas('security_logs', ['event' => 'rate.limited', 'reason' => 'login']);
        $logs = DB::table('security_logs')->get()->toJson();
        $this->assertStringNotContainsString($user->email, $logs);
        $this->assertStringNotContainsString('WrongSecret123', $logs);
    }

    public function test_failure_window_and_block_expire_and_are_scoped(): void
    {
        $monitor = app(SecurityMonitor::class);
        $monitor->failure('login', '127.0.0.1');
        $this->travel(11)->minutes();
        for ($i = 1; $i <= 14; $i++) {
            $monitor->failure('login', '127.0.0.1');
        }
        $this->assertDatabaseCount('security_blocks', 0);
        $this->postJson('/login', ['email' => 'fake@example.test', 'password' => 'bad'])->assertStatus(422);
        $this->assertEquals(1, DB::table('security_logs')->where('event', 'failure.cluster')->count());
        $this->postJson('/login')->assertStatus(429);
        $this->postJson('/verify')->assertStatus(422);
        $this->travel(16)->minutes();
        $this->postJson('/login')->assertStatus(422);
    }

    public function test_pickup_failures_block_and_never_store_secrets(): void
    {
        $ref = str_repeat('AB', 16);
        for ($i = 1; $i <= 15; $i++) {
            $this->postJson('/verify', ['pickup_reference' => $ref, 'otp' => '008891'])->assertStatus(422);
        }
        $this->postJson('/verify')->assertStatus(429);
        $this->assertDatabaseHas('security_blocks', ['scope' => 'pickup']);
        $logs = DB::table('security_logs')->get()->toJson();
        $this->assertStringNotContainsString($ref, $logs);
        $this->assertStringNotContainsString('008891', $logs);
    }

    public function test_only_security_admin_can_review_and_release(): void
    {
        $this->withoutVite();
        $id = DB::table('security_blocks')->insertGetId(['ip' => '192.0.2.1', 'scope' => 'login', 'expires_at' => now()->addMinute()]);
        $url = "/admin/security/blocks/$id/release";
        $this->post($url)->assertRedirect('/login');
        foreach (['admin', 'customer'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->post($url)->assertForbidden();
        }
        $this->assertDatabaseHas('security_logs', ['event' => 'access.denied']);
        $security = User::factory()->create(['role' => 'security_admin']);
        $this->actingAs($security)->get('/admin?severity=warning&event=access.denied&ip=127.0.0.1')
            ->assertViewHas('page', 'security')->assertViewHas('data.logs', fn ($logs) => $logs->total() === 2);
        $this->post($url, ['expires_at' => DB::table('security_blocks')->value('expires_at')])->assertRedirect('/admin');
        $this->assertDatabaseCount('security_blocks', 0);
        $this->assertDatabaseHas('security_logs', ['event' => 'block.released', 'actor_id' => $security->id]);
        $this->post($url)->assertNotFound();
    }

    public function test_locker_events_are_recorded_once(): void
    {
        Mail::fake();
        config(['portal.otp_secret' => bin2hex(random_bytes(32))]);
        $admin = User::factory()->create(['role' => 'admin']);
        $locker = app(LockerService::class)->create(['code' => 'S-01', 'location' => 'Test', 'size' => Locker::MEDIUM]);
        $parcel = app(ParcelService::class)->register([
            'tracking_number' => 'SEC-001', 'recipient_name' => 'Example', 'recipient_email' => 'test@example.test',
        ], $admin);
        app(ParcelService::class)->ready($parcel, $locker->id, $admin);
        $code = Mail::sent(ParcelPickupMail::class)->last()->content()->with['code'];
        $this->postJson('/verify', ['pickup_reference' => $parcel->refresh()->pickup_reference, 'otp' => $code])->assertOk();
        foreach (['locker.assigned', 'locker.released', 'pickup.completed'] as $event) {
            $this->assertSame(1, DB::table('security_logs')->where('event', $event)->where('locker_id', $locker->id)->count());
        }
    }

    public function test_resend_throttle_records_requests_without_disclosing_references(): void
    {
        $input = ['pickup_reference' => str_repeat('C', 32)];
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/verify/resend', $input)->assertOk();
        }
        $this->postJson('/verify/resend', $input)->assertStatus(429);
        $this->assertDatabaseHas('security_logs', ['event' => 'resend.requested']);
        $this->assertDatabaseHas('security_logs', ['event' => 'rate.limited', 'reason' => 'resend']);
    }

    public function test_ineligible_roles_never_generate_login_success(): void
    {
        $user = User::factory()->create(['role' => null]);
        $this->postJson('/login', ['email' => $user->email, 'password' => 'password'])->assertUnprocessable();
        $this->assertGuest();
        $this->assertDatabaseHas('security_logs', ['event' => 'login.failed']);
        $this->assertDatabaseMissing('security_logs', ['event' => 'login.success']);
    }

    public function test_stale_release_does_not_remove_a_renewed_block(): void
    {
        $this->withoutVite()->actingAs(User::factory()->create(['role' => 'security_admin']));
        $monitor = app(SecurityMonitor::class);
        for ($i = 0; $i < 15; $i++) {
            $monitor->failure('pickup', '192.0.2.55');
        }
        $block = DB::table('security_blocks')->first();
        $this->travel(16)->minutes();
        for ($i = 0; $i < 15; $i++) {
            $monitor->failure('pickup', '192.0.2.55');
        }
        $this->post("/admin/security/blocks/{$block->id}/release", ['expires_at' => $block->expires_at])
            ->assertRedirect('/admin')->assertSessionHas('status');
        $this->assertDatabaseCount('security_blocks', 1);
        $this->assertDatabaseMissing('security_logs', ['event' => 'block.released']);
        $this->assertStringContainsString('no-store', $this->get('/admin')->assertOk()->headers->get('Cache-Control'));
    }

    public function test_release_is_rolled_back_if_audit_write_fails(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'security_admin']));
        $expiry = now()->addMinute()->toDateTimeString();
        $id = DB::table('security_blocks')->insertGetId(['ip' => '192.0.2.2', 'scope' => 'login', 'expires_at' => $expiry]);
        $this->mock(SecurityMonitor::class)->shouldReceive('record')->once()->andThrow(new \RuntimeException('audit unavailable'));
        $this->post("/admin/security/blocks/$id/release", ['expires_at' => $expiry])->assertStatus(500);
        $this->assertDatabaseHas('security_blocks', ['id' => $id]);
    }

    public function test_browser_login_limit_has_a_return_link_and_retry_time(): void
    {
        $this->withoutVite();
        $input = ['email' => 'no-user@example.test', 'password' => 'bad-password'];
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', $input)->assertSessionHasErrors('email');
        }
        $this->post('/login', $input)->assertTooManyRequests()->assertHeader('Retry-After')
            ->assertSee('Back to sign in')->assertDontSee($input['email']);
        DB::table('security_blocks')->insert(['ip' => '127.0.0.1', 'scope' => 'login', 'expires_at' => now()->addMinutes(15)]);
        $this->travel(2)->minutes();
        $this->post('/login', $input)->assertTooManyRequests()->assertSee('Sign-in paused');
        $this->postJson('/login', $input)->assertTooManyRequests()->assertJsonStructure(['message']);
    }
}
