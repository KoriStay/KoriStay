<?php

namespace App\Support;

use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\OccupancyKind;
use App\Models\Booking;
use App\Models\Unit;
use App\Models\UnitOccupancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Occupancy and room revenue by night. A night is
 * - occupied when a confirmed, checked in or completed stay has it. Its price counts for that night, whenever it was paid;
 * - closed when staff blocked it, and then nobody could book it;
 * - taken by another site when its calendar closed it. That may be a guest or not, so it is only counted apart.
 */
final class StayReport
{
    /** Stays that count. */
    public const STATUSES = [BookingStatus::CONFIRMED, BookingStatus::CHECKED_IN, BookingStatus::COMPLETED];

    /** @var array<int, array<string, int>> Room revenue by unit and night */
    private array $sold = [];

    /** @var array<int, array<string, true>> */
    private array $closed = [];

    /** @var array<int, array<string, true>> */
    private array $external = [];

    /** @var array<int, string> The first night a unit could be booked */
    private array $since = [];

    /**
     * @param  Collection<int, Unit>  $units  With their property
     * @param  Collection<int, Booking>  $bookings  Every counted stay of these units from $from up to, not including, $until
     */
    public function __construct(private readonly Collection $units, private readonly Collection $bookings, private readonly string $from, private readonly string $until, private readonly string $currency)
    {
        foreach ($units as $unit) {
            $this->since[$unit->id] = $unit->created_at?->setTimezone($unit->property?->timezone ?? Booking::LOCAL_TIMEZONE)->toDateString() ?? '';
        }
        foreach ($bookings as $booking) {
            foreach ($this->nights($booking) as $night => $price) {
                // A guest who left early can make room for another one in the same night.
                $this->sold[$booking->unit_id][$night] = ($this->sold[$booking->unit_id][$night] ?? 0) + $price;
            }
        }
        $ranges = UnitOccupancy::query()->whereIn('unit_id', $units->modelKeys())->where('kind', '!=', OccupancyKind::Booking)
            ->touching($from, $until)->get(['unit_id', 'kind', 'starts_on', 'ends_on']);
        foreach ($ranges as $range) {
            foreach ($this->dates($range->starts_on->toDateString(), $range->ends_on->toDateString()) as $night) {
                if ($range->kind === OccupancyKind::Block) {
                    $this->closed[$range->unit_id][$night] = true;
                } else {
                    $this->external[$range->unit_id][$night] = true;
                }
            }
        }
    }

    /**
     * @param  Collection<int, Unit>|null  $units  All of them by default
     * @return array{available_nights: int, occupied_nights: int, closed_nights: int, external_nights: int, revenue: int, occupancy: ?float, average_rate: ?int, revenue_per_available: ?int}
     */
    public function totals(string $from, string $until, ?Collection $units = null): array
    {
        $available = $occupied = $closed = $external = $revenue = 0;
        $nights = $this->dates($from, $until);
        foreach ($units ?? $this->units as $unit) {
            foreach ($nights as $night) {
                if (isset($this->sold[$unit->id][$night])) {
                    $available++;
                    $occupied++;
                    $revenue += $this->sold[$unit->id][$night];
                } elseif ($unit->is_published && $night >= $this->since[$unit->id]) {
                    // Units that are not on sale count only for the nights that staff booked.
                    if (isset($this->closed[$unit->id][$night])) {
                        $closed++;
                    } else {
                        $available++;
                        $external += (int) isset($this->external[$unit->id][$night]);
                    }
                }
            }
        }

        return [
            'available_nights' => $available, 'occupied_nights' => $occupied, 'closed_nights' => $closed, 'external_nights' => $external, 'revenue' => $revenue,
            'occupancy' => $available ? round($occupied / $available, 4) : null,
            'average_rate' => $occupied ? (int) round($revenue / $occupied) : null,
            'revenue_per_available' => $available ? (int) round($revenue / $available) : null,
        ];
    }

    /** @return list<array{source: string, bookings: int, nights: int, revenue: int}> */
    public function sources(string $from, string $until): array
    {
        $rows = [];
        foreach (BookingSource::cases() as $source) {
            $rows[$source->value] = ['source' => $source->value, 'bookings' => 0, 'nights' => 0, 'revenue' => 0];
        }
        foreach ($this->staying($from, $until) as $booking) {
            $nights = array_filter($this->nights($booking), fn (string $night) => $night >= $from && $night < $until, ARRAY_FILTER_USE_KEY);
            $row = &$rows[$booking->source->value];
            $row['bookings']++;
            $row['nights'] += count($nights);
            $row['revenue'] += array_sum($nights);
            unset($row);
        }

        return array_values($rows);
    }

    /** @return Collection<int, Booking> Stays with a night in the period */
    public function staying(string $from, string $until): Collection
    {
        return $this->bookings->filter(fn (Booking $booking) => $booking->check_in->toDateString() < $until && $booking->check_out->toDateString() > $from)->values();
    }

    /** @return array<string, int> Price by night. Another currency than the workspace has now cannot be added up. */
    private function nights(Booking $booking): array
    {
        $prices = $booking->currency_code === $this->currency ? array_column($booking->nightly_rates ?? [], 'price', 'date') : [];
        $nights = [];
        foreach ($this->dates($booking->check_in->toDateString(), $booking->check_out->toDateString()) as $night) {
            $nights[$night] = $prices[$night] ?? 0;
        }

        return $nights;
    }

    /** @return list<string> Nights of a range that fall in the report. The last day is not a night. */
    private function dates(string $from, string $until): array
    {
        $dates = [];
        $until = min($until, $this->until);
        for ($day = CarbonImmutable::parse(max($from, $this->from)); $day->toDateString() < $until; $day = $day->addDay()) {
            $dates[] = $day->toDateString();
        }

        return $dates;
    }
}
