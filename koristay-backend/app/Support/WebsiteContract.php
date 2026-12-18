<?php

namespace App\Support;

use RuntimeException;

/**
 * Reads contracts/website/sections.json, the one description of website content that Laravel and Nuxt share.
 * The folder sits beside the backend, so a deploy has to ship it too.
 */
final class WebsiteContract
{
    private static ?array $contract = null;

    public static function path(): string
    {
        return base_path('../contracts/website/sections.json');
    }

    /**
     * @return array<string, mixed>
     */
    public static function get(): array
    {
        if (self::$contract === null) {
            $json = is_readable(self::path()) ? file_get_contents(self::path()) : false;
            if ($json === false) {
                throw new RuntimeException('The website contract is missing at '.self::path().'.');
            }
            self::$contract = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        }

        return self::$contract;
    }

    public static function unitPhotoLimit(): int
    {
        return self::get()['limits']['unit_photos'];
    }
}
