<?php

namespace App\Actions\Housekeeping;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\BookingStatus;
use App\Enums\UnitCondition;
use App\Http\Resources\HousekeepingResource;
use App\Models\Booking;
use App\Models\HousekeepingStatus;
use App\Models\Unit;
use App\Support\PropertyVisibility;
use App\Support\UnitCalendar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Lorisleiva\Actions\Concerns\AsAction;

/** How ready each unit is, with the guest who is in it and the one who comes next. */
class ManageHousekeeping
{
    use AsAction;

    /** Going back to cleaning within this time is an undo or a forgotten corner, so the starting time stays. */
    private const RESUME_MINUTES = 10;

    public function asController(Request $request, ?int $unit = null): HousekeepingResource|AnonymousResourceCollection
    {
        return $unit === null ? $this->list($request) : $this->change($request, $unit);
    }

    private function list(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['filter.unit_id' => ['sometimes', 'integer', 'min:1'], 'filter.property_id' => ['sometimes', 'ulid']])['filter'] ?? [];
        $query = self::units(PropertyVisibility::current());
        if (isset($filters['unit_id'])) {
            $query->whereKey($filters['unit_id']);
        }
        if (isset($filters['property_id'])) {
            $query->whereHas('property', fn (Builder $properties) => $properties->where('ulid', $filters['property_id']));
        }
        $page = $query->orderBy('id')->paginate(WorkspaceAccess::pageSize($request))->withQueryString();
        self::withStays($page->getCollection());

        return HousekeepingResource::collection($page);
    }

    private function change(Request $request, int $id): HousekeepingResource
    {
        WorkspaceAccess::only($request, ['status']);
        $status = UnitCondition::from($request->validate(['status' => ['required', Rule::enum(UnitCondition::class)]])['status']);

        return WorkspaceAccess::change($request, 'housekeeping.update', function (WorkspaceAccess $access) use ($id, $status) {
            $unit = self::units($access->visibility())->findOrFail($id);
            self::withStays($unit->newCollection([$unit]));
            // On the last day the room may be empty before the front desk records the check-out.
            $until = $unit->guest?->check_out->toDateString();
            abort_if($until > UnitCalendar::today($unit), 409, "A guest is staying here until {$until}.");

            $row = $unit->housekeeping ?? (new HousekeepingStatus)->forceFill(['unit_id' => $unit->id]);
            $before = $row->status ?? UnitCondition::Ready;
            if ($status !== $before) {
                $row->forceFill(['status' => $status, 'updated_by' => $access->actor->id, ...$this->times($row, $status)])->save();
                $access->record('housekeeping.status_changed', $unit, property: $unit->property,
                    old: ['unit' => $unit->id, 'status' => $before->value], new: ['unit' => $unit->id, 'status' => $status->value]);
            }

            return new HousekeepingResource($unit->setRelation('housekeeping', $row->exists ? $row->load('updater:id,ulid,name') : null));
        });
    }

    /** @return array<string, mixed> */
    private function times(HousekeepingStatus $row, UnitCondition $status): array
    {
        return match ($status) {
            UnitCondition::Dirty => ['started_at' => null, 'cleaned_at' => null],
            UnitCondition::Cleaning => [
                'started_at' => $row->started_at !== null && $row->cleaned_at?->gt(now()->subMinutes(self::RESUME_MINUTES)) ? $row->started_at : now(),
                'cleaned_at' => null,
            ],
            // Preparing a clean unit for the guest is not cleaning it again.
            default => ['cleaned_at' => $row->cleaned_at ?? now()],
        };
    }

    private static function units(PropertyVisibility $scope): Builder
    {
        return $scope->units()->select(['id', 'tenant_id', 'name', 'property_id'])
            ->with(['property:id,ulid,timezone,check_in_time,check_out_time', 'housekeeping.updater:id,ulid,name'])
            ->withCount(['maintenanceReports as open_reports_count' => fn (Builder $reports) => $reports->whereNull('resolved_at')]);
    }

    /**
     * @param  Collection<int, Unit>  $units
     * @return Collection<int, Unit>
     */
    private static function withStays(Collection $units): Collection
    {
        $columns = ['id', 'tenant_id', 'unit_id', 'booking_code', 'guest_name', 'status', 'check_in', 'check_out'];
        // The latest one, when the front desk forgot to check out the guest before.
        $guests = Booking::query()->whereIn('unit_id', $units->modelKeys())->where('status', BookingStatus::CHECKED_IN)
            ->orderBy('check_in')->orderBy('id')->get($columns)->keyBy('unit_id');
        // Today differs per property. Someone who is late still counts as the next guest.
        $coming = Booking::query()->select('id')->selectRaw('row_number() over (partition by unit_id order by check_in, id) as place')
            ->whereIn('status', [BookingStatus::PENDING, BookingStatus::CONFIRMED])
            ->where(function (Builder $query) use ($units) {
                $query->whereRaw('1 = 0');
                foreach ($units->groupBy(UnitCalendar::today(...)) as $today => $group) {
                    $query->orWhere(fn (Builder $stays) => $stays->whereIn('unit_id', $group->modelKeys())->whereDate('check_out', '>', $today));
                }
            });
        $next = Booking::query()->whereIn('id', DB::query()->fromSub($coming, 'coming')->where('place', 1)->select('id'))->get($columns)->keyBy('unit_id');

        return $units->each(fn (Unit $unit) => $unit->setRelation('guest', $guests->get($unit->id))->setRelation('nextStay', $next->get($unit->id)));
    }
}
