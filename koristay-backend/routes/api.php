<?php

use App\Actions\Access\ListPermissions;
use App\Actions\Access\ListRoles;
use App\Actions\Access\ManageRole;
use App\Actions\Access\ManageStaffInvitations;
use App\Actions\Access\ManageStaffRoles;
use App\Actions\Access\RemoveStaff;
use App\Actions\Admin\ArchiveTenant;
use App\Actions\Admin\ChangeTenantPlan;
use App\Actions\Admin\ChangeTenantStatus;
use App\Actions\Admin\ChangeTenantSubdomain;
use App\Actions\Admin\CreateTenant;
use App\Actions\Admin\DisableDomain;
use App\Actions\Admin\ListDomains;
use App\Actions\Admin\ListTenants;
use App\Actions\Admin\ManageOwnerInvitation;
use App\Actions\Admin\ShowTenant;
use App\Actions\Admin\TransferOwnership;
use App\Actions\Admin\UpdateTenant;
use App\Actions\Amenity\ManageAmenities;
use App\Actions\Amenity\SetPropertyAmenities;
use App\Actions\Audit\ReadActivityLogs;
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
use App\Actions\Availability\ManageAvailabilityBlocks;
use App\Actions\Availability\ShowUnitAvailability;
use App\Actions\Booking\CancelBooking;
use App\Actions\Booking\CheckInBooking;
use App\Actions\Booking\CompleteBooking;
use App\Actions\Booking\ConfirmBooking;
use App\Actions\Booking\CreateBooking;
use App\Actions\Booking\CreateErpBooking;
use App\Actions\Booking\ListBookings;
use App\Actions\Booking\ListGuests;
use App\Actions\Booking\LookUpBooking;
use App\Actions\Booking\ShowBooking;
use App\Actions\Booking\UpdateBooking;
use App\Actions\Calendar\ExportCalendar;
use App\Actions\Calendar\ManageCalendarEvents;
use App\Actions\Calendar\ManageCalendarFeeds;
use App\Actions\Calendar\SyncCalendarFeeds;
use App\Actions\ChangeRequest\ManageChangeRequests;
use App\Actions\Charge\ManageBookingCharges;
use App\Actions\Charge\ManageServices;
use App\Actions\Dashboard\ShowDashboard;
use App\Actions\Housekeeping\ManageHousekeeping;
use App\Actions\Housekeeping\ManageMaintenanceReports;
use App\Actions\Media\ManageMedia;
use App\Actions\Payment\ListTransferProofs;
use App\Actions\Payment\ManageDeposits;
use App\Actions\Payment\ManagePayments;
use App\Actions\Payment\ReviewTransferProofs;
use App\Actions\Payment\SubmitTransferProof;
use App\Actions\Property\AssignUnitProperty;
use App\Actions\Property\ListProperties;
use App\Actions\Property\ManageProperty;
use App\Actions\Property\ManagePropertyAssignments;
use App\Actions\Property\ShowPublicProperty;
use App\Actions\Report\ShowMonthlyReport;
use App\Actions\Tenancy\ManageBankAccounts;
use App\Actions\Tenancy\ManageWorkspaceSettings;
use App\Actions\Unit\ListPublishedUnits;
use App\Actions\Unit\ListUnits;
use App\Actions\Unit\ManageUnit;
use App\Actions\Unit\ManageUnitRates;
use App\Actions\Unit\SetUnitPhotos;
use App\Actions\Unit\ShowPublishedUnit;
use App\Actions\Unit\ShowUnitPrices;
use App\Actions\Website\AllowSiteCertificate;
use App\Actions\Website\CheckWebsiteDomains;
use App\Actions\Website\ChoosePrimaryHost;
use App\Actions\Website\CreateWebsitePreview;
use App\Actions\Website\ManageWebsiteDomains;
use App\Actions\Website\ManageWebsiteDraft;
use App\Actions\Website\ManageWebsiteVersions;
use App\Actions\Website\PublishWebsite;
use App\Actions\Website\ResolveSiteHost;
use App\Actions\Website\ShowPublicPage;
use App\Actions\Website\ShowPublicSite;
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
    Route::get('/activity-logs', ReadActivityLogs::class)->middleware('permission:activity-logs.view')->name('erp.activity-logs.index');
    Route::get('/activity-logs/{activity}', ReadActivityLogs::class)->whereUlid('activity')->middleware('permission:activity-logs.view')->name('erp.activity-logs.show');
    Route::get('/workspace', GetCurrentWorkspace::class)->name('erp.workspace');
    Route::get('/settings', ManageWorkspaceSettings::class)->middleware('permission:settings.view');
    Route::patch('/settings', ManageWorkspaceSettings::class)->middleware('permission:settings.update');
    Route::get('/bank-accounts', ManageBankAccounts::class)->middleware('permission:settings.view');
    Route::post('/bank-accounts', ManageBankAccounts::class)->middleware('permission:settings.update');
    Route::patch('/bank-accounts/{account}', ManageBankAccounts::class)->whereUlid('account')->middleware('permission:settings.update');
    Route::delete('/bank-accounts/{account}', ManageBankAccounts::class)->whereUlid('account')->middleware('permission:settings.update');
    Route::get('/dashboard', ShowDashboard::class)->middleware('permission:dashboard.view')->name('erp.dashboard');
    Route::get('/reports/monthly', ShowMonthlyReport::class)->middleware('permission:reports.view')->name('erp.reports.monthly');
    Route::get('/permissions', ListPermissions::class)->middleware('permission:roles.view');
    Route::get('/roles', ListRoles::class)->middleware('permission:roles.view');
    Route::get('/roles/{role}', ListRoles::class)->whereUlid('role')->middleware('permission:roles.view');
    Route::post('/roles', ManageRole::class)->middleware('permission:roles.create');
    Route::patch('/roles/{role}', ManageRole::class)->whereUlid('role')->middleware('permission:roles.update');
    Route::delete('/roles/{role}', ManageRole::class)->whereUlid('role')->middleware('permission:roles.delete');

    Route::get('/staff', ManageStaffRoles::class)->middleware('permission:staff.view');
    Route::put('/staff/{member}/roles', ManageStaffRoles::class)->whereUlid('member')->middleware('permission:staff.update');
    Route::delete('/staff/{member}', RemoveStaff::class)->whereUlid('member')->middleware('permission:staff.remove');
    Route::prefix('staff/invitations')->group(function () {
        Route::get('/', ManageStaffInvitations::class)->middleware('permission:staff.view');
        Route::middleware(['permission:staff.invite', 'throttle:10,1,staff-invite'])->group(function () {
            Route::post('/', ManageStaffInvitations::class);
            Route::post('/{invitation}/resend', ManageStaffInvitations::class)->whereUlid('invitation');
            Route::delete('/{invitation}', ManageStaffInvitations::class)->whereUlid('invitation');
        });
    });

    Route::get('/properties', ListProperties::class)->middleware('permission:properties.view');
    Route::get('/properties/{property}', ListProperties::class)->whereUlid('property')->middleware('permission:properties.view');
    Route::post('/properties', ManageProperty::class)->middleware('permission:properties.create');
    Route::patch('/properties/{property}', ManageProperty::class)->whereUlid('property')->middleware('permission:properties.update');
    Route::delete('/properties/{property}', ManageProperty::class)->whereUlid('property')->middleware('permission:properties.delete');
    Route::get('/staff/{member}/properties', ManagePropertyAssignments::class)->whereUlid('member')->middleware('permission:staff.view');
    Route::put('/staff/{member}/properties', ManagePropertyAssignments::class)->whereUlid('member')->middleware('permission:staff.update');
    Route::get('/website', ManageWebsiteDraft::class)->middleware('permission:website.view');
    Route::patch('/website/draft', ManageWebsiteDraft::class)->middleware('permission:website.update');
    Route::delete('/website/draft', ManageWebsiteDraft::class)->middleware('permission:website.update');
    Route::post('/website/publish', PublishWebsite::class)->middleware('permission:website.publish');
    Route::get('/website/versions', ManageWebsiteVersions::class)->middleware('permission:website.view');
    Route::post('/website/versions/{version}/restore', ManageWebsiteVersions::class)->whereUlid('version')->middleware('permission:website.update');
    Route::post('/website/preview', CreateWebsitePreview::class)->middleware('permission:website.view');
    Route::prefix('website/domains')->middleware('permission:website.publish')->group(function () {
        Route::get('/', ManageWebsiteDomains::class);
        Route::post('/', ManageWebsiteDomains::class);
        Route::delete('/{domain}', ManageWebsiteDomains::class)->whereUlid('domain');
        // Every check waits for DNS.
        Route::post('/{domain}/check', CheckWebsiteDomains::class)->whereUlid('domain')->middleware('throttle:10,1,domain-check');
        Route::post('/{domain}/primary', ChoosePrimaryHost::class)->whereUlid('domain');
    });
    Route::get('/amenities', ManageAmenities::class)->middleware('permission:units.view');
    Route::post('/amenities', ManageAmenities::class)->middleware('permission:units.update');
    Route::patch('/amenities/{amenity}', ManageAmenities::class)->whereUlid('amenity')->middleware('permission:units.update');
    Route::delete('/amenities/{amenity}', ManageAmenities::class)->whereUlid('amenity')->middleware('permission:units.update');
    Route::put('/properties/{property}/amenities', SetPropertyAmenities::class)->whereUlid('property')->middleware('permission:properties.update');
    Route::put('/units/{unit}/photos', SetUnitPhotos::class)->whereNumber('unit')->middleware('permission:units.update');
    // Website editors and unit staff both work with photos, so the action checks which one the actor is.
    Route::get('/media', ManageMedia::class);
    Route::post('/media', ManageMedia::class)->middleware('throttle:media-upload');
    Route::patch('/media/{media}', ManageMedia::class)->whereUlid('media');
    Route::delete('/media/{media}', ManageMedia::class)->whereUlid('media');
    Route::put('/units/{unit}/property', AssignUnitProperty::class)->whereNumber('unit')->middleware('permission:units.update');

    Route::get('/units', ListUnits::class)->middleware('permission:units.view');
    Route::post('/units', ManageUnit::class)->middleware('permission:units.create');
    Route::patch('/units/{unit}', ManageUnit::class)->whereNumber('unit')->middleware('permission:units.update');
    Route::delete('/units/{unit}', ManageUnit::class)->whereNumber('unit')->middleware('permission:units.delete');
    Route::get('/units/{unit}/rates', ManageUnitRates::class)->whereNumber('unit')->middleware('permission:units.view');
    Route::post('/units/{unit}/rates', ManageUnitRates::class)->whereNumber('unit')->middleware('permission:units.update');
    Route::patch('/unit-rates/{rate}', ManageUnitRates::class)->whereUlid('rate')->middleware('permission:units.update');
    Route::delete('/unit-rates/{rate}', ManageUnitRates::class)->whereUlid('rate')->middleware('permission:units.update');
    Route::get('/units/{unit}/prices', ShowUnitPrices::class)->whereNumber('unit')->middleware('permission:units.view')->name('erp.units.prices');
    Route::get('/units/{unit}/quote', ShowUnitPrices::class)->whereNumber('unit')->middleware('permission:units.view')->name('erp.units.quote');
    Route::get('/availability-blocks', ManageAvailabilityBlocks::class)->middleware('permission:bookings.view');
    Route::post('/availability-blocks', ManageAvailabilityBlocks::class)->middleware('permission:availability.manage');
    Route::patch('/availability-blocks/{block}', ManageAvailabilityBlocks::class)->whereUlid('block')->middleware('permission:availability.manage');
    Route::delete('/availability-blocks/{block}', ManageAvailabilityBlocks::class)->whereUlid('block')->middleware('permission:availability.manage');
    Route::prefix('calendar-feeds')->middleware('permission:availability.manage')->name('erp.calendar-feeds.')->group(function () {
        Route::get('/', ManageCalendarFeeds::class)->name('index');
        // These wait for the other site.
        Route::middleware('throttle:10,1,calendar-read')->group(function () {
            Route::post('/', ManageCalendarFeeds::class)->name('store');
            Route::patch('/{feed}', ManageCalendarFeeds::class)->whereUlid('feed')->name('update');
            Route::post('/{feed}/sync', SyncCalendarFeeds::class)->whereUlid('feed')->name('sync');
        });
        Route::post('/{feed}/link', ManageCalendarFeeds::class)->whereUlid('feed')->name('link');
        Route::delete('/{feed}', ManageCalendarFeeds::class)->whereUlid('feed')->name('destroy');
    });
    Route::get('/calendar-events', ManageCalendarEvents::class)->middleware('permission:bookings.view');
    Route::post('/calendar-events/{event}/handle', ManageCalendarEvents::class)->whereUlid('event')->middleware('permission:availability.manage');
    // The rights depend on the area of each request, so the action checks them.
    Route::prefix('change-requests')->group(function () {
        Route::get('/', ManageChangeRequests::class);
        // Each one sends emails.
        Route::post('/', ManageChangeRequests::class)->middleware('throttle:10,1,change-request');
        Route::post('/{change}/done', ManageChangeRequests::class)->whereUlid('change')->defaults('answer', 'done');
        Route::post('/{change}/reject', ManageChangeRequests::class)->whereUlid('change')->defaults('answer', 'rejected');
        Route::post('/{change}/cancel', ManageChangeRequests::class)->whereUlid('change')->defaults('answer', 'cancelled');
    });
    Route::get('/housekeeping', ManageHousekeeping::class)->middleware('permission:housekeeping.view');
    Route::patch('/housekeeping/{unit}', ManageHousekeeping::class)->whereNumber('unit')->middleware('permission:housekeeping.update');
    Route::prefix('maintenance-reports')->name('erp.maintenance-reports.')->group(function () {
        Route::get('/', ManageMaintenanceReports::class)->middleware('permission:housekeeping.view')->name('index');
        Route::post('/', ManageMaintenanceReports::class)->middleware(['permission:housekeeping.update', 'throttle:media-upload'])->name('store');
        Route::get('/{report}/photo', ManageMaintenanceReports::class)->whereUlid('report')->middleware('permission:housekeeping.view')->name('photo');
        Route::post('/{report}/resolve', ManageMaintenanceReports::class)->whereUlid('report')->middleware('permission:housekeeping.resolve')->name('resolve');
        Route::post('/{report}/reopen', ManageMaintenanceReports::class)->whereUlid('report')->middleware('permission:housekeeping.resolve')->name('reopen');
    });
    Route::get('/bookings', ListBookings::class)->middleware('permission:bookings.view');
    Route::post('/bookings', CreateErpBooking::class)->middleware('permission:bookings.create');

    Route::get('/services', ManageServices::class)->middleware('permission:units.view');
    Route::post('/services', ManageServices::class)->middleware('permission:units.update');
    Route::patch('/services/{service}', ManageServices::class)->whereUlid('service')->middleware('permission:units.update');
    Route::delete('/services/{service}', ManageServices::class)->whereUlid('service')->middleware('permission:units.update');
    Route::get('/guests', ListGuests::class)->middleware('permission:bookings.view');

    Route::prefix('transfer-proofs/{proof}')->whereUlid('proof')->group(function () {
        Route::get('/file', ReviewTransferProofs::class)->middleware('permission:payments.view');
        Route::post('/accept', ReviewTransferProofs::class)->middleware(['permission:payments.record', 'permission:bookings.update'])->defaults('decision', 'accept');
        Route::post('/reject', ReviewTransferProofs::class)->middleware(['permission:payments.record', 'permission:bookings.update'])->defaults('decision', 'reject');
    });

    Route::prefix('bookings/{booking}')->whereNumber('booking')->group(function () {
        Route::get('/', ShowBooking::class)->middleware('permission:bookings.view');
        Route::patch('/', UpdateBooking::class)->middleware('permission:bookings.update');
        Route::post('/confirm', ConfirmBooking::class)->middleware('permission:bookings.update');
        Route::post('/check-in', CheckInBooking::class)->middleware('permission:bookings.check-in');
        Route::post('/complete', CompleteBooking::class)->middleware('permission:bookings.check-in');
        Route::post('/cancel', CancelBooking::class)->middleware('permission:bookings.cancel');
        Route::get('/payments', ManagePayments::class)->middleware('permission:payments.view');
        Route::post('/payments', ManagePayments::class)->middleware('permission:payments.record');
        Route::post('/refunds', ManagePayments::class)->middleware('permission:payments.refund')->defaults('kind', 'refund');
        Route::get('/transfer-proofs', ListTransferProofs::class)->middleware('permission:payments.view');
        Route::get('/deposits', ManageDeposits::class)->middleware('permission:payments.view');
        Route::post('/deposits', ManageDeposits::class)->middleware('permission:payments.record');
        Route::post('/deposits/return', ManageDeposits::class)->middleware('permission:payments.record')->defaults('kind', 'returned');
        Route::post('/deposits/use', ManageDeposits::class)->middleware('permission:payments.record')->defaults('kind', 'used');
        Route::get('/charges', ManageBookingCharges::class)->middleware('permission:payments.view');
        Route::post('/charges', ManageBookingCharges::class)->middleware('permission:payments.record');
        Route::delete('/charges/{charge}', ManageBookingCharges::class)->whereUlid('charge')->middleware('permission:payments.record');
    });
});

// The villa website's server calls this before it knows the workspace.
Route::get('public/sites/resolve', ResolveSiteHost::class)->name('public.sites.resolve');
// Airbnb only accepts addresses that end in .ics.
Route::get('public/ical/{token}.ics', ExportCalendar::class)->where('token', '[A-Za-z0-9]+')->withoutMiddleware('throttle:api')->middleware('throttle:calendar-export')->name('public.calendar');
// Only for the proxy, which asks for every guest. The secret replaces the limit per visitor.
Route::get('internal/site-certificates/{token}', AllowSiteCertificate::class)->withoutMiddleware('throttle:api')->name('internal.site-certificates');

Route::prefix('public')->middleware(['tenant.required'])->group(function () {
    Route::middleware('tenant.guests')->group(function () {
        Route::get('/units', ListPublishedUnits::class);
        Route::get('/units/{slug}', ShowPublishedUnit::class)->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*');
        Route::get('/properties/{slug}', ShowPublicProperty::class)->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*');
        Route::get('/site', ShowPublicSite::class);
        // Without a slug, the home page.
        Route::get('/site/pages/{slug?}', ShowPublicPage::class)->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*');
        Route::get('/units/{unit}/availability', ShowUnitAvailability::class)->whereNumber('unit');
        Route::get('/units/{unit}/prices', ShowUnitPrices::class)->whereNumber('unit')->name('public.units.prices');
        Route::get('/units/{unit}/quote', ShowUnitPrices::class)->whereNumber('unit')->name('public.units.quote');
        Route::post('/bookings', CreateBooking::class)->middleware('throttle:guest-booking');
    });
    // A guest who already booked can still check the booking and send a transfer proof after the plan has ended.
    Route::post('/bookings/lookup', LookUpBooking::class)->middleware('throttle:booking-lookup');
    Route::post('/bookings/transfer-proof', SubmitTransferProof::class)->middleware('throttle:booking-lookup');
});

Route::prefix('admin/activity-logs')->middleware(['auth:sanctum', EnsureSuperAdmin::class])->name('admin.activity-logs.')->group(function () {
    Route::get('/', ReadActivityLogs::class)->name('index');
    Route::get('/{activity}', ReadActivityLogs::class)->whereUlid('activity')->name('show');
});

Route::prefix('admin/domains')->middleware(['auth:sanctum', EnsureSuperAdmin::class])->name('admin.domains.')->group(function () {
    Route::get('/', ListDomains::class)->name('index');
    Route::post('/{domain}/disable', DisableDomain::class)->whereUlid('domain')->name('disable');
    Route::post('/{domain}/enable', DisableDomain::class)->whereUlid('domain')->name('enable');
});

Route::prefix('admin/tenants')->middleware(['auth:sanctum', EnsureSuperAdmin::class])->name('admin.tenants.')->group(function () {
    Route::get('/', ListTenants::class)->name('index');
    Route::post('/', CreateTenant::class)->middleware('throttle:10,1,tenant-create')->name('store');

    Route::prefix('{tenant}')->whereUlid('tenant')->group(function () {
        Route::get('/', ShowTenant::class)->name('show');
        Route::patch('/', UpdateTenant::class)->name('update');
        Route::put('/plan', ChangeTenantPlan::class)->name('plan');
        Route::put('/website/subdomain', ChangeTenantSubdomain::class)->name('subdomain');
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
