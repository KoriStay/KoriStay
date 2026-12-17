<?php

namespace App\Support;

use App\Enums\PropertyAccess;
use App\Enums\TenantMemberStatus;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\Property;
use App\Models\TenantMember;
use App\Models\Unit;
use App\Models\UnitOccupancy;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** ERP queries keep the tenant scope and narrow it before lookup, pagination or locking. */
final class PropertyVisibility
{
    private function __construct(private readonly ?TenantMember $restricted) {}

    public static function current(): self
    {
        return self::forActor(request()->user(), request()->attributes->get('membership'));
    }

    public static function forActor(User $user, ?TenantMember $member): self
    {
        if ($user->is_super_admin) {
            return new self(null);
        }
        abort_unless($member && $member->tenant_id === app(TenantContext::class)->id()
            && $member->user_id === $user->id && $member->status === TenantMemberStatus::Active, 403);

        return new self($member->is_owner || $member->property_access === PropertyAccess::All ? null : $member);
    }

    public function all(): bool
    {
        return $this->restricted === null;
    }

    public function properties(): Builder
    {
        $query = Property::query();
        if ($this->restricted) {
            $query->whereIn('id', $this->restricted->propertyMembers()->select('property_id'));
        }

        return $query;
    }

    public function units(): Builder
    {
        $query = Unit::query();
        if ($this->restricted) {
            $query->whereIn('property_id', $this->properties()->select('id'));
        }

        return $query;
    }

    public function activityLogs(): Builder
    {
        $query = ActivityLog::query();
        if ($this->restricted) {
            // Tenant-wide and multi-location changes cannot be safely shown in a single location.
            $query->whereIn('property_id', $this->properties()->select('id'));
        }

        return $query;
    }

    public function occupancies(): Builder
    {
        $query = UnitOccupancy::query();
        if ($this->restricted) {
            $query->whereIn('unit_id', $this->units()->select('id'));
        }

        return $query;
    }

    public function bookings(): Builder
    {
        $query = Booking::query();
        if ($this->restricted) {
            $query->whereIn('unit_id', $this->units()->select('id'));
        }

        return $query;
    }
}
