<?php

namespace App\Services;

use App\Events\LockerAssigned;
use App\Events\LockerReleased;
use App\Events\ParcelPickupCompleted;
use App\Events\ParcelPickupFailed;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

class SecurityMonitor
{
    public function register(): void
    {
        Event::listen(Login::class, fn ($e) => $this->record('login.success', actor: $e->user->id));
        Event::listen(Logout::class, fn ($e) => $this->record('logout', actor: $e->user?->id));
        Event::listen(Failed::class, fn () => $this->failure('login', request()->ip()));
        Event::listen(ParcelPickupFailed::class, fn ($e) => $this->failure('pickup', $e->ipAddress, $e->reason, $e->parcelId));
        Event::listen(ParcelPickupCompleted::class, fn ($e) => $this->record('pickup.completed', parcel: $e->parcel->id, locker: $e->locker?->id));
        Event::listen(LockerAssigned::class, fn ($e) => $this->record('locker.assigned', actor: $e->actorId, parcel: $e->parcel->id, locker: $e->locker->id));
        Event::listen(LockerReleased::class, fn ($e) => $this->record('locker.released', reason: $e->reason, parcel: $e->parcel->id, locker: $e->locker->id));
        Event::listen(RequestHandled::class, function ($e) {
            $request = $e->request;
            if ($request->routeIs('dashboard', 'security.release')) {
                $e->response->headers->set('Cache-Control', 'private, no-store');
            }

            $scope = match (true) {
                $request->is('login') => 'login',
                $request->routeIs('otp.resend') => 'resend',
                $request->routeIs('otp.verify') => 'pickup',
                $request->routeIs('security.release') => 'block_release',
                default => 'other',
            };
            if ($e->response->getStatusCode() === 429) {
                $this->record('rate.limited', 'warning', $scope, actor: $request->user()?->id);
            } elseif ($e->response->getStatusCode() === 403) {
                $this->record('access.denied', 'warning', actor: $request->user()?->id);
            } elseif ($request->routeIs('otp.resend') && $e->response->isSuccessful()) {
                $this->record('resend.requested');
            }
        });
    }

    public function failure(string $scope, ?string $ip, ?string $reason = null, ?int $parcel = null): void
    {
        $this->record("$scope.failed", 'warning', $reason, parcel: $parcel, ip: $ip);
        if (! $ip) {
            return;
        }
        $count = RateLimiter::hit("security:$scope:$ip", 600);
        if ($count === 5) {
            $this->record('failure.cluster', 'high', $scope, ip: $ip);
        }
        if ($count === 15) {
            DB::table('security_blocks')->upsert([
                'scope' => $scope, 'ip' => $ip, 'expires_at' => now()->addMinutes(15),
            ], ['ip', 'scope'], ['expires_at']);
            RateLimiter::clear("security:$scope:$ip");
            $this->record('block.started', 'high', $scope, ip: $ip);
        }
    }

    public function record(string $event, string $severity = 'info', ?string $reason = null, ?int $actor = null, ?int $parcel = null, ?int $locker = null, ?string $ip = null, bool $required = false): void
    {
        // Explicit allowlist. Never serialize an auth event, request or exception context.
        try {
            DB::table('security_logs')->insert([
                'event' => $event, 'severity' => $severity, 'reason' => $reason,
                'actor_id' => $actor, 'parcel_id' => $parcel, 'locker_id' => $locker,
                'ip' => $ip ?? request()->ip(), 'created_at' => now(),
            ]);
        } catch (\Illuminate\Database\QueryException $error) {
            if ($required) {
                throw $error;
            }

            Log::error('Security audit write failed', ['event' => $event]);
        }
    }
}
