<?php

namespace App\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/** Use the same closed field lists on insert and when reading older records. */
final class AuditData
{
    private const PROFILE = ['name', 'slug', 'status', 'timezone', 'country_code'];

    private const PROPERTY = ['code', 'type', 'city', 'province', 'check_in_time', 'check_out_time'];

    private const TENANT = ['currency_code', 'locale', 'plan', 'is_trial', 'plan_ends_on', 'subdomain'];

    public static function values(string $event, ?array $input): ?array
    {
        $fields = match (Str::before($event, '.')) {
            'tenant' => [...self::PROFILE, ...self::TENANT, 'archived', 'owner_id'],
            'property' => [...self::PROFILE, ...self::PROPERTY],
            'role' => ['name', 'permissions'],
            'staff' => ['role_ids', 'property_access', 'property_ids'],
            'booking' => ['status', 'source', 'check_in', 'check_out', 'unit', 'guests', 'total_price'],
            'unit' => ['property_id', 'name', 'slug'],
            'block' => ['start_date', 'end_date', 'reason'],
            'payment' => ['amount', 'method'],
            'service' => ['name', 'price'],
            'charge' => ['amount', 'quantity'],
            'deposit' => ['amount', 'method'],
            'rate' => ['kind', 'start_date', 'end_date', 'price', 'weekend_price', 'min_nights'],
            'proof' => ['status', 'reason', 'amount'],
            'bank_account' => ['bank_name', 'account_ending'],
            'calendar' => ['channel', 'unit', 'start_date', 'end_date'],
            'housekeeping' => ['unit', 'status'],
            'maintenance' => ['unit', 'affects_guest'],
            'request' => ['area', 'unit'],
            'amenity' => ['name'],
            'website' => ['template', 'version', 'host', 'reason'],
            default => [],
        };
        $result = [];
        foreach (Arr::only($input ?? [], $fields) as $key => $value) {
            if ($value === null) {
                $result[$key] = null;
            } elseif (in_array($key, ['unit', 'guests', 'total_price', 'amount', 'price', 'weekend_price', 'min_nights', 'version', 'quantity'], true)) {
                if (is_int($value)) {
                    $result[$key] = $value;
                }
            } elseif (in_array($key, ['property_ids', 'role_ids', 'permissions'], true)) {
                if (is_array($value) && array_is_list($value)) {
                    $result[$key] = array_values(array_filter($value, fn ($item) => is_string($item) && ($key === 'permissions'
                        ? in_array($item, PermissionCatalog::NAMES, true) : Str::isUlid($item))));
                }
            } elseif (str_ends_with($key, '_id')) {
                if (is_string($value) && Str::isUlid($value)) {
                    $result[$key] = $value;
                }
            } elseif (in_array($key, ['archived', 'is_trial', 'affects_guest'], true) ? is_bool($value) : is_string($value)) {
                $result[$key] = $value;
            }
        }

        return $result ?: null;
    }

    public static function metadata(?array $input): ?array
    {
        $result = [];
        foreach (['subject_ulid', 'role', 'invitation', 'previous_owner', 'new_owner'] as $key) {
            if (is_string($input[$key] ?? null) && Str::isUlid($input[$key])) {
                $result[$key] = $input[$key];
            }
        }
        if (is_array($input['fields'] ?? null)) {
            $allowed = [...self::PROFILE, ...self::PROPERTY, ...self::TENANT, 'settings', 'address', 'description', 'email', 'phone', 'postal_code', 'latitude', 'longitude', 'permissions',
                'base_price', 'max_guests', 'amenities', 'is_published', 'property_id', 'start_date', 'end_date', 'reason', 'note',
                'unit_id', 'check_in', 'check_out', 'guests', 'guest_name', 'guest_email', 'guest_phone', 'internal_note',
                'weekend_price', 'min_nights', 'price', 'kind', 'bank_name', 'account_number', 'account_holder', 'photos'];
            $result['fields'] = array_values(array_filter($input['fields'], fn ($field) => in_array($field, $allowed, true)));
        }

        return $result ?: null;
    }
}
