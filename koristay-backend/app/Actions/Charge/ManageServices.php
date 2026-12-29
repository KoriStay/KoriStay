<?php

namespace App\Actions\Charge;

use App\Actions\Access\WorkspaceAccess;
use App\Http\Resources\ServiceResource;
use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/** What the villa offers for an extra price, in the currency of the workspace. */
class ManageServices
{
    use AsAction;

    private const MAX = 100;

    public function asController(Request $request, ?string $service = null): ServiceResource|AnonymousResourceCollection|JsonResponse|Response
    {
        if ($request->isMethod('get')) {
            return ServiceResource::collection(Service::query()->orderBy('name')->orderBy('id')->get());
        }

        return WorkspaceAccess::change($request, 'units.update', function (WorkspaceAccess $access) use ($request, $service) {
            // Every property shares the list.
            abort_unless($access->visibility()->all(), 403);
            $model = $service === null ? (new Service)->forceFill(['is_active' => true]) : Service::query()->where('ulid', $service)->firstOrFail();
            $old = $model->exists ? $this->logged($model) : [];

            if ($request->isMethod('delete')) {
                WorkspaceAccess::only($request, []);
                abort_if($model->charges()->exists(), 409, 'Guests were charged for this service. Set is_active to false instead.');
                $model->delete();
                $access->record('service.deleted', $model, old: $old);

                return response()->noContent();
            }

            WorkspaceAccess::only($request, ['name', 'price', 'is_active']);
            $required = $model->exists ? ['sometimes', 'required'] : ['required'];
            $data = $request->validate([
                'name' => [...$required, 'string', 'max:150'],
                'price' => [...$required, 'integer', 'min:0', 'max:999999999999'],
                'is_active' => ['sometimes', 'required', 'boolean'],
            ]);
            if (! $data) {
                throw ValidationException::withMessages(['service' => ['Provide at least one field.']]);
            }
            if (isset($data['name']) && Service::query()->whereRaw('lower(name) = ?', [mb_strtolower($data['name'])])->when($model->exists, fn ($query) => $query->whereKeyNot($model->id))->exists()) {
                throw ValidationException::withMessages(['name' => ['This service already exists.']]);
            }
            abort_if(! $model->exists && Service::query()->count() >= self::MAX, 409, 'A workspace can list at most '.self::MAX.' services.');

            $model->forceFill($data);
            if ($model->isDirty()) {
                $event = $model->exists ? 'service.updated' : 'service.created';
                $model->save();
                $access->record($event, $model, old: $old, new: $this->logged($model));
            }
            $resource = new ServiceResource($model);

            return $service === null ? $resource->response()->setStatusCode(201) : $resource;
        });
    }

    /** @return array{name: string, price: int} */
    private function logged(Service $service): array
    {
        return ['name' => $service->name, 'price' => $service->price];
    }
}
