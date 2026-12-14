<?php

use App\Actions\Admin\ArchiveTenant;
use App\Actions\Admin\ChangeTenantStatus;
use App\Actions\Admin\CreateTenant;
use App\Actions\Admin\ListTenants;
use App\Actions\Admin\ManageOwnerInvitation;
use App\Actions\Admin\ShowTenant;
use App\Actions\Admin\TransferOwnership;
use App\Actions\Admin\UpdateTenant;
use App\Actions\Auth\AcceptInvitation;
use App\Actions\Auth\ForgotPassword;
use App\Actions\Auth\GetCurrentUser;
use App\Actions\Auth\GetCurrentWorkspace;
use App\Actions\Auth\LoginUser;
use App\Actions\Auth\LogoutUser;
use App\Actions\Auth\RegisterViaInvitation;
use App\Actions\Auth\ResendVerification;
use App\Actions\Auth\ResetUserPassword;
use App\Actions\Auth\VerifyUserEmail;
use App\Actions\Booking\CancelBooking;
use App\Actions\Booking\CheckInBooking;
use App\Actions\Booking\CompleteBooking;
use App\Actions\Booking\ConfirmBooking;
use App\Actions\Booking\CreateBooking;
use App\Actions\Booking\CreateErpBooking;
use App\Actions\Booking\ListBookings;
use App\Actions\Booking\LookUpBooking;
use App\Actions\Booking\ShowBooking;
use App\Actions\Unit\ListPublishedUnits;
use App\Actions\Unit\ListUnits;
use App\Http\Middleware\EnsureSuperAdmin;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('/login', LoginUser::class)->middleware('throttle:login')->name('login');

    Route::post('/register', RegisterViaInvitation::class)->middleware('throttle:5,1,register');
    Route::post('/forgot-password', ForgotPassword::class)->middleware('throttle:5,1,forgot');
    Route::post('/reset-password', ResetUserPassword::class)->middleware('throttle:5,1,reset');
    Route::get('/email/verify/{ulid}/{hash}', VerifyUserEmail::class)
        ->whereUlid('ulid')->where('hash', '[a-f0-9]{40}')->middleware(['signed:relative', 'throttle:10,1,verify'])->name('verification.verify');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/email/verification-notification', ResendVerification::class)->middleware('throttle:3,1,resend');
        Route::post('/invitations/accept', AcceptInvitation::class)->middleware('throttle:5,1,accept');
        Route::get('/me', GetCurrentUser::class)->name('user');
        Route::post('/logout', LogoutUser::class)->name('logout');
    });
});

Route::prefix('erp')->middleware(['auth:sanctum', 'tenant.required', 'tenant.member'])->group(function () {
    Route::get('/workspace', GetCurrentWorkspace::class)->name('erp.workspace');
    Route::get('/units', ListUnits::class)->middleware('permission:units.view');
    Route::get('/bookings', ListBookings::class)->middleware('permission:bookings.view');
    Route::post('/bookings', CreateErpBooking::class)->middleware('permission:bookings.create');

    Route::prefix('bookings/{booking}')->whereNumber('booking')->group(function () {
        Route::get('/', ShowBooking::class)->middleware('permission:bookings.view');
        Route::post('/confirm', ConfirmBooking::class)->middleware('permission:bookings.update');
        Route::post('/check-in', CheckInBooking::class)->middleware('permission:bookings.check-in');
        Route::post('/complete', CompleteBooking::class)->middleware('permission:bookings.check-in');
        Route::post('/cancel', CancelBooking::class)->middleware('permission:bookings.cancel');
    });
});

Route::prefix('public')->middleware(['tenant.required'])->group(function () {
    Route::get('/units', ListPublishedUnits::class);
    Route::post('/bookings', CreateBooking::class);
    Route::post('/bookings/lookup', LookUpBooking::class)->middleware('throttle:booking-lookup');
});

Route::prefix('admin/tenants')->middleware(['auth:sanctum', EnsureSuperAdmin::class])->name('admin.tenants.')->group(function () {
    Route::get('/', ListTenants::class)->name('index');
    Route::post('/', CreateTenant::class)->middleware('throttle:10,1,tenant-create')->name('store');

    Route::prefix('{tenant}')->whereUlid('tenant')->group(function () {
        Route::get('/', ShowTenant::class)->name('show');
        Route::patch('/', UpdateTenant::class)->name('update');
        Route::delete('/', ArchiveTenant::class)->name('archive');
        Route::post('/restore', ArchiveTenant::class)->name('restore');
        Route::post('/suspend', ChangeTenantStatus::class)->name('suspend');
        Route::post('/reactivate', ChangeTenantStatus::class)->name('reactivate');
        Route::post('/transfer-ownership', TransferOwnership::class)->name('transfer');

        Route::prefix('owner-invitations')->middleware('throttle:10,1,owner-invite')->group(function () {
            Route::post('/', ManageOwnerInvitation::class)->name('invite');
            Route::post('/{invitation}/resend', ManageOwnerInvitation::class)->whereUlid('invitation')->name('resend');
            Route::delete('/{invitation}', ManageOwnerInvitation::class)->whereUlid('invitation')->name('revoke');
        });
    });
});
