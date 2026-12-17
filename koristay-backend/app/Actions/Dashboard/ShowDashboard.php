<?php

namespace App\Actions\Dashboard;

use App\Enums\BookingStatus;
use App\Enums\ProofStatus;
use App\Enums\PropertyStatus;
use App\Models\Unit;
use App\Support\PropertyVisibility;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;

class ShowDashboard
{
    use AsAction;

    /**
     * Every figure follows the caller's property scope, and a section is null without its view permission.
     * "Today" is each property's own calendar day. Units without a property use the workspace time zone.
     */
    public function asController(Request $request, TenantContext $context): JsonResponse
    {
        $user = $request->user();
        $full = $user->is_super_admin || $request->attributes->get('membership')?->is_owner;
        $granted = $full ? [] : $user->getPermissionsViaRoles()->pluck('name')->all();
        $can = fn (string $permission): bool => $full || in_array($permission, $granted, true);

        $scope = PropertyVisibility::current();
        $fallback = $context->get()->timezone;
        $properties = $scope->properties()->toBase()->orderBy('id')->get(['id', 'timezone', 'status']);
        $zones = $properties->groupBy('timezone')->map(fn (Collection $group) => $group->pluck('id')->all())->all();
        if ($scope->all()) {
            $zones[$fallback] ??= [];
        }
        $units = $can('units.view') || $can('bookings.view') ? $this->units($scope) : null;

        return response()->json(['data' => [
            'generated_at' => now()->toISOString(),
            'today' => collect($zones)->keys()->sort()->values()
                ->map(fn (string $zone) => ['timezone' => $zone, 'date' => now($zone)->toDateString()]),
            'properties' => $can('properties.view') ? [
                'total' => $properties->count(),
                'active' => $properties->where('status', PropertyStatus::Active->value)->count(),
            ] : null,
            'units' => $can('units.view') ? $units : null,
            'bookings' => $can('bookings.view') ? $this->bookings($scope, $zones, $fallback, $units['total']) : null,
        ]]);
    }

    /**
     * @return array{total: int, published: int}
     */
    private function units(PropertyVisibility $scope): array
    {
        $row = $scope->units()->toBase()
            ->selectRaw('count(*) as total, count(case when is_published then 1 end) as published')->first();

        return ['total' => (int) $row->total, 'published' => (int) $row->published];
    }

    /**
     * One aggregate query per time zone, because the local date differs between them.
     *
     * @param  array<string, array<int, int>>  $zones  property ids by time zone
     * @return array<string, int|float|null>
     */
    private function bookings(PropertyVisibility $scope, array $zones, string $fallback, int $unitTotal): array
    {
        $pending = BookingStatus::PENDING->value;
        $confirmed = BookingStatus::CONFIRMED->value;
        $checkedIn = BookingStatus::CHECKED_IN->value;
        $completed = BookingStatus::COMPLETED->value;
        $totals = array_fill_keys(['pending', 'arrivals_today', 'arrivals_waiting', 'departures_today', 'departures_waiting', 'in_house', 'occupied_units'], 0);

        foreach ($zones as $zone => $propertyIds) {
            $today = now($zone)->toDateString();
            $unitIds = Unit::query()->select('id')->where(function ($units) use ($scope, $propertyIds, $zone, $fallback) {
                $units->whereIn('property_id', $propertyIds);
                if ($scope->all() && $zone === $fallback) {
                    $units->orWhereNull('property_id');
                }
            });

            // date() keeps the comparison valid on SQLite, which stores date columns as date-time text.
            $row = $scope->bookings()->whereIn('unit_id', $unitIds)
                ->where(fn ($bookings) => $bookings->whereIn('status', [$pending, $checkedIn])
                    ->orWhere(fn ($stays) => $stays->whereIn('status', [$confirmed, $completed])
                        ->whereDate('check_in', '<=', $today)->whereDate('check_out', '>=', $today)))
                ->toBase()
                ->selectRaw(<<<'SQL'
                    count(case when status = ? then 1 end) as pending,
                    count(case when status in (?, ?) and date(check_in) = ? then 1 end) as arrivals_today,
                    count(case when status = ? and date(check_in) = ? then 1 end) as arrivals_waiting,
                    count(case when status in (?, ?) and date(check_out) = ? then 1 end) as departures_today,
                    count(case when status = ? and date(check_out) = ? then 1 end) as departures_waiting,
                    count(case when status = ? then 1 end) as in_house,
                    count(distinct case when status in (?, ?) and date(check_in) <= ? and date(check_out) > ? then unit_id end) as occupied_units
                    SQL, [
                    $pending,
                    $confirmed, $checkedIn, $today,
                    $confirmed, $today,
                    $checkedIn, $completed, $today,
                    $checkedIn, $today,
                    $checkedIn,
                    $confirmed, $checkedIn, $today, $today,
                ])->first();

            foreach ($totals as $key => $value) {
                $totals[$key] = $value + (int) $row->{$key};
            }
        }

        // Transfer proofs that staff still have to answer.
        $totals['proofs_waiting'] = $scope->bookings()->where('status', $pending)
            ->whereHas('transferProofs', fn ($proofs) => $proofs->where('status', ProofStatus::Submitted))->count();

        return [...$totals, 'occupancy_rate' => $unitTotal > 0 ? round($totals['occupied_units'] / $unitTotal, 4) : null];
    }
}
