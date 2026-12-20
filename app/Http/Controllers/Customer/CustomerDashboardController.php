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
            ->with(['activeLockerAssignment.locker:id,code,location', 'lastReleasedAssignment.locker:id,code,location'])
            ->latest('id')
            ->get()
            ->map(fn (Parcel $parcel) => [
                'id' => $parcel->id,
                'tracking_number' => $parcel->tracking_number,
                'recipient_name' => $parcel->recipient_name,
                'status' => $parcel->status,
                'created_at' => $parcel->created_at,
                'collected_at' => $parcel->collected_at,
                'locker_code' => match ($parcel->status) {
                    Parcel::READY => $parcel->activeLockerAssignment?->locker?->code,
                    Parcel::COLLECTED => $parcel->lastReleasedAssignment?->locker?->code,
                    default => null,
                },
                'locker_location' => match ($parcel->status) {
                    Parcel::READY => $parcel->activeLockerAssignment?->locker?->location,
                    Parcel::COLLECTED => $parcel->lastReleasedAssignment?->locker?->location,
                    default => null,
                },
            ]);

        return view('portal', [
            'page' => 'customer-dashboard',
            'data' => [
                'parcels' => $parcels,
            ],
        ]);
    }
}
