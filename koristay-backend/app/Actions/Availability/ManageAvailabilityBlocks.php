<?php

namespace App\Actions\Availability;

use App\Actions\Access\WorkspaceAccess;
use App\Actions\Booking\CancelExpiredPendingBookings;
use App\Enums\BlockReason;
use App\Enums\OccupancyKind;
use App\Http\Resources\AvailabilityBlockResource;
use App\Models\UnitOccupancy;
use App\Support\PropertyVisibility;
use App\Support\UnitCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

class ManageAvailabilityBlocks
{
    use AsAction;

    /**
     * A block is for repairs or the owner's own stay, not for closing a unit for good.
     */
    public const MAX_NIGHTS = 366;

    private const UNIT = ['unit:id,name,property_id', 'unit.property:id,ulid'];

    public function asController(Request $request, ?string $block = null): AvailabilityBlockResource|AnonymousResourceCollection|Response
    {
        if ($request->isMethod('get')) {
            return $this->list($request);
        }

        return WorkspaceAccess::change($request, 'availability.manage', function (WorkspaceAccess $access) use ($request, $block) {
            $scope = $access->visibility();
            // Ranges that belong to a booking or another calendar are not edited here.
            $model = $block === null ? new UnitOccupancy : $scope->occupancies()->where('kind', OccupancyKind::Block)
                ->where('ulid', $block)->with(self::UNIT)->lockForUpdate()->firstOrFail();

            if ($request->isMethod('delete')) {
                WorkspaceAccess::only($request, []);
                $model->delete();
                UnitCalendar::settle($model->unit_id);
                $access->record('block.deleted', $model, property: $model->unit->property, old: $this->state($model));

                return response()->noContent();
            }

            $rules = $this->blockRules($model->exists);
            WorkspaceAccess::only($request, array_keys($rules));
            $data = $request->validate($rules);
            if (! $data) {
                throw ValidationException::withMessages(['block' => ['Provide at least one field.']]);
            }

            if (! $model->exists) {
                // Locking the unit makes two blocks for the same unit wait for each other.
                $unit = $scope->units()->with('property:id,ulid')->lockForUpdate()->find($data['unit_id']);
                if (! $unit) {
                    throw ValidationException::withMessages(['unit_id' => ['The selected unit is invalid.']]);
                }
                CancelExpiredPendingBookings::run($unit);
                $model->forceFill(['unit_id' => $unit->id, 'kind' => OccupancyKind::Block, 'created_by' => $access->actor->id])
                    ->setRelation('unit', $unit);
            }
            $old = $model->exists ? $this->state($model) : [];
            $model->fill([
                'starts_on' => $data['start_date'] ?? $model->starts_on,
                'ends_on' => $data['end_date'] ?? $model->ends_on,
                ...Arr::only($data, ['reason', 'note']),
            ]);
            $this->ensureFree($model);

            $created = ! $model->exists;
            if ($created || $model->isDirty()) {
                $fields = $created ? array_keys(Arr::except($data, 'unit_id')) : array_keys(array_intersect_key($data, $this->changed($model)));
                $this->save($model);
                if (! $created) {
                    UnitCalendar::settle($model->unit_id);
                }
                $access->record($created ? 'block.created' : 'block.updated', $model, ['fields' => $fields], $model->unit->property, $old, $this->state($model));
            }

            return new AvailabilityBlockResource($model);
        });
    }

    /**
     * Blocks and ranges from other calendars within the caller's properties. `from` and `to` are both inclusive days.
     */
    private function list(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'filter.unit_id' => ['sometimes', 'integer', 'min:1'],
            'filter.property_id' => ['sometimes', 'ulid'],
            'filter.from' => ['sometimes', 'date_format:Y-m-d'],
            'filter.to' => ['sometimes', 'date_format:Y-m-d'],
        ])['filter'] ?? [];

        $query = PropertyVisibility::current()->occupancies()->where('kind', '!=', OccupancyKind::Booking)->with([...self::UNIT, 'calendarEvent:id,calendar_feed_id', 'calendarEvent.feed:id,channel']);
        if (isset($filters['unit_id'])) {
            $query->where('unit_id', $filters['unit_id']);
        }
        if (isset($filters['property_id'])) {
            $query->whereHas('unit.property', fn ($properties) => $properties->where('ulid', $filters['property_id']));
        }
        if (isset($filters['from'])) {
            $query->whereDate('ends_on', '>', $filters['from']);
        }
        if (isset($filters['to'])) {
            $query->whereDate('starts_on', '<=', $filters['to']);
        }

        return AvailabilityBlockResource::collection($query->orderBy('starts_on')->orderBy('id')
            ->paginate(WorkspaceAccess::pageSize($request))->withQueryString());
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function blockRules(bool $exists): array
    {
        $required = $exists ? ['sometimes', 'required'] : ['required'];

        return [
            ...($exists ? [] : ['unit_id' => ['required', 'integer', 'min:1']]),
            'start_date' => [...$required, 'date_format:Y-m-d'],
            'end_date' => [...$required, 'date_format:Y-m-d'],
            'reason' => [...$required, Rule::enum(BlockReason::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    private function ensureFree(UnitOccupancy $block): void
    {
        $from = $block->starts_on->toDateString();
        $until = $block->ends_on->toDateString();
        if ($until <= $from) {
            throw ValidationException::withMessages(['end_date' => ['The end date must be after the start date.']]);
        }
        if ($until > CarbonImmutable::parse($from)->addDays(self::MAX_NIGHTS)->toDateString()) {
            throw ValidationException::withMessages(['end_date' => ['A block can cover at most '.self::MAX_NIGHTS.' nights.']]);
        }
        if (UnitOccupancy::taken($block->unit_id, $from, $until, $block)) {
            $this->conflict();
        }
    }

    private function save(UnitOccupancy $block): void
    {
        try {
            $block->save();
        } catch (QueryException $exception) {
            // A booking that arrived at the same moment won the dates.
            if ($exception->getCode() === '23P01') {
                $this->conflict($exception);
            }

            throw $exception;
        }
    }

    private function conflict(?QueryException $previous = null): never
    {
        $message = 'The unit already has a booking or block on these dates.';

        throw new HttpResponseException(response()->json(['message' => $message, 'errors' => ['start_date' => [$message]]], 409), $previous);
    }

    /**
     * @return array<string, mixed>
     */
    private function changed(UnitOccupancy $block): array
    {
        $dirty = $block->getDirty();

        return array_filter([
            'start_date' => array_key_exists('starts_on', $dirty), 'end_date' => array_key_exists('ends_on', $dirty),
            'reason' => array_key_exists('reason', $dirty), 'note' => array_key_exists('note', $dirty),
        ]);
    }

    /**
     * @return array{start_date: string, end_date: string, reason: ?string}
     */
    private function state(UnitOccupancy $block): array
    {
        return [
            'start_date' => $block->starts_on->toDateString(),
            'end_date' => $block->ends_on->toDateString(),
            'reason' => $block->reason?->value,
        ];
    }
}
