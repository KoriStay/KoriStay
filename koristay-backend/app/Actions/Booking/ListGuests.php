<?php

namespace App\Actions\Booking;

use App\Actions\Access\WorkspaceAccess;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Support\PropertyVisibility;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Lorisleiva\Actions\Concerns\AsAction;

class ListGuests
{
    use AsAction;

    /**
     * Guests have no account. They are the email addresses on the bookings the caller may see,
     * with the name and phone of each one's latest booking. Their stays are listed by filter[guest_email] on bookings.
     */
    public function asController(Request $request): AnonymousResourceCollection
    {
        $scope = PropertyVisibility::current();
        $stayed = [BookingStatus::CONFIRMED->value, BookingStatus::CHECKED_IN->value, BookingStatus::COMPLETED->value];
        $query = $scope->bookings()->toBase()->select('guest_email')
            ->selectRaw('count(*) as bookings, count(case when status in (?, ?, ?) then 1 end) as stays, max(case when status in (?, ?, ?) then check_in end) as last_check_in, max(id) as latest_id', [...$stayed, ...$stayed])
            ->groupBy('guest_email')->orderByDesc('latest_id');

        if ($term = WorkspaceAccess::search($request)) {
            // Match on any of the guest's bookings, then count all of them.
            $query->whereIn('guest_email', $scope->bookings()->select('guest_email')
                ->where(fn ($bookings) => $bookings->whereLike('guest_name', $term)->orWhereLike('guest_email', $term)->orWhereLike('guest_phone', $term)));
        }

        $page = $query->paginate(WorkspaceAccess::pageSize($request))->withQueryString();
        $latest = $scope->bookings()->whereIn('id', $page->pluck('latest_id'))->get(['id', 'guest_name', 'guest_phone'])->keyBy('id');

        return JsonResource::collection($page->through(fn (object $guest) => [
            'email' => $guest->guest_email,
            'name' => $latest[$guest->latest_id]->guest_name,
            'phone' => $latest[$guest->latest_id]->guest_phone,
            'bookings' => (int) $guest->bookings,
            'stays' => (int) $guest->stays,
            'last_check_in' => $guest->last_check_in === null ? null : substr((string) $guest->last_check_in, 0, 10),
        ]));
    }
}
