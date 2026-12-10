<?php

namespace App\Http\Controllers;

use App\Models\NotificationLog;
use App\Models\Parcel;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(?Parcel $parcel = null): View
    {
        $parcel ? Gate::authorize('view', $parcel) : Gate::authorize('viewAny', Parcel::class);

        $notifications = NotificationLog::query()->with('parcel:id,tracking_number')
            ->when($parcel, fn ($query) => $query->whereBelongsTo($parcel))
            ->latest('id')->paginate(15);

        return view('portal', ['page' => 'notifications', 'data' => compact('notifications', 'parcel')]);
    }
}
