<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\SecurityController;
use App\Http\Middleware\CheckSecurityBlock;
use App\Http\Controllers\Customer\CustomerDashboardController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LockerController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OtpController;
use App\Http\Controllers\ParcelController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'portal', ['page' => 'home'])->name('home');
Route::redirect('/pickup', '/verify')->name('pickup.redirect');

Route::controller(OtpController::class)->prefix('verify')->group(function () {
    Route::get('/', 'show')->name('otp.show');
    Route::post('/', 'verify')->middleware([CheckSecurityBlock::class.':pickup', 'throttle:otp.verify'])->name('otp.verify');
    Route::post('/resend', 'resend')->middleware('throttle:otp.resend')->name('otp.resend');
    Route::post('/dismiss', 'dismiss')->name('otp.dismiss');
    Route::get('/success', 'success')->name('otp.success');
});

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware([CheckSecurityBlock::class.':login', 'throttle:login']);
});

Route::middleware('auth')->group(function () {
    Route::post('/admin/security/blocks/{id}/release', [SecurityController::class, 'release'])
        ->whereNumber('id')->middleware(['role:security_admin', 'throttle:20,1'])->name('security.release');

    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');

    Route::get('/admin', DashboardController::class)
        ->middleware('role:admin,security_admin')
        ->name('dashboard');

    Route::get('/customer/dashboard', CustomerDashboardController::class)
        ->middleware('role:customer')
        ->name('customer.dashboard');
});

Route::prefix('admin')->middleware(['auth', 'role:admin'])->group(function () {
    Route::resource('parcels', ParcelController::class)->except('destroy');

    Route::post('parcels/{parcel}/ready', [ParcelController::class, 'ready'])
        ->name('parcels.ready');

    Route::post('parcels/{parcel}/retry', [ParcelController::class, 'retry'])
        ->middleware('throttle:10,1')->name('parcels.retry');

    Route::post('parcels/{parcel}/cancel', [ParcelController::class, 'cancel'])
        ->name('parcels.cancel');

    Route::post('parcels/{parcel}/assign-locker', [LockerController::class, 'assign'])
        ->name('parcels.assign-locker');

    Route::get('lockers', [LockerController::class, 'index'])
        ->name('lockers.index');

    Route::post('lockers', [LockerController::class, 'store'])
        ->name('lockers.store');

    Route::patch('lockers/{locker}/status', [LockerController::class, 'updateStatus'])
        ->name('lockers.status');

    Route::get('parcels/{parcel}/notifications', [NotificationController::class, 'index'])
        ->name('parcels.notifications');

    Route::get('notifications', [NotificationController::class, 'index'])
        ->name('notifications.index');
});
