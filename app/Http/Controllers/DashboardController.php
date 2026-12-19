<?php

namespace App\Http\Controllers;

use App\Models\NotificationLog;
use App\Models\Parcel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        if ($request->user()->role === 'security_admin') {
            return view('portal', ['page' => 'security', 'data' => app(SecurityController::class)->overview($request)]);
        }

        Gate::authorize('viewAny', Parcel::class);
        $counts = Parcel::query()->selectRaw('status, COUNT(*) as count')->groupBy('status')->pluck('count', 'status');
        $total = $counts->sum();
        $parcels = Parcel::query()->latest('id')->limit(5)->get(['id', 'tracking_number', 'recipient_name', 'status', 'created_at']);
        $notifications = NotificationLog::query()->where('channel', 'email')->latest('id')->limit(5)
            ->with('parcel:id,tracking_number')->get();

        return view('portal', ['page' => 'dashboard', 'data' => compact('counts', 'total', 'parcels', 'notifications')]);
    }
}
