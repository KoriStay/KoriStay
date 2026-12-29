<?php

namespace App\Http\Resources;

use App\Models\Amenity;
use App\Models\Booking;
use App\Models\BookingCharge;
use App\Models\BookingDeposit;
use App\Models\CalendarEvent;
use App\Models\CalendarFeed;
use App\Models\ChangeRequest;
use App\Models\MaintenanceReport;
use App\Models\Media;
use App\Models\Property;
use App\Models\Role;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\TenantMember;
use App\Models\Unit;
use App\Models\User;
use App\Models\Website;
use App\Support\AuditData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ActivityLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $metadata = AuditData::metadata($this->metadata);
        $type = match ($this->subject_type) {
            Tenant::class => 'tenant',
            TenantMember::class => 'membership',
            TenantInvitation::class => 'invitation',
            Property::class => 'property',
            Role::class => 'role',
            User::class => 'user',
            Unit::class => 'unit',
            Booking::class => 'booking',
            Media::class => 'media',
            Website::class => 'website',
            CalendarFeed::class => 'calendar_feed',
            CalendarEvent::class => 'calendar_event',
            MaintenanceReport::class => 'maintenance_report',
            ChangeRequest::class => 'change_request',
            Amenity::class => 'amenity',
            Service::class => 'service',
            BookingCharge::class => 'booking_charge',
            BookingDeposit::class => 'booking_deposit',
            default => null,
        };
        $subjectId = $metadata['subject_ulid'] ?? null;
        unset($metadata['subject_ulid']);

        return [
            'id' => $this->ulid,
            'event' => $this->event,
            'created_at' => $this->created_at->toISOString(),
            'tenant_id' => $this->tenant?->ulid,
            'property_id' => $this->property?->ulid,
            'actor' => $this->user ? ['id' => $this->user->ulid, 'name' => $this->user->name] : null,
            'subject' => $type ? ['type' => $type, 'id' => $subjectId] : null,
            'old_values' => AuditData::values($this->event, $this->old_values),
            'new_values' => AuditData::values($this->event, $this->new_values),
            'metadata' => $metadata ?: null,
        ];
    }
}
