<?php

namespace App\Support;

use App\Enums\MediaStatus;
use App\Models\Media;
use App\Models\Scopes\TenantScope;
use GdImage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class MediaStorage
{
    private const QUALITY = 82;

    /**
     * Turns the upload into WebP copies and drops the original. Re-encoding leaves the camera's metadata, such as
     * the place a photo was taken, behind. Runs from the queue, outside any workspace.
     */
    public static function process(int $mediaId): void
    {
        $media = Media::withoutGlobalScope(TenantScope::class)->find($mediaId);
        if ($media === null || $media->status !== MediaStatus::Processing) {
            return;
        }
        $disk = Storage::disk(Media::DISK);
        $written = [];
        try {
            self::raiseMemoryLimit();
            $raw = $disk->get($media->path('original'));
            $image = @imagecreatefromstring($raw);
            if (! $image instanceof GdImage) {
                throw new \RuntimeException('The photo could not be read.');
            }
            if ($media->mime === 'image/jpeg') {
                $image = self::orient($image, $raw);
            }
            imagepalettetotruecolor($image);
            $width = imagesx($image);
            $widths = array_values(array_unique([...array_filter(Media::WIDTHS, fn (int $size) => $size < $width), min($width, max(Media::WIDTHS))]));
            $bytes = 0;
            foreach ($widths as $size) {
                $copy = $size === $width ? $image : imagescale($image, $size, -1, IMG_BICUBIC);
                imagealphablending($copy, false);
                imagesavealpha($copy, true);
                ob_start();
                imagewebp($copy, null, self::QUALITY);
                $data = ob_get_clean();
                $disk->put($media->path($size), $data);
                $written[] = $media->path($size);
                $bytes += strlen($data);
            }
            $saved = self::finish($media, [
                'status' => MediaStatus::Ready, 'width' => $width, 'height' => imagesy($image),
                'variants' => json_encode($widths), 'bytes' => $bytes,
            ]);
        } catch (Throwable $exception) {
            $saved = false;
            self::finish($media, ['status' => MediaStatus::Failed]);
            report($exception);
        } finally {
            $disk->delete($media->path('original'));
        }
        if (! $saved) {
            $disk->delete($written);

            return;
        }
        self::sync($media->id);
    }

    /**
     * The photo may have been deleted while it was processed. Then nothing is saved.
     *
     * @param  array<string, mixed>  $values
     */
    private static function finish(Media $media, array $values): bool
    {
        return Media::withoutGlobalScope(TenantScope::class)->whereKey($media->id)
            ->where('status', MediaStatus::Processing)->update($values) === 1;
    }

    /**
     * Copies a ready photo to the public disk while a unit or the live website version uses it, and removes the copy
     * once nothing does. Drafts and older versions use the private copy. Call after the change has been committed.
     */
    public static function sync(int $mediaId): void
    {
        DB::transaction(function () use ($mediaId) {
            $media = Media::withoutGlobalScope(TenantScope::class)->lockForUpdate()->find($mediaId);
            if ($media === null) {
                return;
            }
            $used = DB::table('unit_photos')->where('media_id', $media->id)->exists() || DB::table('website_media as used')
                ->join('website_versions as version', 'version.id', '=', 'used.website_version_id')
                ->where('used.media_id', $media->id)
                ->whereNotExists(fn ($newer) => $newer->from('website_versions as newer')
                    ->whereColumn('newer.website_id', 'version.website_id')->whereColumn('newer.number', '>', 'version.number'))
                ->exists();
            if ($used && ! $media->is_public && $media->status === MediaStatus::Ready) {
                foreach ($media->variants as $size) {
                    Storage::disk(Media::PUBLIC_DISK)->put($media->path($size), Storage::disk(Media::DISK)->get($media->path($size)));
                }
                $media->forceFill(['is_public' => true])->save();
            } elseif (! $used && $media->is_public) {
                Storage::disk(Media::PUBLIC_DISK)->deleteDirectory($media->ulid);
                $media->forceFill(['is_public' => false])->save();
            }
        });
    }

    public static function forget(string $ulid): void
    {
        Storage::disk(Media::DISK)->deleteDirectory($ulid);
        Storage::disk(Media::PUBLIC_DISK)->deleteDirectory($ulid);
    }

    /** Phones save photos sideways and record the turn in EXIF. Apply it before the metadata is dropped. */
    private static function orient(GdImage $image, string $raw): GdImage
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $raw);
        rewind($stream);
        $exif = @exif_read_data($stream);
        fclose($stream);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        $turn = [3 => 180, 4 => 180, 5 => 270, 6 => 270, 7 => 90, 8 => 90][$orientation] ?? 0;
        if ($turn) {
            $image = imagerotate($image, $turn, 0);
        }
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }

    /** A 6000 by 6000 photo needs about 150 MB once decoded. */
    private static function raiseMemoryLimit(): void
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($limit !== -1 && $limit < 512 * 1024 * 1024) {
            ini_set('memory_limit', '512M');
        }
    }
}
