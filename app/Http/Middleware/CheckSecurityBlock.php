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
            return response()->json(['message' => 'Too many attempts. Please try again later.'], 429,
                ['Retry-After' => max(1, strtotime($until) - now()->timestamp)]);
        }

        return $next($request);
    }
}
