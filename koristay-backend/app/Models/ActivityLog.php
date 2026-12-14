<?php

namespace App\Models;

use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use App\Support\AuditData;
use Database\Factories\ActivityLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ActivityLog extends Model
{
    /** @use HasFactory<ActivityLogFactory> */
    use BelongsToTenant, HasFactory, HasPublicUlid;

    protected $fillable = [
        'event',
        'old_values',
        'new_values',
        'metadata',
        'ip_address',
        'user_agent',
    ];

    public const UPDATED_AT = null;

    public static function record(
        string $event,
        ?User $actor,
        Model $subject,
        int $tenantId,
        ?int $propertyId = null,
        array $old = [],
        array $new = [],
        array $metadata = [],
    ): void {
        self::forceCreate([
            'tenant_id' => $tenantId, 'property_id' => $propertyId, 'user_id' => $actor?->id,
            'event' => $event, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(),
            'old_values' => $old, 'new_values' => $new,
            'metadata' => ['subject_ulid' => $subject->ulid ?? null] + $metadata,
        ]);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    protected static function booted(): void
    {
        static::creating(function (self $log) {
            $log->old_values = AuditData::values($log->event, $log->old_values);
            $log->new_values = AuditData::values($log->event, $log->new_values);
            $log->metadata = AuditData::metadata($log->metadata);
            if (request()->route()) {
                $log->ip_address = request()->ip();
                // Keep only a client family, never raw headers, which may contain secrets.
                if (preg_match('/\b(Edg|Firefox|Chrome|Safari|curl|PostmanRuntime|okhttp)\//i', request()->userAgent() ?? '', $matches)) {
                    $log->user_agent = $matches[1];
                }
            }
        });
        static::updating(static fn () => throw new \LogicException('Activity logs are append-only.'));
        static::deleting(static fn () => throw new \LogicException('Activity logs are append-only.'));
    }

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array', 'metadata' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
