<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        app(\App\Services\SecurityMonitor::class)->register();

        RateLimiter::for('login', function (Request $request) {
            $email = $request->input('email');
            $identity = is_string($email) ? Str::lower(trim($email)) : '';

            return [
                Limit::perMinute(20)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('login:'.hash('sha256', $identity).'|'.$request->ip()),
            ];
        });

        RateLimiter::for('otp.verify', function (Request $request) {
            $reference = $request->input('pickup_reference');
            $reference = is_string($reference) ? strtoupper(trim($reference)) : '';

            return [
                Limit::perMinute(30)->by('ip:'.$request->ip()),
                Limit::perMinutes(15, 20)->by('reference:'.hash('sha256', $reference)),
            ];
        });

        RateLimiter::for('otp.resend', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
    }
}
