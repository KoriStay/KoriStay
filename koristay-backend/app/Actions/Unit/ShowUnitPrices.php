<?php

namespace App\Actions\Unit;

use App\Models\Unit;
use App\Support\PropertyVisibility;
use App\Support\StayPricing;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\ActionRequest;
use Lorisleiva\Actions\Concerns\AsAction;

class ShowUnitPrices
{
    use AsAction;

    public const MAX_DAYS = 400;

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        // A quote names the stay, a calendar names the days to show.
        return request()->routeIs('*.quote') ? [
            'check_in' => ['required', 'date_format:Y-m-d'],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
        ] : [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * What a stay or each night costs, from the same calculation a booking uses. Visitors only get published
     * units, staff any unit of their properties.
     */
    public function asController(ActionRequest $request, int $unit): JsonResponse
    {
        $data = $request->validated();
        $quote = $request->routeIs('*.quote');
        $first = $data[$quote ? 'check_in' : 'from'];
        $last = $data[$quote ? 'check_out' : 'to'];
        if ($last > CarbonImmutable::parse($first)->addDays(self::MAX_DAYS)->toDateString()) {
            throw ValidationException::withMessages([$quote ? 'check_out' : 'to' => ['The range can cover at most '.self::MAX_DAYS.' days.']]);
        }

        $model = $request->is('api/public/*')
            ? Unit::query()->where('is_published', true)->findOrFail($unit)
            : PropertyVisibility::current()->units()->findOrFail($unit);
        $currency = app(TenantContext::class)->get()->currency_code;

        if (! $quote) {
            return response()->json(['data' => ['unit_id' => $model->id, 'currency_code' => $currency, 'days' => StayPricing::calendar($model, $first, $last)]]);
        }
        $price = StayPricing::quote($model, $first, $last);

        return response()->json(['data' => [
            'unit_id' => $model->id,
            'check_in' => $first,
            'check_out' => $last,
            'currency_code' => $currency,
            'nights' => $price['nights'],
            'total_price' => $price['total'],
            'min_nights' => $price['min_nights'],
            // Staff can still record a shorter stay. The villa website cannot.
            'meets_min_nights' => count($price['nights']) >= $price['min_nights'],
        ]]);
    }
}
