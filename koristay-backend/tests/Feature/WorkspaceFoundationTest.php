<?php

use App\Enums\PropertyAccess;
use App\Enums\TenantStatus;
use App\Exceptions\TenantNotResolvedException;
use App\Models\ActivityLog;
use App\Models\Property;
use App\Models\PropertyMember;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\TenantMember;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->a = Tenant::factory()->create(['timezone' => 'Asia/Jakarta']);
    $this->b = Tenant::factory()->create(['status' => TenantStatus::PendingActivation]);
    app(TenantContext::class)->setTenant($this->a);
});

it('keeps integer keys and immutable public identifiers even on quiet inserts', function () {
    $invite = TenantInvitation::factory()->staff()->create();
    $user = User::factory()->createQuietly(['email' => '  Staff@Example.COM ']);
    expect($user->email)->toBe('staff@example.com')
        ->and($invite->toArray())->not->toHaveKey('token_hash');

    foreach ([$this->a, $user, $invite, $invite->role, Property::factory()->create(), TenantMember::factory()->create(), ActivityLog::factory()->create()] as $model) {
        expect($model->id)->toBeInt()
            ->and(Str::isUlid($model->getRouteKey()))->toBeTrue()
            ->and($model->fresh()->ulid)->toBe($model->ulid);
    }
    $user->ulid = (string) Str::ulid();
})->throws(LogicException::class, 'Public identifiers are immutable.');

it('lists active workspaces before resolving the tenant and scopes membership afterwards', function () {
    $user = User::factory()->create();
    $member = TenantMember::factory()->owner()->for($user)->create();
    TenantMember::factory()->for($user)->for($this->b)->create();
    $this->a->forceFill(['status' => TenantStatus::Active])->save();
    app()->forgetInstance(TenantContext::class);
    expect($user->workspaces()->get()->modelKeys())->toBe([$this->a->id]);
    $this->b->forceFill(['status' => TenantStatus::Active])->save();
    expect($user->workspaces()->count())->toBe(2);
    app(TenantContext::class)->setTenant($this->a);
    expect($user->memberships()->sole()->is($member))->toBeTrue()
        ->and($member->property_access)->toBe(PropertyAccess::All)
        ->and($this->a->users()->sole()->is($user))->toBeTrue();
    app(TenantContext::class)->setTenant($this->b);
    $user->memberships()->update(['status' => 'suspended']);
    expect($user->workspaces()->count())->toBe(1);
});

it('isolates tenant data and refuses unscoped reads', function (string $model) {
    $row = $model::factory()->create();
    app(TenantContext::class)->setTenant($this->b);
    expect($model::find($row->id))->toBeNull();
    app()->forgetInstance(TenantContext::class);
    $model::count();
})->with([Property::class, PropertyMember::class, TenantMember::class, TenantInvitation::class, Role::class, ActivityLog::class])->throws(TenantNotResolvedException::class);

it('copies the timezone once and allows the same property code in another tenant', function () {
    $data = ['code' => 'UBD', 'name' => 'Ubud', 'slug' => 'ubud', 'type' => 'villa'];
    $property = Property::create($data);
    $this->a->update(['timezone' => 'Asia/Makassar']);
    expect($property->fresh()->timezone)->toBe('Asia/Jakarta');
    app(TenantContext::class)->setTenant($this->b);
    expect(Property::create($data)->tenant_id)->toBe($this->b->id);
});

it('rejects a second owner', function () {
    TenantMember::factory()->owner()->count(2)->create();
})->throws(QueryException::class);

it('requires a new owner invitation to supersede the old one explicitly', function () {
    TenantInvitation::factory()->create(['revoked_at' => now()]);
    TenantInvitation::factory()->count(2)->create();
})->throws(QueryException::class);

it('rejects cross-tenant references', function (string $target) {
    $property = Property::factory()->for($this->b)->create();
    $role = Role::factory()->for($this->b)->create();
    $member = TenantMember::factory()->for($this->b)->create();
    match ($target) {
        'property' => PropertyMember::factory()->create(['property_id' => $property->id]),
        'member' => PropertyMember::factory()->create(['tenant_member_id' => $member->id]),
        'audit' => ActivityLog::factory()->create(['property_id' => $property->id]),
        'invitation' => TenantInvitation::factory()->staff()->create(['role_id' => $role->id]),
        'assignment' => User::factory()->create()->assignRole($role),
    };
})->with(['property', 'member', 'audit', 'invitation', 'assignment'])->throws(QueryException::class);

it('supports Spatie assignments inside the current tenant', function () {
    $role = Role::create(['name' => 'Villa Manager']);
    $user = User::factory()->create();
    TenantMember::factory()->for($user)->create();
    $user->assignRole($role);
    expect($user->fresh()->hasRole('Villa Manager'))->toBeTrue();
    app(TenantContext::class)->setTenant($this->b);
    expect($user->fresh()->hasRole('Villa Manager'))->toBeFalse();
});

it('keeps system roles out of custom role management', function () {
    Role::create(['name' => 'Owner']);
})->throws(InvalidArgumentException::class);

it('prevents editing or removing an audit entry', function () {
    $log = ActivityLog::factory()->create();
    expect(fn () => $log->update(['event' => 'other']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});

it('checks invitation and owner consistency in postgres', function (string $case) {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('PostgreSQL CHECK constraints');
    }
    match ($case) {
        'owner role' => TenantInvitation::factory()->create(['role_id' => Role::factory()]),
        'staff role' => TenantInvitation::factory()->create(['type' => 'staff']),
        'conflicting dates' => TenantInvitation::factory()->create(['accepted_at' => now(), 'revoked_at' => now()]),
        'inactive owner' => TenantMember::factory()->owner()->create(['status' => 'suspended']),
    };
})->with(['owner role', 'staff role', 'conflicting dates', 'inactive owner'])->throws(QueryException::class);

it('keeps memberships and users when a workspace is archived', function () {
    $member = TenantMember::factory()->owner()->create();
    $this->a->delete();
    expect(Tenant::find($this->a->id))->toBeNull()
        ->and($member->fresh()->user->id)->toBe($member->user_id);
    $this->a->restore();
    expect($this->a->memberships()->sole()->is($member))->toBeTrue();
});

it('rejects privileged attributes supplied through mass assignment', function (string $model, string $field) {
    (new $model)->fill([$field => 1]);
})->with([
    [User::class, 'is_super_admin'],
    [TenantMember::class, 'is_owner'],
    [TenantInvitation::class, 'role_id'],
    [Property::class, 'tenant_id'],
    [PropertyMember::class, 'tenant_id'],
    [ActivityLog::class, 'tenant_id'],
    [Role::class, 'tenant_id'],
])->throws(MassAssignmentException::class);
