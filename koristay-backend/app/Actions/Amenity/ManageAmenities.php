<?php

namespace App\Actions\Amenity;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\AmenityLevel;
use App\Http\Resources\AmenityResource;
use App\Models\Amenity;
use App\Support\AmenityCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

/** The amenities a villa can choose from: KoriStay's, and its own. */
class ManageAmenities
{
    use AsAction;

    private const MAX_OWN = 50;

    public function asController(Request $request, ?string $amenity = null): AmenityResource|AnonymousResourceCollection|JsonResponse|Response
    {
        if ($request->isMethod('get')) {
            return AmenityResource::collection(AmenityCatalog::available(WorkspaceAccess::current($request)->tenant->id)->get());
        }

        return WorkspaceAccess::change($request, 'units.update', function (WorkspaceAccess $access) use ($request, $amenity) {
            if ($amenity === null) {
                $level = $request->validate(['level' => ['required', Rule::enum(AmenityLevel::class)]])['level'];
                WorkspaceAccess::only($request, ['level', 'name_id', 'name_en']);
                abort_if(Amenity::query()->count() >= self::MAX_OWN, 409, 'A workspace can add at most '.self::MAX_OWN.' amenities.');
                $model = (new Amenity)->forceFill(['level' => AmenityLevel::from($level)]);
            } else {
                // The tenant scope leaves out the standard ones. Every property may use this one, so it takes staff of all of them.
                $model = Amenity::query()->where('ulid', $amenity)->firstOrFail();
                abort_unless($access->visibility()->all(), 403);
                if ($request->isMethod('delete')) {
                    WorkspaceAccess::only($request, []);
                    $model->delete();
                    $access->record('amenity.deleted', $model, old: ['name' => $model->name_id]);

                    return response()->noContent();
                }
                WorkspaceAccess::only($request, ['name_id', 'name_en']);
            }

            $data = $request->validate([
                'name_id' => [...($model->exists ? ['sometimes'] : []), 'required', 'string', 'max:50', 'regex:/[\pL\pN]/u'],
                'name_en' => ['sometimes', 'nullable', 'string', 'max:50'],
            ]);
            if (! $data) {
                throw ValidationException::withMessages(['amenity' => ['Provide at least one field.']]);
            }
            $same = isset($data['name_id']) ? AmenityCatalog::named($access->tenant->id, $model->level, $data['name_id']) : null;
            if ($same !== null && $same->id !== $model->id) {
                throw ValidationException::withMessages(['name_id' => ['This amenity already exists.']]);
            }
            $old = $model->exists ? ['name' => $model->name_id] : [];
            $model->forceFill($data);
            if ($model->isDirty()) {
                $created = ! $model->exists;
                $model->save();
                $access->record($created ? 'amenity.created' : 'amenity.updated', $model, old: $old, new: ['name' => $model->name_id]);
            }
            $resource = new AmenityResource($model);

            return $amenity === null ? $resource->response()->setStatusCode(201) : $resource;
        });
    }
}
