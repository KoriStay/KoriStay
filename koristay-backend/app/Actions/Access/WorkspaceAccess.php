<?php

namespace App\Actions\Access;

use App\Enums\PropertyAccess;
use App\Enums\TenantMemberStatus;
use App\Enums\TenantStatus;
use App\Enums\UserStatus;
use App\Models\ActivityLog;
use App\Models\Property;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantMember;
use App\Models\User;
use App\Support\PropertyVisibility;
use App\Support\TenantContext;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class WorkspaceAccess
{
    private function __construct(
        public readonly User $actor,
        public readonly Tenant $tenant,
        private readonly ?TenantMember $member,
        private readonly array $permissions,
    ) {}

    // Serialize changes with invitation acceptance, archival and ownership transfer.
    // Without an ability the operation checks permissions itself, for actions that accept one of several.
    public static function change(Request $request, ?string $ability, Closure $operation): mixed
    {
        return DB::transaction(function () use ($request, $ability, $operation) {
            $tenant = Tenant::where('status', TenantStatus::Active)->lockForUpdate()->findOrFail(app(TenantContext::class)->id());
            $actor = User::where('status', UserStatus::Active)->whereNotNull('email_verified_at')
                ->lockForUpdate()->find($request->user()->id);
            abort_unless($actor, 403);
            $member = $actor->memberships()->where('status', TenantMemberStatus::Active)->lockForUpdate()->first();
            abort_unless($actor->is_super_admin || $member, 403);
            $permissions = $actor->is_super_admin || $member?->is_owner ? [] : $actor->getPermissionsViaRoles()->pluck('name')->all();
            $access = new self($actor, $tenant, $member, $permissions);
            if ($ability !== null) {
                $access->ensureGrantable([$ability]);
            }

            return $operation($access);
        });
    }

    /** For reads: the same rights as change() without locking the workspace. */
    public static function current(Request $request): self
    {
        $actor = $request->user();
        $tenant = app(TenantContext::class)->get();
        abort_unless($actor && $tenant, 403);
        $member = $request->attributes->get('membership');
        abort_unless($actor->is_super_admin || $member, 403);
        $permissions = $actor->is_super_admin || $member?->is_owner ? [] : $actor->getPermissionsViaRoles()->pluck('name')->all();

        return new self($actor, $tenant, $member, $permissions);
    }

    public function visibility(): PropertyVisibility
    {
        return PropertyVisibility::forActor($this->actor, $this->member);
    }

    public function full(): bool
    {
        return $this->actor->is_super_admin || $this->member?->is_owner;
    }

    /** Narrower than full(): a platform administrator does not count as the owner of the business. */
    public function owner(): bool
    {
        return (bool) $this->member?->is_owner;
    }

    /** True when the actor holds any of the permissions. */
    public function can(string ...$permissions): bool
    {
        return $this->full() || array_intersect($permissions, $this->permissions) !== [];
    }

    public function ensureGrantable(array $permissions): void
    {
        abort_if(! $this->full() && array_diff($permissions, $this->permissions), 403);
    }

    public function checkRoles(iterable $roles): void
    {
        foreach ($roles as $role) {
            $this->ensureGrantable($role->permissions->pluck('name')->all());
        }
    }

    public function checkTarget(TenantMember $target): void
    {
        abort_if($target->is_owner || $target->user_id === $this->actor->id || $target->user->is_super_admin, 403);
        if ($this->full()) {
            return;
        }
        $this->checkRoles($target->user->roles);
        if ($this->member->property_access === PropertyAccess::Selected) {
            abort_if($target->property_access === PropertyAccess::All || $target->propertyMembers()
                ->whereNotIn('property_id', $this->member->propertyMembers()->select('property_id'))->exists(), 403);
        }
    }

    public function roles(array $ids): Collection
    {
        $roles = Role::where('guard_name', 'web')->whereIn('ulid', $ids)->with('permissions')->get();
        abort_unless($roles->count() === count($ids), 404);
        $this->checkRoles($roles);

        return $roles;
    }

    public function record(string $event, Model $subject, array $metadata = [], ?Property $property = null, array $old = [], array $new = []): void
    {
        ActivityLog::record($event, $this->actor, $subject, $this->tenant->id, $property?->id, $old, $new, $metadata);
    }

    public static function only(Request $request, array $keys): void
    {
        $extra = array_diff(array_keys($request->all()), $keys);
        if ($extra) {
            throw ValidationException::withMessages(array_fill_keys($extra, ['Unexpected field.']));
        }
    }

    /** Returns a LIKE pattern for the optional `search` parameter of a list. */
    public static function search(Request $request): ?string
    {
        $term = $request->validate(['search' => ['sometimes', 'required', 'string', 'max:100']])['search'] ?? null;

        return $term === null ? null : '%'.$term.'%';
    }

    public static function pageSize(Request $request): int
    {
        $request->validate(['per_page' => ['sometimes', 'integer', 'between:1,100'], 'page' => ['sometimes', 'integer', 'min:1']]);

        return $request->integer('per_page', 20);
    }
}
