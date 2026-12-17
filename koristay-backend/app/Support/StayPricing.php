<?php

namespace App\Support;

use App\Enums\RateKind;
use App\Models\Scopes\TenantScope;
use App\Models\Unit;
use App\Models\UnitRate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The one place a night is priced, for the villa website, staff and quotes alike.
 * A night takes the first price that applies: special dates, then a season, then the unit itself.
 */
final class StayPricing
{
    /**
     * Nights that count as weekend, as ISO weekdays of the night's date: Friday and Saturday.
     */
    public const WEEKEND = [5, 6];

    /**
     * Each date from $first to $last with its price and the minimum stay for a guest arriving that day.
     *
     * @return array<int, array{date: string, price: int, weekend: bool, min_nights: int}>
     */
    public static function calendar(Unit $unit, string $first, string $last): array
    {
        // Read by unit, because jobs and seeders price without a tenant context.
        $rates = UnitRate::withoutGlobalScope(TenantScope::class)->where('unit_id', $unit->id)->covering($first, $last)
            ->orderBy('starts_on')->get()->groupBy(fn (UnitRate $rate) => $rate->kind->value);
        $days = [];

        for ($day = CarbonImmutable::parse($first); $day->toDateString() <= $last; $day = $day->addDay()) {
            $date = $day->toDateString();
            $special = self::on($rates->get(RateKind::Special->value), $date);
            $season = self::on($rates->get(RateKind::Season->value), $date);
            $rate = $special ?? $season;
            $weekend = in_array($day->dayOfWeekIso, self::WEEKEND, true);

            $days[] = [
                'date' => $date,
                'price' => $rate
                    ? ($weekend ? $rate->weekend_price ?? $rate->price : $rate->price)
                    : ($weekend ? $unit->weekend_price ?? $unit->base_price : $unit->base_price),
                'weekend' => $weekend,
                // A minimum belongs to the day of arrival. Special dates without one fall back to their season.
                'min_nights' => $special?->min_nights ?? $season?->min_nights ?? $unit->min_nights ?? 1,
            ];
        }

        return $days;
    }

    /**
     * The price of a stay. check_out is not a night, so it is left out.
     *
     * @return array{nights: array<int, array{date: string, price: int}>, total: int, min_nights: int}
     */
    public static function quote(Unit $unit, string $checkIn, string $checkOut): array
    {
        $days = self::calendar($unit, $checkIn, CarbonImmutable::parse($checkOut)->subDay()->toDateString());
        $nights = array_map(fn (array $day) => ['date' => $day['date'], 'price' => $day['price']], $days);

        return ['nights' => $nights, 'total' => array_sum(array_column($nights, 'price')), 'min_nights' => $days[0]['min_nights']];
    }

    private static function on(?Collection $rates, string $date): ?UnitRate
    {
        return $rates?->first(fn (UnitRate $rate) => $rate->starts_on->toDateString() <= $date && $rate->ends_on->toDateString() >= $date);
    }
}
