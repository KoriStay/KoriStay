<?php

namespace App\Actions\Unit;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\RateKind;
use App\Http\Resources\UnitRateResource;
use App\Models\Unit;
use App\Models\UnitRate;
use App\Support\EmailText;
use App\Support\PropertyVisibility;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

class ManageUnitRates
{
    use AsAction;

    /**
     * Prices set here apply to bookings made from now on. Existing bookings keep the price of every night.
     * Routes pass either the unit, to list or add, or the rate, to change or remove.
     */
    public function asController(Request $request, int|string $target): AnonymousResourceCollection|UnitRateResource|Response
    {
        if ($request->isMethod('get')) {
            $unit = PropertyVisibility::current()->units()->findOrFail((int) $target);

            return UnitRateResource::collection($unit->rates()->orderBy('starts_on')->orderBy('id')->get());
        }

        return WorkspaceAccess::change($request, 'units.update', function (WorkspaceAccess $access) use ($request, $target) {
            $units = $access->visibility()->units();
            if ($request->isMethod('post')) {
                // Locking the unit makes two rates for it wait for each other.
                $unit = $units->lockForUpdate()->findOrFail((int) $target);
                $rate = (new UnitRate)->forceFill(['unit_id' => $unit->id])->setRelation('unit', $unit);
            } else {
                $rate = UnitRate::query()->whereIn('unit_id', $units->select('id'))->where('ulid', $target)->with('unit:id,property_id')->lockForUpdate()->firstOrFail();
                $unit = Unit::query()->lockForUpdate()->findOrFail($rate->unit_id);
            }

            if ($request->isMethod('delete')) {
                WorkspaceAccess::only($request, []);
                $rate->delete();
                $this->log($access, 'rate.deleted', $unit, $rate, old: $this->state($rate));

                return response()->noContent();
            }

            $rules = $this->rateRules($rate->exists);
            WorkspaceAccess::only($request, array_keys($rules));
            $data = $request->validate($rules);
            if (! $data) {
                throw ValidationException::withMessages(['rate' => ['Provide at least one field.']]);
            }

            $old = $rate->exists ? $this->state($rate) : [];
            if (isset($data['kind'])) {
                $rate->kind = RateKind::from($data['kind']);
            }
            $rate->fill([
                'starts_on' => $data['start_date'] ?? $rate->starts_on,
                'ends_on' => $data['end_date'] ?? $rate->ends_on,
                ...Arr::only($data, ['name', 'price', 'weekend_price', 'min_nights']),
            ]);
            $first = $rate->starts_on->toDateString();
            $last = $rate->ends_on->toDateString();
            if ($last < $first) {
                throw ValidationException::withMessages(['end_date' => ['The end date cannot be before the start date.']]);
            }
            if (UnitRate::query()->where('unit_id', $unit->id)->where('kind', $rate->kind)->covering($first, $last)
                ->when($rate->exists, fn ($rates) => $rates->whereKeyNot($rate->getKey()))->exists()) {
                $this->conflict();
            }

            $created = ! $rate->exists;
            if ($created || $rate->isDirty()) {
                try {
                    $rate->save();
                } catch (QueryException $exception) {
                    if ($exception->getCode() === '23P01') {
                        $this->conflict($exception);
                    }

                    throw $exception;
                }
                $new = $this->state($rate);
                $changed = $created ? array_keys($new) : array_keys(array_filter($new, fn ($value, $key) => $value !== $old[$key], ARRAY_FILTER_USE_BOTH));
                $this->log($access, $created ? 'rate.created' : 'rate.updated', $unit, $rate, Arr::only($old, $changed), Arr::only($new, $changed), ['fields' => array_keys($data)]);
            }

            return new UnitRateResource($rate);
        });
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rateRules(bool $exists): array
    {
        $required = $exists ? ['sometimes', 'required'] : ['required'];

        return [
            // A season cannot turn into special dates later. Remove it and add the other.
            ...($exists ? [] : ['kind' => ['required', Rule::enum(RateKind::class)]]),
            'name' => [...$required, 'string', 'max:100', EmailText::NO_WEB_ADDRESS],
            'start_date' => [...$required, 'date_format:Y-m-d'],
            'end_date' => [...$required, 'date_format:Y-m-d'],
            'price' => [...$required, 'integer', 'min:0', 'max:999999999999'],
            'weekend_price' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:999999999999'],
            'min_nights' => ['sometimes', 'nullable', 'integer', 'between:1,365'],
        ];
    }

    private function conflict(?QueryException $previous = null): never
    {
        $message = 'Another rate of the same kind already covers some of these dates.';

        throw new HttpResponseException(response()->json(['message' => $message, 'errors' => ['start_date' => [$message]]], 409), $previous);
    }

    /**
     * @return array<string, mixed>
     */
    private function state(UnitRate $rate): array
    {
        return [
            'kind' => $rate->kind->value,
            'start_date' => $rate->starts_on->toDateString(),
            'end_date' => $rate->ends_on->toDateString(),
            'price' => $rate->price,
            'weekend_price' => $rate->weekend_price,
            'min_nights' => $rate->min_nights,
        ];
    }

    private function log(WorkspaceAccess $access, string $event, Unit $unit, UnitRate $rate, array $old = [], array $new = [], array $metadata = []): void
    {
        $access->record($event, $rate, $metadata, $unit->property()->first(), $old, $new);
    }
}
