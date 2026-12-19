<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CheckSecurityBlock
{
    public function handle(Request $request, Closure $next, string $scope)
    {
        $until = DB::table('security_blocks')->where('scope', $scope)
            ->where('ip', $request->ip())->where('expires_at', '>', now())->value('expires_at');

        if ($until) {
            $seconds = max(1, strtotime($until) - now()->timestamp);
            if ($scope === 'login' && ! $request->expectsJson()) {
                return response()->view('errors.login-limit', compact('seconds'), 429, ['Retry-After' => $seconds]);
            }

            return response()->json(['message' => 'Too many attempts. Please try again later.'], 429,
                ['Retry-After' => $seconds]);
        }

        return $next($request);
    }
}
