<?php

namespace App\Support;

use App\Actions\Access\WorkspaceAccess;
use App\Models\Media;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Which photos an actor may see or change. Website editors hold every property, so they work with all photos.
 * Staff who only manage units work with the photos of the properties they hold.
 */
final class MediaVisibility
{
    private function __construct(private readonly WorkspaceAccess $access) {}

    public static function for(WorkspaceAccess $access): self
    {
        return new self($access);
    }

    public function website(): bool
    {
        return $this->access->full() || ($this->access->visibility()->all() && $this->access->can('website.update'));
    }

    public function units(): bool
    {
        return $this->access->can('units.update');
    }

    /** Photos the actor may upload to, delete or put on a unit. */
    public function manageable(): Builder
    {
        if ($this->website()) {
            return Media::query();
        }
        abort_unless($this->units(), 403);

        return Media::query()->whereIn('property_id', $this->access->visibility()->properties()->select('id'));
    }

    /** Photos the actor may open: the ones they manage, plus the photos of units they can see. */
    public function viewable(): Builder
    {
        $scope = $this->access->visibility();
        if ($this->website() || ($scope->all() && $this->access->can('website.view', 'website.publish'))) {
            return Media::query();
        }
        abort_unless($this->access->can('units.view', 'units.update'), 403);

        return Media::query()->where(fn (Builder $query) => $query
            ->whereIn('property_id', $scope->properties()->select('id'))
            ->orWhereIn('id', DB::table('unit_photos')->whereIn('unit_id', $scope->units()->select('id'))->select('media_id')));
    }
}
