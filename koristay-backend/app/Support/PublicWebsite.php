<?php

namespace App\Support;

use App\Enums\MediaStatus;
use App\Http\Resources\PublicMediaResource;
use App\Http\Resources\PublicPropertyResource;
use App\Models\Media;
use App\Models\Property;
use App\Models\Unit;
use App\Models\Website;
use App\Models\WebsiteVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use stdClass;

/**
 * The website guests see: the published version, or the draft for the editor's preview. Guests never receive what
 * is hidden or not theirs to see: hidden sections, private photos, and properties or units that are not on sale.
 */
final class PublicWebsite
{
    /** @var list<string>|null */
    private ?array $propertyIds = null;

    /**
     * @param  array<string, mixed>  $content
     */
    private function __construct(public readonly array $content, public readonly ?WebsiteVersion $version) {}

    /** Null when nothing is published and the request is not a preview. */
    public static function read(Request $request): ?self
    {
        $tenant = app(TenantContext::class)->get();
        $website = Website::query()->first();
        if (WebsitePreview::active($request, $tenant)) {
            return new self($website?->draft ?? WebsiteContent::defaults($tenant), null);
        }
        $live = $website?->live;

        return $live ? new self($live->content, $live) : null;
    }

    public function preview(): bool
    {
        return $this->version === null;
    }

    /**
     * A property is on the website while it has a unit on sale.
     *
     * @return Builder<Property>
     */
    public static function properties(): Builder
    {
        return Property::query()->whereHas('units', fn (Builder $units) => $units->where('is_published', true));
    }

    /**
     * The website's texts for one property, empty when it has none.
     *
     * @param  array<string, mixed>|null  $content
     * @return array<string, array{id: ?string, en: ?string}>
     */
    public static function texts(?array $content, string $property): array
    {
        $texts = collect($content['properties'] ?? [])->firstWhere('id', $property) ?? [];
        $result = [];
        foreach (WebsiteContract::get()['groups']['property_texts'] as $key => $field) {
            $result[$key] = $texts[$key] ?? $field['default'];
        }

        return $result;
    }

    /**
     * Ready photos by ULID. A preview may show photos that are still private; guests only get public ones.
     *
     * @param  list<string>  $ids
     * @return array<string, mixed>|stdClass An object in JSON even when empty.
     */
    public function photos(array $ids, Request $request): array|stdClass
    {
        $query = Media::query()->whereIn('ulid', array_values(array_unique($ids)))->where('status', MediaStatus::Ready);
        $photos = $ids ? ($this->preview() ? $query : $query->where('is_public', true))->get() : collect();

        return $photos->mapWithKeys(fn (Media $photo) => [$photo->ulid => (new PublicMediaResource($photo))->resolve($request)])->all() ?: new stdClass;
    }

    /**
     * The properties on the website with their texts, in the order they were created.
     *
     * @return list<array<string, mixed>>
     */
    public function propertyList(Request $request): array
    {
        return self::properties()->with('amenityList')->orderBy('id')->get()
            ->map(fn (Property $property) => (new PublicPropertyResource($property, self::texts($this->content, $property->ulid)))->resolve($request))
            ->all();
    }

    /**
     * The owner's unit order, without units that are not on sale. Units missing from it come after, by ID.
     *
     * @return list<int>
     */
    public function unitOrder(): array
    {
        $order = $this->content['unit_order'];
        $published = Unit::query()->where('is_published', true)->whereIn('id', $order)->pluck('id')->flip();

        return array_values(array_filter($order, fn (int $id) => $published->has($id)));
    }

    /**
     * A section as guests see it: a property that is not on the website any more means every property again, as in
     * the editor. Collects the photos the section uses.
     *
     * @param  array<string, mixed>  $section
     * @param  list<string>  $photos
     * @return array<string, mixed>
     */
    public function section(array $section, array &$photos): array
    {
        $fields = WebsiteContract::get()['sections'][$section['type']]['fields'];
        $section['content'] = $this->values($fields, $section['content'], $photos);

        return $section;
    }

    /** Previews are never stored by a browser or a proxy. */
    public function respond(array $data): JsonResponse
    {
        $response = response()->json(['data' => $data]);

        return $this->preview() ? $response->header('Cache-Control', 'private, no-store') : $response;
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @param  array<string, mixed>  $values
     * @param  list<string>  $photos
     * @return array<string, mixed>
     */
    private function values(array $fields, array $values, array &$photos): array
    {
        foreach ($fields as $key => $field) {
            $value = $values[$key] ?? null;
            if ($field['type'] === 'media' && $value !== null) {
                $photos[] = $value;
            } elseif ($field['type'] === 'media_list') {
                array_push($photos, ...$value ?? []);
            } elseif ($field['type'] === 'property_ref') {
                $values[$key] = in_array($value, $this->propertyIds(), true) ? $value : null;
            } elseif ($field['type'] === 'repeater') {
                $values[$key] = array_map(fn (array $item) => [
                    ...$item, 'content' => $this->values($field['item'], $item['content'], $photos),
                ], $value ?? []);
            }
        }

        return $values;
    }

    /** @return list<string> */
    private function propertyIds(): array
    {
        return $this->propertyIds ??= self::properties()->pluck('ulid')->all();
    }
}
