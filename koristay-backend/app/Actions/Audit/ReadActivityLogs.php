<?php

namespace App\Actions\Audit;

use App\Http\Resources\ActivityLogResource;
use App\Models\ActivityLog;
use App\Models\Property;
use App\Models\Scopes\TenantScope;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PropertyVisibility;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Lorisleiva\Actions\Concerns\AsAction;

class ReadActivityLogs
{
    use AsAction;

    public function asController(Request $request, ?string $activity = null): AnonymousResourceCollection|ActivityLogResource
    {
        $platform = $request->routeIs('admin.activity-logs.*');
        if ($platform) {
            // Only the verified platform routes may span workspaces or include global events.
            abort_unless($request->user()->is_super_admin, 403);
            $query = ActivityLog::withoutGlobalScope(TenantScope::class);
        } else {
            $query = PropertyVisibility::current()->activityLogs();
        }

        $query->with([
            'user:id,ulid,name',
            'tenant' => fn ($q) => $q->withTrashed()->select('id', 'ulid'),
            'property' => fn ($q) => $q->when($platform, fn ($q) => $q->withoutGlobalScope(TenantScope::class))
                ->withTrashed()->select('id', 'ulid'),
        ]);
        if ($activity !== null) {
            return new ActivityLogResource($query->where('ulid', $activity)->firstOrFail());
        }

        $data = $request->validate([
            'event' => ['sometimes', 'required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_.-]*$/D'],
            'actor_id' => ['sometimes', 'ulid'],
            'property_id' => ['sometimes', 'ulid'],
            'tenant_id' => $platform ? ['sometimes', 'ulid'] : ['missing'],
            'platform_only' => $platform ? ['sometimes', 'boolean'] : ['missing'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', ...($request->has('from') ? ['after_or_equal:from'] : [])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        if (isset($data['tenant_id'])) {
            $query->whereIn('tenant_id', Tenant::withTrashed()->where('ulid', $data['tenant_id'])->select('id'));
        }
        if ($data['platform_only'] ?? false) {
            $query->whereNull('tenant_id');
        }
        if (isset($data['event'])) {
            $query->where('event', $data['event']);
        }
        if (isset($data['actor_id'])) {
            $query->whereIn('user_id', User::where('ulid', $data['actor_id'])->select('id'));
        }
        if (isset($data['property_id'])) {
            $properties = Property::withTrashed()->where('ulid', $data['property_id']);
            if ($platform) {
                $properties->withoutGlobalScope(TenantScope::class);
            }
            $query->whereIn('property_id', $properties->select('id'));
        }
        if (isset($data['from'])) {
            $query->where('created_at', '>=', $data['from'].' 00:00:00');
        }
        if (isset($data['to'])) {
            $query->where('created_at', '<', CarbonImmutable::parse($data['to'], 'UTC')->addDay());
        }

        return ActivityLogResource::collection($query->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($data['per_page'] ?? 20)->appends($data));
    }
}
