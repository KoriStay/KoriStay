<?php

namespace App\Http\Resources;

use App\Models\CalendarFeed;
use App\Support\CalendarDownload;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CalendarFeed */
class CalendarFeedResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'unit_id' => $this->unit_id,
            'unit_name' => $this->unit->name,
            'property_id' => $this->unit->property?->ulid,
            'channel' => $this->channel->value,
            // The full address works like a password, so only its host is shown.
            'import_host' => $this->url === null ? null : CalendarDownload::host($this->url),
            // The other site reads this one. APP_URL, because the console calls Laravel under an internal name.
            'export_url' => rtrim((string) config('app.url'), '/').route('public.calendar', ['token' => $this->token], false),
            'checked_at' => $this->checked_at,
            'last_synced_at' => $this->last_synced_at,
            'error' => $this->last_error?->value,
            'read_at' => $this->read_at,
            'conflicts' => $this->conflicts_count,
            'created_at' => $this->created_at,
        ];
    }
}
