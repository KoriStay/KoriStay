<?php

namespace App\Actions\Availability;

use App\Models\Unit;
use App\Models\UnitOccupancy;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ShowUnitAvailability
{
    use AsAction;

    public const MAX_DAYS = 400;

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * Dates a guest cannot book on a villa website. Only the ranges are returned, never who holds them or why.
     * end_date is the first day the unit is free again, so a stay may start on it.
     */
    public function asController(ActionRequest $request, int $unit): JsonResponse
    {
        ['from' => $from, 'to' => $to] = $request->validated();
        if ($to > CarbonImmutable::parse($from)->addDays(self::MAX_DAYS)->toDateString()) {
            throw ValidationException::withMessages(['to' => ['The range can cover at most '.self::MAX_DAYS.' days.']]);
        }

        $model = Unit::query()->where('is_published', true)->findOrFail($unit);
        $ranges = UnitOccupancy::query()->where('unit_id', $model->id)
            ->touching($from, CarbonImmutable::parse($to)->addDay()->toDateString())
            ->orderBy('starts_on')->get(['starts_on', 'ends_on']);

        return response()->json(['data' => [
            'unit_id' => $model->id,
            'from' => $from,
            'to' => $to,
            'unavailable' => $ranges->map(fn (UnitOccupancy $range) => [
                'start_date' => $range->starts_on->toDateString(),
                'end_date' => $range->ends_on->toDateString(),
            ]),
        ]]);
    }
}
