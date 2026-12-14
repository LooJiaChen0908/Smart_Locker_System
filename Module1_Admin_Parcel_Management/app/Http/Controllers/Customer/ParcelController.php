<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Parcel;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ParcelController extends Controller
{
    public function index(Request $request)
    {
        $parcels = Parcel::where('user_id', $request->user()->id)
            ->latest()
            ->get();

        return Inertia::render('Customer/Dashboard', [
            'parcels' => $parcels,
        ]);
    }
}
