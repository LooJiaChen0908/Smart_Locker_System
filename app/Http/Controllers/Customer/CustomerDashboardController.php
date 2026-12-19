<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Parcel;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerDashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $parcels = Parcel::query()
            ->whereRaw('LOWER(recipient_email) = ?', [strtolower(trim($request->user()->email))])
            ->with('activeLockerAssignment.locker:id,code,location,size')
            ->latest('id')
            ->get()
            ->map(fn (Parcel $parcel) => [
                'id' => $parcel->id,
                'tracking_number' => $parcel->tracking_number,
                'recipient_name' => $parcel->recipient_name,
                'status' => $parcel->status,
                'created_at' => $parcel->created_at,
                'collected_at' => $parcel->collected_at,
                'locker_code' => $parcel->status === Parcel::READY
                    ? $parcel->activeLockerAssignment?->locker?->code
                    : null,
                'locker_location' => $parcel->status === Parcel::READY
                    ? $parcel->activeLockerAssignment?->locker?->location
                    : null,
            ]);

        return view('portal', [
            'page' => 'customer-dashboard',
            'data' => [
                'parcels' => $parcels,
            ],
        ]);
    }
}
