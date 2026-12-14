<?php

use Inertia\Inertia;
use App\Models\Parcel;
use App\Models\User;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Admin\ParcelController;
use App\Http\Controllers\Customer\ParcelController as CustomerParcelController;
use App\Http\Controllers\Teams\TeamInvitationController;
use App\Http\Middleware\EnsureTeamMembership;
use Illuminate\Support\Facades\Route;

// Home Page
Route::inertia('/', 'Welcome')->name('home');

// Admin Dashboard
Route::middleware(['auth', 'admin'])->get('/admin/dashboard', function () {
    return Inertia::render('Admin/Dashboard', [
        'totalParcels' => Parcel::count(),
        'pendingParcels' => Parcel::where('status', 'Pending')->count(),
        'totalCustomers' => User::where('role', 'customer')->count(),
    ]);
})->name('admin.dashboard');

// Parcel Management Routes
Route::middleware(['auth', 'admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/parcels', [ParcelController::class, 'index'])
            ->name('parcels.index');

        Route::post('/parcels', [ParcelController::class, 'store'])
            ->name('parcels.store');

        Route::put('/parcels/{parcel}', [ParcelController::class, 'update'])
            ->name('parcels.update');

        Route::delete('/parcels/{parcel}', [ParcelController::class, 'destroy'])
            ->name('parcels.destroy');
    });

// Customer Dashboard
Route::middleware(['auth', 'customer'])->group(function () {
    Route::get('/customer/dashboard', [CustomerParcelController::class, 'index'])
        ->name('customer.dashboard');
});

// Team Dashboard
Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class])
    ->group(function () {
        Route::get('dashboard', DashboardController::class)
            ->name('dashboard');
    });

// Team Invitations
Route::middleware(['auth'])->group(function () {
    Route::post(
        'invitations/{invitation}/accept',
        [TeamInvitationController::class, 'accept']
    )->name('invitations.accept');

    Route::delete(
        'invitations/{invitation}',
        [TeamInvitationController::class, 'decline']
    )->name('invitations.decline');
});

// Settings
require __DIR__.'/settings.php';
