<?php

namespace App\Actions\Report;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\ChargeKind;
use App\Enums\PaymentKind;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\BookingCharge;
use App\Models\Payment;
use App\Models\Unit;
use App\Support\StayReport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsAction;

/** Occupancy and revenue of one month, within the units that the person may see. */
class ShowMonthlyReport
{
    use AsAction;

    /** The chosen month and the ones before it, to compare. */
    private const MONTHS = 6;

    public function asController(Request $request): JsonResponse
    {
        $access = WorkspaceAccess::current($request);
        $data = $request->validate([
            'month' => ['sometimes', 'required', 'date_format:Y-m', 'after_or_equal:2020-01', 'before_or_equal:2099-12'],
            'filter.unit_id' => ['sometimes', 'integer', 'min:1'],
            'filter.property_id' => ['sometimes', 'ulid'],
        ]);
        $timezone = $access->tenant->timezone;
        $month = CarbonImmutable::parse(($data['month'] ?? now($timezone)->format('Y-m')).'-01');
        $months = array_map(fn (int $back) => $month->subMonths($back), range(self::MONTHS - 1, 0));
        [$first, $from, $until] = [$months[0]->toDateString(), $month->toDateString(), $month->addMonth()->toDateString()];

        $units = $access->visibility()->units()
            ->when($data['filter']['unit_id'] ?? null, fn (Builder $query, int $id) => $query->whereKey($id))
            ->when($data['filter']['property_id'] ?? null, fn (Builder $query, string $id) => $query->whereHas('property', fn (Builder $properties) => $properties->where('ulid', $id)))
            ->with('property:id,ulid,timezone')->orderBy('id')->get();
        $bookings = Booking::query()->whereIn('unit_id', $units->modelKeys())->whereIn('status', StayReport::STATUSES)
            ->whereDate('check_in', '<', $until)->whereDate('check_out', '>', $first)->withMoney()->orderBy('check_in')->orderBy('id')->get();
        $currency = $access->tenant->currency_code;
        $report = new StayReport($units, $bookings, $first, $until, $currency);
        $staying = $report->staying($from, $until);

        return response()->json(['data' => [
            'month' => $month->format('Y-m'),
            'currency_code' => $currency,
            'summary' => $report->totals($from, $until),
            'history' => array_map(fn (CarbonImmutable $each) => ['month' => $each->format('Y-m'), ...$report->totals($each->toDateString(), $each->addMonth()->toDateString())], $months),
            'sources' => $report->sources($from, $until),
            'units' => $units->map(fn (Unit $unit) => [
                'unit_id' => $unit->id, 'unit_name' => $unit->name, 'property_id' => $unit->property?->ulid, 'is_published' => $unit->is_published,
                ...$report->totals($from, $until, new Collection([$unit])),
            ]),
            'charges' => $this->charges($units, $from, $until, $currency),
            'payments' => $this->payments($units, $month->shiftTimezone($timezone), $currency),
            'unpaid' => $this->unpaid($staying->where('currency_code', $currency), $access->can('bookings.view')),
            // Stays whose price is left out above, because the workspace now uses another currency.
            'other_currency_bookings' => $staying->where('currency_code', '!=', $currency)->count(),
        ]]);
    }

    /**
     * Extras of the month, apart from the room revenue. Everything outside the villa's list is one row.
     *
     * @param  Collection<int, Unit>  $units
     * @return array{total: int, services: list<array{service_id: ?string, name: ?string, quantity: int, amount: int}>}
     */
    private function charges(Collection $units, string $from, string $until, string $currency): array
    {
        $lines = BookingCharge::query()->where('kind', ChargeKind::Charge)->whereDate('charged_on', '>=', $from)->whereDate('charged_on', '<', $until)
            ->whereIn('booking_id', Booking::query()->whereIn('unit_id', $units->modelKeys())->whereIn('status', StayReport::STATUSES)->where('currency_code', $currency)->select('id'))
            ->with('service:id,ulid,name')->get(['id', 'service_id', 'quantity', 'amount']);

        return [
            'total' => $lines->sum('amount'),
            'services' => $lines->groupBy('service_id')->map(fn (Collection $group) => [
                'service_id' => $group->first()->service?->ulid, 'name' => $group->first()->service?->name, 'quantity' => $group->sum('quantity'), 'amount' => $group->sum('amount'),
            ])->sortByDesc('amount')->values()->all(),
        ];
    }

    /**
     * Money that moved in the month, for any stay. It says nothing about the revenue of the month.
     *
     * @param  Collection<int, Unit>  $units
     * @return array{received: int, refunded: int, net: int}
     */
    private function payments(Collection $units, CarbonImmutable $month, string $currency): array
    {
        $sums = Payment::query()->whereIn('booking_id', Booking::query()->whereIn('unit_id', $units->modelKeys())->select('id'))
            ->where('status', PaymentStatus::PAID)->where('currency_code', $currency)
            ->where('paid_at', '>=', $month->utc())->where('paid_at', '<', $month->addMonth()->utc())
            ->groupBy('kind')->selectRaw('kind, sum(amount) as total')->toBase()->pluck('total', 'kind');
        $received = (int) ($sums[PaymentKind::Payment->value] ?? 0);
        $refunded = (int) ($sums[PaymentKind::Refund->value] ?? 0);

        return ['received' => $received, 'refunded' => $refunded, 'net' => $received - $refunded];
    }

    /**
     * What guests of the month still have to pay for their whole stay.
     *
     * @param  Collection<int, Booking>  $bookings
     * @return array{total: int, bookings: list<array<string, mixed>>}
     */
    private function unpaid(Collection $bookings, bool $named): array
    {
        $due = $bookings->filter(fn (Booking $booking) => $booking->money()['balance_due'] > 0);

        return [
            'total' => $due->sum(fn (Booking $booking) => $booking->money()['balance_due']),
            'bookings' => $due->map(fn (Booking $booking) => [
                'booking_id' => $named ? $booking->id : null, 'booking_code' => $named ? $booking->booking_code : null, 'guest_name' => $named ? $booking->guest_name : null,
                'unit_id' => $booking->unit_id, 'check_in' => $booking->check_in->toDateString(), 'check_out' => $booking->check_out->toDateString(),
                'total_price' => $booking->total_price, 'charges' => $booking->money()['charges'], 'balance_due' => $booking->money()['balance_due'],
            ])->values()->all(),
        ];
    }
}
