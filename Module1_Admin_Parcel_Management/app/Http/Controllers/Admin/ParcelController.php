<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Parcel;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ParcelController extends Controller
{
    // Display all parcels and customers
    public function index()
    {
        $parcels = Parcel::with('user')
            ->latest()
            ->get();

        $customers = User::where('role', 'customer')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return Inertia::render('Admin/Parcels/Index', [
            'parcels' => $parcels,
            'customers' => $customers,
        ]);
    }

    // Add a new parcel
    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where('role', 'customer'),
            ],
            'tracking_number' => 'required|string|max:255|unique:parcels,tracking_number',
            'recipient_name' => 'required|string|max:255',
            'recipient_phone' => 'required|string|max:30',
            'locker_number' => 'nullable|string|max:50',
            'status' => 'required|in:Pending,Collected',
        ]);

        Parcel::create($validated);

        return redirect()->route('admin.parcels.index')
            ->with('success', 'Parcel added successfully.');
    }

    // Update an existing parcel
    public function update(Request $request, Parcel $parcel)
    {
        $validated = $request->validate([
            'user_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where('role', 'customer'),
            ],
            'tracking_number' => [
                'required',
                'string',
                'max:255',
                Rule::unique('parcels', 'tracking_number')->ignore($parcel->id),
            ],
            'recipient_name' => 'required|string|max:255',
            'recipient_phone' => 'required|string|max:30',
            'locker_number' => 'nullable|string|max:50',
            'status' => 'required|in:Pending,Collected',
        ]);

        $parcel->update($validated);

        return redirect()->route('admin.parcels.index')
            ->with('success', 'Parcel updated successfully.');
    }

    // Delete a parcel
    public function destroy(Parcel $parcel)
    {
        $parcel->delete();

        return redirect()->route('admin.parcels.index')
            ->with('success', 'Parcel deleted successfully.');
    }
}