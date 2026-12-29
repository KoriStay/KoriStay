<?php

namespace App\Support;

use App\Enums\AmenityLevel;
use App\Models\Amenity;
use App\Models\Scopes\TenantScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** KoriStay's standard amenities, and how a villa's own ones relate to them. */
final class AmenityCatalog
{
    /** key => Indonesian and English name. The apps may choose an icon by key, so a key never changes. */
    private const STANDARD = [
        'property' => [
            'shared_pool' => ['Kolam renang bersama', 'Shared pool'],
            'car_parking' => ['Parkir mobil', 'Car parking'],
            'motorbike_parking' => ['Parkir motor', 'Motorbike parking'],
            'reception' => ['Resepsionis', 'Reception'],
            'luggage_storage' => ['Penitipan koper', 'Luggage storage'],
            'airport_transfer' => ['Antar-jemput bandara', 'Airport transfer'],
            'laundry' => ['Laundry', 'Laundry service'],
            'motorbike_rental' => ['Sewa motor', 'Motorbike rental'],
            'restaurant' => ['Restoran', 'Restaurant'],
            'spa' => ['Spa', 'Spa'],
            'yoga' => ['Yoga', 'Yoga'],
        ],
        'unit' => [
            'wifi' => ['Wi-Fi', 'Wi-Fi'],
            'ac' => ['AC', 'Air conditioning'],
            'private_pool' => ['Kolam pribadi', 'Private pool'],
            'breakfast' => ['Sarapan', 'Breakfast'],
            'kitchen' => ['Dapur', 'Kitchen'],
            'refrigerator' => ['Kulkas', 'Refrigerator'],
            'hot_water' => ['Air panas', 'Hot water'],
            'bathtub' => ['Bathtub', 'Bathtub'],
            'smart_tv' => ['Smart TV', 'Smart TV'],
            'garden' => ['Taman', 'Garden'],
            'rice_field_view' => ['Pemandangan sawah', 'Rice field view'],
            'valley_view' => ['Pemandangan lembah', 'Valley view'],
            'private_parking' => ['Parkir pribadi', 'Private parking'],
            'daily_housekeeping' => ['Housekeeping harian', 'Daily housekeeping'],
        ],
    ];

    /** Adds what is missing and corrects names. Run it again after changing the list. */
    public static function seed(): void
    {
        $rows = [];
        foreach (self::STANDARD as $level => $amenities) {
            foreach ($amenities as $key => [$id, $en]) {
                $rows[] = ['ulid' => (string) Str::ulid(), 'key' => $key, 'level' => $level, 'name_id' => $id, 'name_en' => $en, 'created_at' => now(), 'updated_at' => now()];
            }
        }
        DB::table('amenities')->upsert($rows, ['key'], ['level', 'name_id', 'name_en', 'updated_at']);
    }

    /** The standard amenities and those of one workspace, in the order they are shown. */
    public static function available(int $tenantId): Builder
    {
        return Amenity::withoutGlobalScope(TenantScope::class)
            ->where(fn (Builder $query) => $query->whereNull('tenant_id')->orWhere('tenant_id', $tenantId))->orderBy('id');
    }

    /** "Wi-Fi", "wifi" and "WI FI" are the same amenity. */
    public static function plain(string $name): string
    {
        return preg_replace('/[^\pL\pN]+/u', '', mb_strtolower($name));
    }

    /** The amenity that already goes by this name. */
    public static function named(int $tenantId, AmenityLevel $level, string $name): ?Amenity
    {
        $plain = self::plain($name);

        return self::available($tenantId)->where('level', $level)->get()
            ->first(fn (Amenity $amenity) => in_array($plain, array_map(self::plain(...), array_filter([$amenity->name_id, $amenity->name_en])), true));
    }

    /**
     * Unit amenities by name. A name that is new becomes an amenity of the villa's own.
     *
     * @param  list<string>  $names
     * @return list<int>
     */
    public static function fromNames(int $tenantId, array $names): array
    {
        $ids = [];
        foreach ($names as $name) {
            if (self::plain($name) === '') {
                continue;
            }
            $amenity = self::named($tenantId, AmenityLevel::Unit, $name);
            if ($amenity === null) {
                $amenity = (new Amenity)->forceFill(['tenant_id' => $tenantId, 'level' => AmenityLevel::Unit, 'name_id' => trim($name)]);
                $amenity->save();
            }
            $ids[] = $amenity->id;
        }

        return $ids;
    }
}
