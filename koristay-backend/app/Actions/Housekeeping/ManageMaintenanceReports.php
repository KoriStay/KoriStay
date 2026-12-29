<?php

namespace App\Actions\Housekeeping;

use App\Actions\Access\WorkspaceAccess;
use App\Http\Resources\MaintenanceReportResource;
use App\Models\MaintenanceReport;
use App\Notifications\MaintenanceReported;
use App\Support\PropertyVisibility;
use App\Support\StaffRecipients;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Things that are broken in a unit. */
class ManageMaintenanceReports
{
    use AsAction;

    /** Larger photos are scaled down in the browser before upload. */
    public const MAX_KILOBYTES = 10 * 1024;

    public function asController(Request $request, ?string $report = null): MaintenanceReportResource|AnonymousResourceCollection|JsonResponse|StreamedResponse
    {
        return match (true) {
            $request->routeIs('erp.maintenance-reports.photo') => $this->photo($report),
            $request->isMethod('get') => $this->list($request),
            $report === null => $this->create($request),
            default => $this->settle($request, $report, $request->routeIs('erp.maintenance-reports.resolve')),
        };
    }

    private static function visible(PropertyVisibility $scope): Builder
    {
        return MaintenanceReport::query()->whereIn('unit_id', $scope->units()->select('id'))
            ->with(['unit:id,name,property_id', 'unit.property:id,ulid', 'reporter:id,ulid,name', 'resolver:id,ulid,name']);
    }

    private function list(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'filter.status' => ['sometimes', Rule::in(['open', 'resolved'])],
            'filter.unit_id' => ['sometimes', 'integer', 'min:1'],
            'filter.property_id' => ['sometimes', 'ulid'],
        ])['filter'] ?? [];
        $query = self::visible(PropertyVisibility::current());
        if (isset($filters['status'])) {
            $query->whereNull('resolved_at', not: $filters['status'] === 'resolved');
        }
        if (isset($filters['unit_id'])) {
            $query->where('unit_id', $filters['unit_id']);
        }
        if (isset($filters['property_id'])) {
            $query->whereHas('unit.property', fn (Builder $properties) => $properties->where('ulid', $filters['property_id']));
        }

        return MaintenanceReportResource::collection($query->orderByRaw('resolved_at is not null')->orderByDesc('id')
            ->paginate(WorkspaceAccess::pageSize($request))->withQueryString());
    }

    private function create(Request $request): JsonResponse
    {
        WorkspaceAccess::only($request, ['unit_id', 'description', 'affects_guest', 'photo']);
        $data = $request->validate([
            'unit_id' => ['required', 'integer', 'min:1'],
            'description' => ['required', 'string', 'max:1000'],
            'affects_guest' => ['sometimes', 'required', 'boolean'],
            // The type is read from the content, not from the name.
            'photo' => ['nullable', File::types(['jpg', 'jpeg', 'png', 'webp'])->max(self::MAX_KILOBYTES)],
        ]);

        return WorkspaceAccess::change($request, 'housekeeping.update', function (WorkspaceAccess $access) use ($request, $data) {
            $unit = $access->visibility()->units()->with('property')->find($data['unit_id'])
                ?? throw ValidationException::withMessages(['unit_id' => ['The selected unit is invalid.']]);
            $report = new MaintenanceReport;
            $report->ulid = $report->newUniqueId();
            $photo = $request->file('photo');
            $path = $photo?->storeAs("maintenance/{$access->tenant->id}", $report->ulid.'.'.$photo->extension(), MaintenanceReport::DISK);
            abort_if($path === false, 500, 'The photo could not be stored.');
            $report->forceFill([
                'unit_id' => $unit->id, 'description' => $data['description'], 'affects_guest' => $request->boolean('affects_guest'),
                'photo_path' => $path, 'photo_mime' => $photo?->getMimeType(), 'reported_by' => $access->actor->id,
            ])->save();
            $access->record('maintenance.reported', $report, property: $unit->property, new: ['unit' => $unit->id, 'affects_guest' => $report->affects_guest]);

            // Whoever deals with a guest right now has to know too.
            $staff = StaffRecipients::with($access->tenant, $unit->property_id, ['housekeeping.resolve', ...($report->affects_guest ? ['bookings.check-in'] : [])]);
            $report->setRelation('unit', $unit)->setRelation('reporter', $access->actor)->setRelation('resolver', null);
            Notification::send($staff->except($access->actor->id), new MaintenanceReported($report, $access->tenant));

            return MaintenanceReportResource::make($report)->response()->setStatusCode(201);
        });
    }

    private function settle(Request $request, string $id, bool $resolved): MaintenanceReportResource
    {
        WorkspaceAccess::only($request, []);

        return WorkspaceAccess::change($request, 'housekeeping.resolve', function (WorkspaceAccess $access) use ($id, $resolved) {
            $report = self::visible($access->visibility())->where('ulid', $id)->firstOrFail();
            if (($report->resolved_at !== null) !== $resolved) {
                $report->forceFill($resolved ? ['resolved_at' => now(), 'resolved_by' => $access->actor->id] : ['resolved_at' => null, 'resolved_by' => null])->save();
                $report->setRelation('resolver', $resolved ? $access->actor : null);
                $access->record($resolved ? 'maintenance.resolved' : 'maintenance.reopened', $report, property: $report->unit->property, new: ['unit' => $report->unit_id]);
            }

            return new MaintenanceReportResource($report);
        });
    }

    private function photo(string $id): StreamedResponse
    {
        $report = self::visible(PropertyVisibility::current())->where('ulid', $id)->firstOrFail();
        $disk = Storage::disk(MaintenanceReport::DISK);
        abort_unless($report->photo_path !== null && $disk->exists($report->photo_path), 404, 'This report has no photo.');

        // Sent with its checked type, never sniffed, cached or run as a page.
        return $disk->response($report->photo_path, 'kerusakan-'.$report->ulid.'.'.pathinfo($report->photo_path, PATHINFO_EXTENSION), [
            'Content-Type' => $report->photo_mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
