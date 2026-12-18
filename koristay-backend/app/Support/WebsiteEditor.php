<?php

namespace App\Support;

use App\Actions\Access\WorkspaceAccess;
use App\Models\Website;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

/** Steps shared by the actions that change a website draft. Call them inside WorkspaceAccess::change(). */
final class WebsiteEditor
{
    /**
     * Website editors hold every property, because the website shows all of them.
     */
    public static function open(WorkspaceAccess $access): Website
    {
        abort_unless($access->visibility()->all(), 403, 'Website editors need access to every property.');

        return Website::query()->lockForUpdate()->first() ?? self::fresh($access);
    }

    /** A website that nobody saved yet: the default draft at revision 0. */
    public static function fresh(WorkspaceAccess $access): Website
    {
        $website = new Website;
        $website->ulid = $website->newUniqueId();

        return $website->forceFill([
            'tenant_id' => $access->tenant->id, 'draft' => WebsiteContent::defaults($access->tenant), 'draft_revision' => 0,
            'draft_restored_from' => null, 'draft_updated_by' => null, 'draft_updated_at' => null,
        ]);
    }

    /** Refuses a change made from an older copy of the draft, and says which revision is current. */
    public static function expect(Website $website, int $revision): void
    {
        if ($website->draft_revision !== $revision) {
            throw new HttpResponseException(response()->json([
                'message' => 'Someone else changed the website. Load it again before saving.',
                'revision' => $website->draft_revision,
            ], 409));
        }
    }

    /**
     * @param  array<string, mixed>  $content  Normalized content.
     * @param  array<string, int>  $media  The photos it uses.
     */
    public static function save(Website $website, WorkspaceAccess $access, array $content, array $media, ?int $restoredFrom): void
    {
        $website->forceFill([
            'draft' => $content, 'draft_revision' => $website->draft_revision + 1, 'draft_restored_from' => $restoredFrom,
            'draft_updated_by' => $access->actor->id, 'draft_updated_at' => now(),
        ])->save();
        DB::table('website_media')->where('website_id', $website->id)->whereNull('website_version_id')->delete();
        self::attach($website, null, $media);
    }

    /**
     * @param  array<string, int>  $media
     */
    public static function attach(Website $website, ?int $versionId, array $media): void
    {
        DB::table('website_media')->insert(array_map(fn (int $id) => [
            'tenant_id' => $website->tenant_id, 'website_id' => $website->id, 'website_version_id' => $versionId, 'media_id' => $id,
        ], array_values(array_unique($media))));
    }
}
