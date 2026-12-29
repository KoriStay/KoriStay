<?php

use App\Actions\Tenancy\SeedDefaultRoles;
use App\Enums\TenantPlan;
use App\Models\Property;
use App\Models\Role;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\TenantMember;
use App\Models\TransferProof;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\OwnerInvitation;
use App\Notifications\StaffInvitation;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-17 03:00:00');
    Notification::fake();
    Storage::fake(TransferProof::DISK);
    $this->tenant = Tenant::factory()->create(['slug' => 'villa-pagi', 'timezone' => 'Asia/Jayapura', 'plan' => 'starter']);
    $this->other = Tenant::factory()->create(['slug' => 'villa-lain', 'plan' => 'starter']);
    $this->owner = User::factory()->create();
    addWorkspaceMember($this->owner, $this->tenant, 'owner');
    SeedDefaultRoles::run($this->tenant);
    $this->role = Role::withoutGlobalScope(TenantScope::class)->where('tenant_id', $this->tenant->id)->where('name', 'front_desk')->sole();
    $this->admin = User::factory()->create(['is_super_admin' => true]);
    $this->property = Property::factory()->for($this->tenant)->create(['timezone' => 'Asia/Jayapura']);
    Unit::factory()->count(4)->for($this->other)->create();
    app()->forgetInstance(TenantContext::class);
    $this->withHeader('X-Tenant', 'villa-pagi');
    Sanctum::actingAs($this->owner);
});

function addPlanUnit(string $slug): TestResponse
{
    return test()->postJson('/api/erp/units', [
        'name' => 'Unit '.$slug, 'slug' => $slug, 'base_price' => 500000, 'property_id' => test()->property->ulid, 'is_published' => true,
    ]);
}

function invitePlanStaff(string $email): TestResponse
{
    return test()->postJson('/api/erp/staff/invitations', ['email' => $email, 'role_id' => test()->role->ulid]);
}

/**
 * @param  array<string, mixed>  $plan
 */
function setPlan(array $plan, ?Tenant $tenant = null): TestResponse
{
    Sanctum::actingAs(test()->admin);
    $response = test()->putJson('/api/admin/tenants/'.($tenant ?? test()->tenant)->ulid.'/plan', ['plan' => 'starter', 'is_trial' => false, 'ends_on' => null, ...$plan]);
    Sanctum::actingAs(test()->owner);

    return $response;
}

/**
 * @param  array<string, mixed>  $overrides
 */
function planStay(string $path, int $unit, array $overrides = []): TestResponse
{
    return test()->postJson($path, [
        'unit_id' => $unit, 'check_in' => '2026-12-28', 'check_out' => '2026-12-30', 'guests' => 1,
        'guest_name' => 'Tamu', 'guest_email' => 'tamu@example.com', 'guest_phone' => '+62811000000', ...$overrides,
    ]);
}

it('adds units up to the plan and again once one is removed', function () {
    $first = addPlanUnit('satu')->assertCreated()->json('data.id');
    addPlanUnit('dua')->assertCreated();
    addPlanUnit('tiga')->assertCreated();

    addPlanUnit('empat')->assertStatus(402)->assertJsonPath('message', 'The starter plan has no room for more units.');
    expect(Unit::withoutGlobalScope(TenantScope::class)->where('tenant_id', $this->tenant->id)->count())->toBe(3);

    $this->deleteJson('/api/erp/units/'.$first)->assertNoContent();
    addPlanUnit('empat')->assertCreated();
});

it('adds properties up to the plan and does not count archived ones', function () {
    $input = ['name' => 'Rumah Kedua', 'code' => 'DUA', 'slug' => 'rumah-kedua', 'type' => 'villa'];
    $this->postJson('/api/erp/properties', $input)->assertStatus(402);

    $this->deleteJson('/api/erp/properties/'.$this->property->ulid)->assertNoContent();
    $this->postJson('/api/erp/properties', $input)->assertCreated();
    $this->postJson('/api/erp/properties', ['code' => 'TIGA', 'slug' => 'rumah-ketiga'] + $input)->assertStatus(402);
});

it('holds a place for every open invitation, but not for the owner, former staff or expired invitations', function () {
    addWorkspaceMember(User::factory()->create(), $this->tenant, 'front_desk');
    addWorkspaceMember(User::factory()->create(), $this->tenant, 'front_desk')->forceFill(['status' => 'removed'])->save();
    $first = invitePlanStaff('a@example.com')->assertCreated()->json('data.id');
    invitePlanStaff('b@example.com')->assertCreated();
    invitePlanStaff('c@example.com')->assertStatus(402)->assertJsonPath('message', 'The starter plan has no room for more staff.');

    // Sending the same invitation again does not need a new place.
    $first = $this->postJson("/api/erp/staff/invitations/{$first}/resend")->assertCreated()->json('data.id');
    $this->deleteJson("/api/erp/staff/invitations/{$first}")->assertNoContent();
    invitePlanStaff('c@example.com')->assertCreated();
    invitePlanStaff('d@example.com')->assertStatus(402);

    $this->travel(73)->hours();
    invitePlanStaff('d@example.com')->assertCreated();
});

it('keeps the current invitation when there is no room to send it again', function () {
    setPlan(['plan' => 'professional'])->assertOk();
    $invitation = invitePlanStaff('a@example.com')->assertCreated()->json('data.id');
    TenantMember::factory()->count(3)->for($this->tenant)->create();
    setPlan(['plan' => 'starter'])->assertOk();

    $this->postJson("/api/erp/staff/invitations/{$invitation}/resend")->assertStatus(402);
    expect(TenantInvitation::withoutGlobalScope(TenantScope::class)->where('ulid', $invitation)->sole()->revoked_at)->toBeNull();
});

it('has no staff limit on the largest plan', function () {
    setPlan(['plan' => 'business'])->assertOk();
    TenantMember::factory()->count(20)->for($this->tenant)->create();

    invitePlanStaff('a@example.com')->assertCreated();
    $this->getJson('/api/erp/workspace')->assertOk()->assertJsonPath('data.plan.limits.staff', null)->assertJsonPath('data.plan.usage.staff', 21);
});

it('checks the plan again when someone accepts an invitation', function () {
    setPlan(['plan' => 'professional'])->assertOk();
    $staff = User::factory()->create();
    invitePlanStaff($staff->email)->assertCreated();
    $token = Notification::sent(new AnonymousNotifiable, StaffInvitation::class)->sole()->toMail(Notification::route('mail', $staff->email))->introLines[2];
    TenantMember::factory()->count(3)->for($this->tenant)->create();
    setPlan(['plan' => 'starter'])->assertOk();

    Sanctum::actingAs($staff);
    $this->postJson('/api/auth/invitations/accept', ['token' => $token])->assertStatus(402);
    expect($staff->workspaces()->count())->toBe(0);

    setPlan(['plan' => 'professional'])->assertOk();
    Sanctum::actingAs($staff);
    $this->postJson('/api/auth/invitations/accept', ['token' => $token])->assertOk();
    expect($staff->workspaces()->count())->toBe(1);
});

it('keeps everything when the plan becomes smaller', function () {
    setPlan(['plan' => 'professional'])->assertOk();
    $units = array_map(fn (string $slug) => addPlanUnit($slug)->assertCreated()->json('data.id'), ['satu', 'dua', 'tiga', 'empat', 'lima']);
    TenantMember::factory()->count(4)->for($this->tenant)->create();

    setPlan(['plan' => 'starter'])->assertOk()->assertJsonPath('data.plan.usage', ['properties' => 1, 'units' => 5, 'staff' => 4]);

    $this->getJson('/api/erp/units')->assertOk()->assertJsonPath('meta.total', 5);
    $this->getJson('/api/erp/staff')->assertOk();
    $this->patchJson('/api/erp/units/'.$units[4], ['name' => 'Unit Lima Baru'])->assertOk()->assertJsonPath('data.name', 'Unit Lima Baru');
    $this->getJson('/api/public/units')->assertOk()->assertJsonPath('meta.total', 5);
    planStay('/api/public/bookings', $units[4])->assertCreated();
    addPlanUnit('enam')->assertStatus(402);
});

it('starts a free trial of 30 days on the day the owner joins, in the time zone of the villa', function () {
    Sanctum::actingAs($this->admin);
    $input = ['name' => 'Villa Baru', 'slug' => 'villa-baru', 'timezone' => 'Asia/Jayapura', 'plan' => 'professional', 'owner_email' => 'baru@example.com'];
    $this->postJson('/api/admin/tenants', $input)->assertCreated()
        ->assertJsonPath('data.plan.name', 'professional')->assertJsonPath('data.plan.is_trial', true)
        ->assertJsonPath('data.plan.ends_on', null)->assertJsonPath('data.plan.ended', false);
    $owner = User::factory()->create(['email' => 'baru@example.com']);
    $token = Notification::sent(new AnonymousNotifiable, OwnerInvitation::class)->sole()->toMail(Notification::route('mail', $owner->email))->introLines[2];

    // 18 December has already begun in Jayapura.
    $this->travelTo('2026-12-17 16:00:00');
    Sanctum::actingAs($owner);
    $this->postJson('/api/auth/invitations/accept', ['token' => $token])->assertOk();

    $this->getJson('/api/erp/workspace', ['X-Tenant' => 'villa-baru'])->assertOk()
        ->assertJsonPath('data.plan.name', 'professional')->assertJsonPath('data.plan.is_trial', true)->assertJsonPath('data.plan.ends_on', '2027-01-17');
    $log = DB::table('activity_logs')->where('event', 'tenant.activated')->sole();
    expect(json_decode($log->new_values, true))->toEqual(['status' => 'active', 'plan_ends_on' => '2027-01-17']);
});

it('does not start a trial for a plan that was already agreed', function (array $plan, ?string $endsOn) {
    $tenant = Tenant::factory()->create(['status' => 'pending_activation', 'is_trial' => true]);
    setPlan($plan, $tenant)->assertOk();
    $owner = User::factory()->create();
    $secret = Str::random(64);
    TenantInvitation::factory()->for($tenant)->create(['token_hash' => hash('sha256', $secret), 'invited_by' => $this->admin->id, 'email' => $owner->email]);

    Sanctum::actingAs($owner);
    $this->postJson('/api/auth/invitations/accept', ['token' => $secret])->assertOk();

    expect($tenant->fresh()->plan_ends_on?->toDateString())->toBe($endsOn);
})->with([
    'a subscription without an end' => [['is_trial' => false], null],
    'a subscription with an end' => [['is_trial' => false, 'ends_on' => '2027-06-30'], '2027-06-30'],
    'a longer trial' => [['is_trial' => true, 'ends_on' => '2027-03-01'], '2027-03-01'],
]);

it('works through the last day of the plan at the villa', function () {
    addPlanUnit('satu')->assertCreated();
    setPlan(['is_trial' => true, 'ends_on' => '2026-12-20'])->assertOk()->assertJsonPath('data.plan.ended', false);

    $this->travelTo('2026-12-20 14:59:59');
    $this->getJson('/api/public/units')->assertOk()->assertJsonPath('meta.total', 1);
    $this->travelTo('2026-12-20 15:00:00');
    $this->getJson('/api/public/units')->assertForbidden();
    $this->getJson('/api/erp/workspace')->assertOk()->assertJsonPath('data.plan.ended', true);

    setPlan(['ends_on' => '2027-12-20'])->assertOk()->assertJsonPath('data.plan.ended', false);
    $this->getJson('/api/public/units')->assertOk()->assertJsonPath('meta.total', 1);
    addPlanUnit('dua')->assertCreated();
});

describe('after the plan has ended', function () {
    beforeEach(function () {
        $this->unit = addPlanUnit('satu')->assertCreated()->json('data.id');
        $this->booking = planStay('/api/public/bookings', $this->unit)->assertCreated()->json('data');
        $this->bookingId = DB::table('bookings')->where('booking_code', $this->booking['booking_code'])->value('id');
        setPlan(['is_trial' => true, 'ends_on' => '2026-12-16'])->assertOk()->assertJsonPath('data.plan.ended', true);
    });

    it('closes the website with the answer an inactive workspace gives', function (string $method, string $path) {
        $this->json($method, str_replace('{unit}', $this->unit, $path))->assertForbidden()
            ->assertJsonPath('message', 'Your organization is not active or unavailable.');
    })->with([
        ['GET', '/api/public/units'],
        ['GET', '/api/public/units/{unit}/availability?from=2026-12-20&to=2026-12-31'],
        ['GET', '/api/public/units/{unit}/prices?from=2026-12-20&to=2026-12-31'],
        ['GET', '/api/public/units/{unit}/quote?check_in=2026-12-20&check_out=2026-12-22'],
        ['POST', '/api/public/bookings'],
    ]);

    it('still serves the guest who booked before', function () {
        $guest = ['booking_code' => $this->booking['booking_code'], 'guest_email' => 'tamu@example.com'];
        $this->postJson('/api/public/bookings/lookup', $guest)->assertOk()->assertJsonPath('data.status', 'pending');
        $this->post('/api/public/bookings/transfer-proof', $guest + ['file' => UploadedFile::fake()->image('bukti.png')], ['Accept' => 'application/json'])->assertCreated();
    });

    it('still lets staff handle existing bookings and the workspace itself', function () {
        $path = '/api/erp/bookings/'.$this->bookingId;
        $this->patchJson($path, ['check_in' => '2026-12-27', 'check_out' => '2026-12-30'])->assertOk();
        $this->postJson($path.'/confirm')->assertOk();
        $this->postJson($path.'/payments', ['amount' => 100000, 'method' => 'cash'])->assertCreated();
        $this->postJson($path.'/check-in')->assertOk();
        $this->postJson($path.'/complete', ['reason' => 'Dibayar nanti'])->assertOk();
        $this->patchJson('/api/erp/units/'.$this->unit, ['base_price' => 600000])->assertOk();
        $this->patchJson('/api/erp/settings', ['phone' => '+62811000001'])->assertOk();
    });

    it('refuses additions, even below the limits', function () {
        planStay('/api/erp/bookings', $this->unit, ['check_in' => '2027-01-10', 'check_out' => '2027-01-12'])->assertStatus(402)
            ->assertJsonPath('message', 'The plan of this workspace has ended.');
        addPlanUnit('dua')->assertStatus(402);
        invitePlanStaff('a@example.com')->assertStatus(402);
        $this->postJson('/api/erp/properties', ['name' => 'Rumah Kedua', 'code' => 'DUA', 'slug' => 'rumah-kedua', 'type' => 'villa'])->assertStatus(402);
        expect(DB::table('bookings')->count())->toBe(1);
    });

    it('lets the owner sign in and see the workspace', function () {
        $this->owner->forceFill(['password' => 'test-password-123'])->save();
        $this->postJson('/api/auth/login', ['email' => $this->owner->email, 'password' => 'test-password-123'])->assertOk()
            ->assertJsonPath('workspaces.0.slug', 'villa-pagi');
    });
});

it('holds a platform administrator inside the workspace to the same plan', function () {
    Unit::factory()->count(3)->for($this->tenant)->create();
    Sanctum::actingAs($this->admin);

    addPlanUnit('empat')->assertStatus(402);
});

it('only lets a platform administrator change the plan', function () {
    $path = '/api/admin/tenants/'.$this->tenant->ulid;
    $plan = ['plan' => 'business', 'is_trial' => false, 'ends_on' => null];
    $this->putJson($path.'/plan', $plan)->assertForbidden();
    foreach ([['plan' => 'business'], ['is_trial' => false], ['plan_ends_on' => '2030-01-01']] as $input) {
        $this->patchJson('/api/erp/settings', ['name' => 'Villa Sore'] + $input)->assertUnprocessable()->assertJsonValidationErrors(array_keys($input));
    }

    // The profile form must not change the plan by accident either.
    Sanctum::actingAs($this->admin);
    $this->patchJson($path, ['name' => 'Villa Sore', 'plan' => 'business'])->assertUnprocessable()->assertJsonValidationErrors('plan');
    $this->patchJson($path, ['name' => 'Villa Sore'])->assertOk()->assertJsonPath('data.plan.name', 'starter');
    expect($this->tenant->fresh()->plan)->toBe(TenantPlan::Starter);
});

it('rejects incomplete or unknown plans', function (array $input, string $field) {
    setPlan($input)->assertUnprocessable()->assertJsonValidationErrors($field);
    expect($this->tenant->fresh()->plan)->toBe(TenantPlan::Starter)->and($this->tenant->fresh()->plan_ends_on)->toBeNull();
})->with([
    'a plan that is not sold' => [['plan' => 'free'], 'plan'],
    'a running trial without an end' => [['is_trial' => true], 'ends_on'],
    'a time instead of a date' => [['ends_on' => '2027-01-01T00:00:00Z'], 'ends_on'],
    'an impossible date' => [['ends_on' => '2027-02-30'], 'ends_on'],
    'an unknown field' => [['units' => 99], 'units'],
]);

it('records who changed the plan and only what changed', function () {
    setPlan(['plan' => 'starter'])->assertOk();
    expect(DB::table('activity_logs')->where('event', 'tenant.plan_changed')->count())->toBe(0);

    setPlan(['plan' => 'professional', 'is_trial' => true, 'ends_on' => '2027-01-31'])->assertOk();
    setPlan(['plan' => 'professional', 'is_trial' => false, 'ends_on' => '2027-01-31'])->assertOk();

    $logs = DB::table('activity_logs')->where('event', 'tenant.plan_changed')->orderBy('id')->get();
    expect($logs)->toHaveCount(2)
        ->and($logs[0]->user_id)->toBe($this->admin->id)->and($logs[0]->tenant_id)->toBe($this->tenant->id)
        ->and(json_decode($logs[0]->old_values, true))->toEqual(['plan' => 'starter', 'is_trial' => false, 'plan_ends_on' => null])
        ->and(json_decode($logs[0]->new_values, true))->toEqual(['plan' => 'professional', 'is_trial' => true, 'plan_ends_on' => '2027-01-31'])
        ->and(json_decode($logs[1]->old_values, true))->toEqual(['is_trial' => true])
        ->and(json_decode($logs[1]->new_values, true))->toEqual(['is_trial' => false]);

    $this->getJson('/api/erp/activity-logs?event=tenant.plan_changed')->assertOk()->assertJsonPath('data.1.new_values.plan', 'professional');
});

it('shows the plan to everyone in the workspace, but totals only to staff who could count them', function () {
    Unit::factory()->count(2)->for($this->tenant)->create();
    setPlan(['is_trial' => true, 'ends_on' => '2027-01-16'])->assertOk();
    $this->getJson('/api/erp/workspace')->assertOk()->assertJsonPath('data.plan', [
        'name' => 'starter', 'is_trial' => true, 'ends_on' => '2027-01-16', 'ended' => false,
        'limits' => ['properties' => 1, 'units' => 3, 'staff' => 3],
        'usage' => ['properties' => 1, 'units' => 2, 'staff' => 0],
    ]);

    // Front desk sees units, but neither properties nor staff.
    $staff = User::factory()->create();
    $member = addWorkspaceMember($staff, $this->tenant, 'front_desk');
    Sanctum::actingAs($staff);
    $this->getJson('/api/erp/workspace')->assertOk()->assertJsonPath('data.plan.name', 'starter')
        ->assertJsonPath('data.plan.usage', ['properties' => null, 'units' => 2, 'staff' => null]);

    $member->forceFill(['property_access' => 'selected'])->save();
    $this->getJson('/api/erp/workspace')->assertOk()->assertJsonPath('data.plan.usage', ['properties' => null, 'units' => null, 'staff' => null]);
});

it('lists plans and their usage for every workspace without extra queries per row', function () {
    Sanctum::actingAs($this->admin);
    Tenant::factory()->count(5)->create();
    DB::enableQueryLog();
    $rows = $this->getJson('/api/admin/tenants')->assertOk()->json('data');
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($rows)->toHaveCount(7)->and($queries)->toBeLessThanOrEqual(6)
        ->and($rows[0]['plan']['usage'])->toBe(['properties' => 1, 'units' => 0, 'staff' => 0])
        ->and($rows[1]['plan']['usage'])->toBe(['properties' => 0, 'units' => 4, 'staff' => 0]);
});

describe('on Postgres', function () {
    beforeEach(function () {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('SQLite has no row locks.');
        }
    });

    it('rejects a plan that does not exist', function () {
        expect(fn () => DB::transaction(fn () => DB::table('tenants')->where('id', $this->tenant->id)->update(['plan' => 'free'])))->toThrow(QueryException::class);
    });

    it('lets only one of two simultaneous requests take the last place', function () {
        // The test's own connection sits in a transaction other sessions cannot see, so both requests use their own.
        config(['database.connections.first' => config('database.connections.pgsql'), 'database.connections.second' => config('database.connections.pgsql')]);
        $first = DB::connection('first');
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection('second');
        $slug = 'race-'.Str::lower(Str::random(8));
        $tenant = Tenant::factory()->create(['slug' => $slug, 'plan' => 'starter']);
        $owner = User::factory()->create();

        try {
            addWorkspaceMember($owner, $tenant, 'owner');
            $this->property = Property::factory()->for($tenant)->create();
            Unit::factory()->count(2)->for($tenant)->create();
            Sanctum::actingAs($owner);
            $this->withHeader('X-Tenant', $slug);

            // Another request holds the workspace and has added the third unit, but has not committed yet.
            $first->beginTransaction();
            $first->table('tenants')->where('id', $tenant->id)->lockForUpdate()->first();
            $first->table('units')->insert(['tenant_id' => $tenant->id, 'name' => 'Race', 'slug' => 'race', 'base_price' => 1]);

            DB::connection('second')->statement("SET lock_timeout = '300ms'");
            $this->withoutExceptionHandling();
            expect(fn () => addPlanUnit('empat'))->toThrow(fn (QueryException $exception) => expect($exception->getCode())->toBe('55P03'));

            $first->commit();
            $this->withExceptionHandling();
            addPlanUnit('empat')->assertStatus(402);
            expect($first->table('units')->where('tenant_id', $tenant->id)->count())->toBe(3);
        } finally {
            while ($first->transactionLevel() > 0) {
                $first->rollBack();
            }
            foreach (['units', 'properties', 'tenant_members'] as $table) {
                $first->table($table)->where('tenant_id', $tenant->id)->delete();
            }
            $first->table('tenants')->where('id', $tenant->id)->delete();
            $first->table('users')->where('id', $owner->id)->delete();
            DB::setDefaultConnection($default);
            DB::purge('first');
            DB::purge('second');
        }
    });
});
