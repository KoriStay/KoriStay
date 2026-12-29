<?php

namespace App\Actions\ChangeRequest;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\ChangeRequestArea;
use App\Enums\ChangeRequestStatus;
use App\Http\Resources\ChangeRequestResource;
use App\Models\ChangeRequest;
use App\Notifications\ChangeRequested;
use App\Support\StaffRecipients;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Staff ask for a change to something they may only look at. The rights depend on the area of each request, see
 * ChangeRequestArea, so the routes have no permission of their own.
 */
class ManageChangeRequests
{
    use AsAction;

    public function asController(Request $request, ?string $change = null, ?string $answer = null): ChangeRequestResource|AnonymousResourceCollection|JsonResponse
    {
        return match (true) {
            $request->isMethod('get') => $this->list($request),
            $change === null => $this->create($request),
            default => $this->close($request, $change, ChangeRequestStatus::from($answer)),
        };
    }

    /** Requests that the person may answer. Those about no unit in particular are for staff of every property. */
    private static function answerable(WorkspaceAccess $access): Builder
    {
        $scope = $access->visibility();

        return ChangeRequest::query()
            ->whereIn('area', array_filter(ChangeRequestArea::cases(), fn (ChangeRequestArea $area) => $access->can($area->answeredWith())))
            ->when(! $scope->all(), fn (Builder $query) => $query->whereIn('unit_id', $scope->units()->select('id')));
    }

    private static function visible(WorkspaceAccess $access): Builder
    {
        return ChangeRequest::query()
            ->where(fn (Builder $query) => $query->where('requested_by', $access->actor->id)->orWhereIn('id', self::answerable($access)->select('id')))
            ->with(['unit:id,name,property_id', 'unit.property:id,ulid', 'requester:id,ulid,name', 'closer:id,ulid,name']);
    }

    private function list(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'filter.status' => ['sometimes', Rule::enum(ChangeRequestStatus::class)],
            'filter.area' => ['sometimes', Rule::enum(ChangeRequestArea::class)],
            'filter.unit_id' => ['sometimes', 'integer', 'min:1'],
            'filter.mine' => ['sometimes', 'boolean'],
        ])['filter'] ?? [];
        $access = WorkspaceAccess::current($request);
        $query = self::visible($access);
        foreach (['status', 'area', 'unit_id'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }
        if ($request->boolean('filter.mine')) {
            $query->where('requested_by', $access->actor->id);
        }
        $page = $query->orderByRaw('closed_at is not null')->orderByDesc('id')->paginate(WorkspaceAccess::pageSize($request))->withQueryString();
        self::withRights($page->getCollection(), $access);

        return ChangeRequestResource::collection($page);
    }

    private function create(Request $request): JsonResponse
    {
        WorkspaceAccess::only($request, ['area', 'unit_id', 'start_date', 'end_date', 'body']);
        $area = ChangeRequestArea::from($request->validate(['area' => ['required', Rule::enum(ChangeRequestArea::class)]])['area']);
        $dates = $area === ChangeRequestArea::Price ? [] : ['prohibited'];
        $data = $request->validate([
            'unit_id' => ['nullable', 'integer', 'min:1', ...match ($area) {
                ChangeRequestArea::Housekeeping => ['required'],
                ChangeRequestArea::Website => ['prohibited'],
                default => [],
            }],
            // Both days are included, like those of a rate.
            'start_date' => ['nullable', 'required_with:end_date', 'date_format:Y-m-d', ...$dates],
            'end_date' => ['nullable', 'required_with:start_date', 'date_format:Y-m-d', 'after_or_equal:start_date', ...$dates],
            'body' => ['required', 'string', 'max:2000'],
        ]);

        return WorkspaceAccess::change($request, $area->askedWith(), function (WorkspaceAccess $access) use ($area, $data) {
            $unit = null;
            if (isset($data['unit_id'])) {
                $unit = $access->visibility()->units()->with('property:id,ulid')->find($data['unit_id'])
                    ?? throw ValidationException::withMessages(['unit_id' => ['The selected unit is invalid.']]);
            }
            // The button for this one waits until the website is published.
            abort_if($area === ChangeRequestArea::Website && ChangeRequest::query()->where('area', $area)->where('status', ChangeRequestStatus::Open)
                ->where('requested_by', $access->actor->id)->exists(), 409, 'You already asked for this.');

            $change = (new ChangeRequest)->forceFill([
                'area' => $area, 'unit_id' => $unit?->id, 'starts_on' => $data['start_date'] ?? null, 'ends_on' => $data['end_date'] ?? null,
                'body' => $data['body'], 'status' => ChangeRequestStatus::Open, 'requested_by' => $access->actor->id,
            ]);
            $change->save();
            $change->setRelation('unit', $unit)->setRelation('requester', $access->actor)->setRelation('closer', null);
            $access->record('request.created', $change, property: $unit?->property, new: self::logged($change));
            Notification::send(StaffRecipients::with($access->tenant, $unit?->property_id, [$area->answeredWith()])->except($access->actor->id),
                new ChangeRequested($change, $access->tenant));
            self::withRights($change->newCollection([$change]), $access);

            return ChangeRequestResource::make($change)->response()->setStatusCode(201);
        });
    }

    private function close(Request $request, string $id, ChangeRequestStatus $status): ChangeRequestResource
    {
        $cancel = $status === ChangeRequestStatus::Cancelled;
        WorkspaceAccess::only($request, $cancel ? [] : ['reply']);
        $reply = $request->validate(['reply' => [$status === ChangeRequestStatus::Rejected ? 'required' : 'nullable', 'string', 'max:1000']])['reply'] ?? null;

        return WorkspaceAccess::change($request, null, function (WorkspaceAccess $access) use ($id, $status, $cancel, $reply) {
            $change = self::visible($access)->where('ulid', $id)->firstOrFail();
            abort_unless($cancel ? $change->requested_by === $access->actor->id : self::answerable($access)->whereKey($change->id)->exists(), 403);
            abort_unless($change->status === ChangeRequestStatus::Open, 409, 'This request is already closed.');
            abort_if($status === ChangeRequestStatus::Done && $change->area === ChangeRequestArea::Website, 409, 'This request closes when the website is published.');
            self::settle($change, $status, $access, $reply);
            self::withRights($change->newCollection([$change]), $access);

            return new ChangeRequestResource($change);
        });
    }

    /** Runs inside the transaction that publishes the website. */
    public static function websitePublished(WorkspaceAccess $access): void
    {
        ChangeRequest::query()->where('area', ChangeRequestArea::Website)->where('status', ChangeRequestStatus::Open)->orderBy('id')->get()
            ->each(fn (ChangeRequest $change) => self::settle($change, ChangeRequestStatus::Done, $access));
    }

    private static function settle(ChangeRequest $change, ChangeRequestStatus $status, WorkspaceAccess $access, ?string $reply = null): void
    {
        $change->forceFill(['status' => $status, 'reply' => $reply, 'closed_by' => $access->actor->id, 'closed_at' => now()])->save();
        $change->setRelation('closer', $access->actor);
        $access->record("request.{$status->value}", $change, property: $change->unit?->property, new: self::logged($change));
    }

    /** @return array<string, mixed> */
    private static function logged(ChangeRequest $change): array
    {
        return ['area' => $change->area->value, ...($change->unit_id === null ? [] : ['unit' => $change->unit_id])];
    }

    /** @param  Collection<int, ChangeRequest>  $changes */
    private static function withRights(Collection $changes, WorkspaceAccess $access): void
    {
        $open = $changes->where('status', ChangeRequestStatus::Open);
        $answerable = $open->isEmpty() ? [] : self::answerable($access)->whereKey($open->modelKeys())->pluck('id')->all();
        $changes->each(fn (ChangeRequest $change) => $change->setAttribute('can_answer', in_array($change->id, $answerable, true))
            ->setAttribute('can_cancel', $change->status === ChangeRequestStatus::Open && $change->requested_by === $access->actor->id));
    }
}
