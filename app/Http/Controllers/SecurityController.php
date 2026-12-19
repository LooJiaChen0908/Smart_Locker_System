<?php

namespace App\Http\Controllers;

use App\Services\SecurityMonitor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SecurityController
{
    public function overview(Request $request): array
    {
        $filters = $request->validate([
            'severity' => 'nullable|in:info,warning,high',
            'event' => 'nullable|string|max:48',
            'ip' => 'nullable|ip',
            'date' => 'nullable|date_format:Y-m-d',
            'page' => 'nullable|integer|min:1|max:100000',
            'blocks' => 'nullable|integer|min:1|max:100000',
        ]);
        $logs = DB::table('security_logs');
        foreach (['severity', 'ip', 'event'] as $key) {
            if (! empty($filters[$key])) {
                $logs->where($key, $filters[$key]);
            }
        }
        if (! empty($filters['date'])) {
            $logs->whereDate('created_at', $filters['date']);
        }
        $start = now()->startOfHour()->subHours(23);
        $period = DB::table('security_logs')->where('created_at', '>=', $start);
        $buckets = (clone $period)->selectRaw('substr(created_at, 1, 13) as slot, count(*) as total')
            ->groupBy('slot')->pluck('total', 'slot');
        $hours = [];
        for ($i = 0; $i < 24; $i++) {
            $hour = $start->copy()->addHours($i);
            $hours[] = ['label' => $hour->format('H'), 'value' => $buckets[$hour->format('Y-m-d H')] ?? 0];
        }
        $blocks = DB::table('security_blocks')->where('expires_at', '>', now());
        return [
            'hours' => $hours,
            'filters' => $filters,
            'events' => DB::table('security_logs')->distinct()->orderBy('event')->pluck('event'),
            'logs' => $logs->orderByDesc('id')->paginate(15)->withQueryString(),
            'blocks' => (clone $blocks)->orderByDesc('expires_at')->paginate(5, ['*'], 'blocks')->withQueryString(),
            'alerts' => (clone $period)->where('severity', 'high')->latest('id')->limit(3)->get(),
            'metrics' => [
                'Events' => $buckets->sum(),
                'Failed logins' => (clone $period)->where('event', 'login.failed')->count(),
                'Failed pickups' => (clone $period)->where('event', 'pickup.failed')->count(),
                'High alerts' => (clone $period)->where('severity', 'high')->count(),
                'Active blocks' => $blocks->count(),
            ],
        ];
    }

    public function release(Request $request, int $id, SecurityMonitor $monitor)
    {
        $released = DB::transaction(function () use ($request, $id, $monitor) {
            $block = DB::table('security_blocks')->where('id', $id)
                ->where('expires_at', '>', now())->lockForUpdate()->first();
            abort_unless($block, 404);
            // An upsert can reuse a row ID for a later restriction on the same IP.
            if ($request->input('expires_at') !== $block->expires_at) {
                return false;
            }
            DB::table('security_blocks')->where('id', $id)->delete();
            $monitor->record('block.released', reason: $block->scope, actor: $request->user()->id, ip: $block->ip, required: true);

            return true;
        });

        if (! $released) {
            return redirect()->route('dashboard')->with('status', 'The block changed. Review its current expiry before removing it.');
        }

        return redirect()->route('dashboard')->with('status', 'Temporary block removed. Standard rate limits still apply.');
    }
}
