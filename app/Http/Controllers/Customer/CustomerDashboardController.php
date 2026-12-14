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
            ->where('recipient_email', $request->user()->email)
            ->latest('id')
            ->get();

        return view('portal', [
            'page' => 'customer-dashboard',
            'data' => [
                'parcels' => $parcels,
            ],
        ]);
    }
}
