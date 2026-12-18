<?php

namespace App\Support;

use App\Enums\MediaStatus;
use App\Models\Media;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\Unit;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Checks website content against contracts/website/sections.json and brings it into one shape: every field present,
 * text trimmed, empty text null. Properties and units that no longer exist are dropped, because the editor cannot
 * know that they were deleted. Errors use the path of the value in the content, such as
 * `content.pages.0.sections.1.content.title.id`.
 */
final class WebsiteContent
{
    private const TOP = ['schema_version', 'template', 'brand', 'theme', 'contact', 'legal', 'seo', 'properties', 'unit_order', 'pages'];

    private const GROUPS = ['brand', 'contact', 'legal', 'seo'];

    private const MAX_UNITS = 1000;

    private const MAX_ERRORS = 100;

    private array $contract;

    /** @var array<string, string> */
    private array $errors = [];

    /** @var array<string, list<string>> Paths where each photo is used. */
    private array $media = [];

    /** @var array<string, int> */
    private array $mediaIds = [];

    /** @var array<string, true> */
    private array $sectionIds = [];

    /** @var array<string, true>|null */
    private ?array $properties = null;

    /** @var array<int, true>|null */
    private ?array $units = null;

    public function __construct()
    {
        $this->contract = WebsiteContract::get();
    }

    /**
     * The draft of a new website: the default home page, with the workspace's name and contact details.
     *
     * @return array<string, mixed>
     */
    public static function defaults(Tenant $tenant): array
    {
        $contract = WebsiteContract::get();
        $values = fn (array $fields) => array_map(fn (array $field) => $field['default'], $fields);
        $name = fn (int $max) => trim(mb_substr(trim($tenant->name), 0, $max)) ?: null;
        $content = [
            'schema_version' => $contract['schema_version'],
            'template' => $contract['default_template'],
            ...array_combine(self::GROUPS, array_map(fn (string $group) => $values($contract['groups'][$group]), self::GROUPS)),
            'theme' => null,
            'properties' => [],
            'unit_order' => [],
            'pages' => [[
                'id' => 'home',
                'slug' => '',
                ...$values(Arr::except($contract['page']['fields'], 'slug')),
                'sections' => array_map(fn (array $section) => [
                    ...$section, 'content' => $values($contract['sections'][$section['type']]['fields']),
                ], $contract['default_home']),
            ]],
        ];
        $content['pages'][0]['title'] = ['id' => 'Beranda', 'en' => 'Home'];
        $content['brand']['name'] = $name($contract['groups']['brand']['name']['max']);
        foreach ($content['pages'][0]['sections'] as &$section) {
            if ($section['type'] === 'hero') {
                $section['content']['title']['id'] = $name($contract['sections']['hero']['fields']['title']['max']);
            }
        }
        unset($section);
        $contact = $contract['groups']['contact'];
        foreach (['email' => $tenant->email, 'whatsapp' => $tenant->phone] as $key => $value) {
            if (is_string($value) && mb_strlen($value) <= $contact[$key]['max']
                && preg_match(self::pattern($contract['formats'][$contact[$key]['format']]), $value)) {
                $content['contact'][$key] = $value;
            }
        }

        return $content;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function normalize(mixed $input): array
    {
        $this->errors = $this->media = $this->mediaIds = $this->sectionIds = [];
        if (! $this->isObject($input) || $input === []) {
            throw ValidationException::withMessages(['content' => ['The content must be an object.']]);
        }
        $this->unknown('content', $input, self::TOP);
        if (($input['schema_version'] ?? null) !== $this->contract['schema_version']) {
            $this->error('content.schema_version', 'Use schema version '.$this->contract['schema_version'].'.');
        }
        $template = $input['template'] ?? $this->contract['default_template'];
        if (! in_array($template, $this->contract['templates'], true)) {
            $this->error('content.template', 'Choose one of: '.implode(', ', $this->contract['templates']).'.');
        }
        // Theme settings arrive with the theme editor in phase 3B.
        if (($input['theme'] ?? null) !== null) {
            $this->error('content.theme', 'Themes are not available yet.');
        }

        $content = ['schema_version' => $this->contract['schema_version'], 'template' => $template];
        foreach (self::GROUPS as $group) {
            $content[$group] = $this->object("content.{$group}", $this->contract['groups'][$group], $input[$group] ?? null);
        }
        $content += [
            'theme' => null,
            'properties' => $this->propertyTexts($input['properties'] ?? null),
            'unit_order' => $this->unitOrder($input['unit_order'] ?? null),
            'pages' => $this->pages($input['pages'] ?? null),
        ];
        $this->checkMedia();
        if ($this->errors) {
            throw ValidationException::withMessages(array_map(fn (string $message) => [$message], $this->errors));
        }

        return $content;
    }

    /**
     * Photos used anywhere in the content last normalized, by ULID.
     *
     * @return array<string, int>
     */
    public function mediaIds(): array
    {
        return $this->mediaIds;
    }

    /**
     * What a visible page or section still needs before guests can see it. Hidden sections are skipped.
     *
     * @param  array<string, mixed>  $content  Normalized content.
     * @return array<string, string>
     */
    public function publishErrors(array $content): array
    {
        $errors = $media = [];
        foreach (self::GROUPS as $group) {
            $this->required("content.{$group}", $this->contract['groups'][$group], $content[$group], $errors, $media);
        }
        foreach ($content['pages'] as $i => $page) {
            $fields = $this->contract['page']['fields'];
            $this->required("content.pages.{$i}", $page['id'] === 'home' ? Arr::except($fields, 'slug') : $fields, $page, $errors, $media);
            foreach ($page['sections'] as $j => $section) {
                if ($section['visible']) {
                    $this->required("content.pages.{$i}.sections.{$j}.content", $this->contract['sections'][$section['type']]['fields'], $section['content'], $errors, $media);
                }
            }
        }
        if ($media) {
            $ready = Media::query()->whereIn('ulid', array_keys($media))->where('status', MediaStatus::Ready)->pluck('ulid')->flip();
            foreach ($media as $ulid => $paths) {
                foreach (isset($ready[$ulid]) ? [] : $paths as $path) {
                    $errors[$path] = 'This photo is not ready yet.';
                }
            }
        }

        return $errors;
    }

    /**
     * Pages and sections in order. Until phase 3B, editors change what is in them but not which there are.
     *
     * @param  array<string, mixed>  $content
     * @return list<array{0: string, 1: ?string, 2: list<string>}>
     */
    public static function layout(array $content): array
    {
        return array_map(fn (array $page) => [$page['id'], $page['slug'],
            array_map(fn (array $section) => $section['id'].':'.$section['type'], $page['sections'])], $content['pages']);
    }

    /**
     * How many parts differ: each group, each page's own fields, and each section. Pages or sections that were added,
     * removed or moved count once each.
     *
     * @param  array<string, mixed>  $draft
     * @param  array<string, mixed>  $published
     */
    public static function changes(array $draft, array $published): int
    {
        $same = fn ($a, $b) => self::canonical($a) === self::canonical($b);
        $count = 0;
        foreach (['template', 'theme', 'properties', 'unit_order', ...self::GROUPS] as $key) {
            $count += $same($draft[$key] ?? null, $published[$key] ?? null) ? 0 : 1;
        }
        $before = array_column($published['pages'], null, 'id');
        $count += $same(array_keys($before), array_column($draft['pages'], 'id')) ? 0 : 1;
        foreach ($draft['pages'] as $page) {
            $old = $before[$page['id']] ?? null;
            if ($old === null) {
                $count++;

                continue;
            }
            $count += $same(Arr::except($page, 'sections'), Arr::except($old, 'sections')) ? 0 : 1;
            $sections = array_column($old['sections'], null, 'id');
            $count += $same(array_keys($sections), array_column($page['sections'], 'id')) ? 0 : 1;
            foreach ($page['sections'] as $section) {
                $count += $same($section, $sections[$section['id']] ?? null) ? 0 : 1;
            }
            $count += count(array_diff(array_keys($sections), array_column($page['sections'], 'id')));
        }

        return $count + count(array_diff(array_keys($before), array_column($draft['pages'], 'id')));
    }

    /** Objects come back from jsonb with their keys in another order. */
    public static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $value = array_map(self::canonical(...), $value);
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    private static function pattern(string $pattern): string
    {
        return '~'.str_replace('~', '\~', $pattern).'~D';
    }

    /**
     * @param  array<string, array<string, mixed>>  $fields
     * @return array<string, mixed>
     */
    private function object(string $path, array $fields, mixed $value): array
    {
        if ($value !== null && ! $this->isObject($value)) {
            $this->error($path, 'Must be an object.');
        }
        $value = $this->isObject($value) ? $value : [];
        $this->unknown($path, $value, array_keys($fields));
        $result = [];
        foreach ($fields as $key => $field) {
            $result[$key] = array_key_exists($key, $value) ? $this->field("{$path}.{$key}", $field, $value[$key]) : $field['default'];
        }

        return $result;
    }

    private function field(string $path, array $field, mixed $value): mixed
    {
        return match ($field['type']) {
            'text' => $this->text($path, $field, $value),
            'localized_text' => $this->localized($path, $field, $value, false),
            'localized_paragraphs' => $this->localized($path, $field, $value, true),
            'select' => in_array($value, $field['options'], true) ? $value
                : $this->invalid($path, 'Choose one of: '.implode(', ', $field['options']).'.', $field['default']),
            'boolean' => is_bool($value) ? $value : $this->invalid($path, 'Must be true or false.', $field['default']),
            'media' => $this->photo($path, $value),
            'property_ref' => $this->property($path, $value),
            'media_list' => $this->photos($path, $field, $value),
            'repeater' => $this->repeater($path, $field, $value),
        };
    }

    private function text(string $path, array $field, mixed $value): ?string
    {
        $text = $this->string($path, $value, $field['max'], false);
        if ($text === null || ! isset($field['format'])) {
            return $text;
        }
        if ($field['format'] === 'hex_color') {
            $text = strtolower($text);
        }
        if (! preg_match(self::pattern($this->contract['formats'][$field['format']]), $text)) {
            return $this->invalid($path, 'Has the wrong format.', null);
        }
        if (isset($field['contrast_with']) && $this->contrast($text, $field['contrast_with']) < $field['min_contrast']) {
            return $this->invalid($path, 'White text on this colour is hard to read. Choose a darker colour.', null);
        }

        return $text;
    }

    /**
     * @return array{id: ?string, en: ?string}
     */
    private function localized(string $path, array $field, mixed $value, bool $paragraphs): array
    {
        $result = array_fill_keys($this->contract['locales'], null);
        if ($value === null) {
            return $result;
        }
        if (! $this->isObject($value)) {
            return $this->invalid($path, 'Must be an object with id and en.', $result);
        }
        $this->unknown($path, $value, $this->contract['locales']);
        foreach ($result as $locale => $_) {
            $result[$locale] = $this->string("{$path}.{$locale}", $value[$locale] ?? null, $field['max'], $paragraphs);
        }
        if ($result['en'] !== null && $result['id'] === null) {
            $this->error("{$path}.en", 'Write the Indonesian text first.');
        }

        return $result;
    }

    private function string(string $path, mixed $value, int $max, bool $paragraphs): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8')) {
            return $this->invalid($path, 'Must be text.', null);
        }
        $value = trim(str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $value));
        if ($paragraphs) {
            // Paragraphs are separated by one empty line.
            $value = preg_replace("/\n{3,}/", "\n\n", $value);
        }
        if ($value === '') {
            return null;
        }
        if (preg_match($paragraphs ? '/[\x00-\x09\x0B-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/', $value)) {
            return $this->invalid($path, $paragraphs ? 'Contains characters that are not allowed.' : 'Must be one line.', null);
        }
        if (mb_strlen($value) > $max) {
            return $this->invalid($path, "May have at most {$max} characters.", null);
        }

        return $value;
    }

    private function photo(string $path, mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value) || ! Str::isUlid($value)) {
            return $this->invalid($path, 'Choose a photo from the library.', null);
        }
        $value = strtoupper($value);
        $this->media[$value][] = $path;

        return $value;
    }

    /**
     * @return list<string>
     */
    private function photos(string $path, array $field, mixed $value): array
    {
        $value ??= [];
        if (! is_array($value) || ! array_is_list($value)) {
            return $this->invalid($path, 'Must be a list of photos.', []);
        }
        if (count($value) > $field['max']) {
            return $this->invalid($path, "May have at most {$field['max']} photos.", []);
        }
        $result = [];
        foreach ($value as $i => $photo) {
            $result[] = $this->photo("{$path}.{$i}", $photo);
        }
        if (count(array_unique($result)) !== count($result)) {
            $this->error($path, 'Each photo can be used once.');
        }

        return $result;
    }

    /** A property that was deleted means every property again. */
    private function property(string $path, mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value) || ! Str::isUlid($value)) {
            return $this->invalid($path, 'Choose a property.', null);
        }
        $value = strtoupper($value);

        return isset($this->properties()[$value]) ? $value : null;
    }

    /**
     * @return list<array{id: string, content: array<string, mixed>}>
     */
    private function repeater(string $path, array $field, mixed $value): array
    {
        $value ??= [];
        if (! is_array($value) || ! array_is_list($value)) {
            return $this->invalid($path, 'Must be a list.', []);
        }
        if (count($value) > $field['max']) {
            return $this->invalid($path, "May have at most {$field['max']} items.", []);
        }
        $result = $seen = [];
        foreach ($value as $i => $item) {
            $itemPath = "{$path}.{$i}";
            if (! $this->isObject($item)) {
                $this->error($itemPath, 'Must be an object.');

                continue;
            }
            $this->unknown($itemPath, $item, ['id', 'content']);
            $id = $item['id'] ?? null;
            if (! is_string($id) || ! preg_match(self::pattern($this->contract['ids']['item']), $id)) {
                $this->error("{$itemPath}.id", 'Has the wrong format.');
            } elseif (isset($seen[$id])) {
                $this->error("{$itemPath}.id", 'Is used twice.');
            }
            $seen[$id] = true;
            $result[] = ['id' => $id, 'content' => $this->object("{$itemPath}.content", $field['item'], $item['content'] ?? null)];
        }

        return $result;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function propertyTexts(mixed $value): array
    {
        $path = 'content.properties';
        $value ??= [];
        if (! is_array($value) || ! array_is_list($value) || count($value) > 200) {
            return $this->invalid($path, 'Must be a list of properties.', []);
        }
        $fields = $this->contract['groups']['property_texts'];
        $result = $seen = [];
        foreach ($value as $i => $item) {
            $itemPath = "{$path}.{$i}";
            if (! $this->isObject($item)) {
                $this->error($itemPath, 'Must be an object.');

                continue;
            }
            $this->unknown($itemPath, $item, ['id', ...array_keys($fields)]);
            $id = $item['id'] ?? null;
            if (! is_string($id) || ! Str::isUlid($id)) {
                $this->error("{$itemPath}.id", 'Choose a property.');

                continue;
            }
            $id = strtoupper($id);
            if (isset($seen[$id])) {
                $this->error("{$itemPath}.id", 'Is used twice.');
            }
            $seen[$id] = true;
            $texts = $this->object($itemPath, $fields, Arr::except($item, 'id'));
            if (isset($this->properties()[$id])) {
                $result[] = ['id' => $id, ...$texts];
            }
        }

        return $result;
    }

    /**
     * @return list<int>
     */
    private function unitOrder(mixed $value): array
    {
        $path = 'content.unit_order';
        $value ??= [];
        if (! is_array($value) || ! array_is_list($value) || count($value) > self::MAX_UNITS) {
            return $this->invalid($path, 'Must be a list of units.', []);
        }
        foreach ($value as $i => $id) {
            if (! is_int($id) || $id < 1) {
                $this->error("{$path}.{$i}", 'Choose a unit.');
            }
        }
        if (count(array_unique($value)) !== count($value)) {
            $this->error($path, 'Each unit can be listed once.');
        }
        $this->units ??= Unit::query()->pluck('id')->flip()->map(fn () => true)->all();

        return array_values(array_filter($value, fn ($id) => is_int($id) && isset($this->units[$id])));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pages(mixed $value): array
    {
        $path = 'content.pages';
        $max = 1 + max(array_column($this->contract['plans'], 'extra_pages'));
        if (! is_array($value) || ! array_is_list($value) || $value === [] || count($value) > $max) {
            return $this->invalid($path, "Must list the home page first, and at most {$max} pages.", []);
        }
        $fields = $this->contract['page']['fields'];
        $result = $ids = $slugs = [];
        foreach ($value as $i => $page) {
            $pagePath = "{$path}.{$i}";
            if (! $this->isObject($page)) {
                $this->error($pagePath, 'Must be an object.');

                continue;
            }
            $this->unknown($pagePath, $page, ['id', ...array_keys($fields), 'sections']);
            $id = $page['id'] ?? null;
            if (! is_string($id) || ! preg_match(self::pattern($this->contract['ids']['page']), $id)) {
                $this->error("{$pagePath}.id", 'Has the wrong format.');
            } elseif (isset($ids[$id])) {
                $this->error("{$pagePath}.id", 'Is used twice.');
            } elseif (($id === 'home') !== ($i === 0)) {
                $this->error("{$pagePath}.id", 'The home page comes first.');
            }
            $ids[$id] = true;

            if ($id === 'home') {
                // Request middleware turns the empty slug into null.
                if (! in_array($page['slug'] ?? null, [null, ''], true)) {
                    $this->error("{$pagePath}.slug", 'The home page has no address of its own.');
                }
                $slug = '';
            } else {
                $slug = $this->text("{$pagePath}.slug", $fields['slug'], $page['slug'] ?? null);
                if ($slug !== null && in_array($slug, $this->contract['page']['reserved_slugs'], true)) {
                    $slug = $this->invalid("{$pagePath}.slug", 'This address is used by the website itself.', null);
                } elseif ($slug !== null && isset($slugs[$slug])) {
                    $this->error("{$pagePath}.slug", 'Is used twice.');
                }
                $slugs[$slug] = true;
            }
            $result[] = [
                'id' => $id,
                'slug' => $slug,
                ...$this->object($pagePath, Arr::except($fields, 'slug'), Arr::except($page, ['id', 'slug', 'sections'])),
                'sections' => $this->sections("{$pagePath}.sections", $page['sections'] ?? null),
            ];
        }

        return $result;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sections(string $path, mixed $value): array
    {
        $value ??= [];
        $max = $this->contract['limits']['sections_per_page'];
        if (! is_array($value) || ! array_is_list($value) || count($value) > $max) {
            return $this->invalid($path, "Must be a list of at most {$max} sections.", []);
        }
        $defaults = array_column($this->contract['default_home'], 'type', 'id');
        $result = $counts = [];
        foreach ($value as $i => $section) {
            $sectionPath = "{$path}.{$i}";
            if (! $this->isObject($section)) {
                $this->error($sectionPath, 'Must be an object.');

                continue;
            }
            $this->unknown($sectionPath, $section, ['id', 'type', 'visible', 'content']);
            $type = $section['type'] ?? null;
            if (! is_string($type) || ! isset($this->contract['sections'][$type])) {
                $this->error("{$sectionPath}.type", 'Unknown section type.');

                continue;
            }
            $id = $section['id'] ?? null;
            if (! is_string($id) || ! preg_match(self::pattern($this->contract['ids']['section']), $id)) {
                $this->error("{$sectionPath}.id", 'Has the wrong format.');
            } elseif (! str_starts_with($id, 's_') && ($defaults[$id] ?? null) !== $type) {
                $this->error("{$sectionPath}.id", 'Only default sections use this kind of identifier.');
            } elseif (isset($this->sectionIds[$id])) {
                $this->error("{$sectionPath}.id", 'Is used twice.');
            }
            $this->sectionIds[$id] = true;
            $counts[$type] = ($counts[$type] ?? 0) + 1;
            $perPage = $this->contract['sections'][$type]['max_per_page'];
            if ($perPage !== null && $counts[$type] > $perPage) {
                $this->error("{$sectionPath}.type", "A page can have at most {$perPage} of these sections.");
            }
            $visible = $section['visible'] ?? true;
            if (! is_bool($visible)) {
                $visible = $this->invalid("{$sectionPath}.visible", 'Must be true or false.', true);
            }
            $result[] = [
                'id' => $id,
                'type' => $type,
                'visible' => $visible,
                'content' => $this->object("{$sectionPath}.content", $this->contract['sections'][$type]['fields'], $section['content'] ?? null),
            ];
        }

        return $result;
    }

    /** Photos must belong to the workspace and must not have failed. Unknown photos are not named. */
    private function checkMedia(): void
    {
        if (! $this->media) {
            return;
        }
        $found = Media::query()->whereIn('ulid', array_keys($this->media))->where('status', '!=', MediaStatus::Failed)->pluck('id', 'ulid');
        foreach ($this->media as $ulid => $paths) {
            if (isset($found[$ulid])) {
                $this->mediaIds[$ulid] = $found[$ulid];

                continue;
            }
            foreach ($paths as $path) {
                $this->error($path, 'Choose a photo from the library.');
            }
        }
    }

    /**
     * @param  array<string, string>  $errors
     * @param  array<string, list<string>>  $media
     */
    private function required(string $path, array $fields, array $values, array &$errors, array &$media): void
    {
        foreach ($fields as $key => $field) {
            $value = $values[$key] ?? null;
            $fieldPath = "{$path}.{$key}";
            $type = $field['type'];
            $empty = match ($type) {
                'localized_text', 'localized_paragraphs' => ($value['id'] ?? null) === null,
                'text', 'media', 'property_ref' => $value === null,
                default => false,
            };
            if (($field['required'] ?? false) && $empty) {
                // For text in two languages, the Indonesian one is required.
                $errors[$fieldPath.(str_starts_with($type, 'localized') ? '.id' : '')] = 'Fill this in before publishing.';
            }
            if (in_array($type, ['media_list', 'repeater'], true) && count($value ?? []) < $field['min']) {
                $errors[$fieldPath] = "Add at least {$field['min']} before publishing.";
            }
            if ($type === 'media' && $value !== null) {
                $media[$value][] = $fieldPath;
            } elseif ($type === 'media_list') {
                foreach ($value as $i => $photo) {
                    $media[$photo][] = "{$fieldPath}.{$i}";
                }
            } elseif ($type === 'repeater') {
                foreach ($value as $i => $item) {
                    $this->required("{$fieldPath}.{$i}.content", $field['item'], $item['content'], $errors, $media);
                }
            }
        }
    }

    /**
     * WCAG contrast between two colours written as #rrggbb.
     */
    private function contrast(string $color, string $against): float
    {
        $luminance = function (string $hex): float {
            $channels = array_map(function (string $pair): float {
                $value = hexdec($pair) / 255;

                return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            }, str_split(substr($hex, 1), 2));

            return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        };
        [$light, $dark] = [max($luminance($color), $luminance($against)), min($luminance($color), $luminance($against))];

        return ($light + 0.05) / ($dark + 0.05);
    }

    /**
     * @return array<string, true>
     */
    private function properties(): array
    {
        return $this->properties ??= Property::query()->pluck('ulid')->flip()->map(fn () => true)->all();
    }

    private function isObject(mixed $value): bool
    {
        return is_array($value) && ($value === [] || ! array_is_list($value));
    }

    /**
     * @param  array<string, mixed>  $value
     * @param  list<string>  $allowed
     */
    private function unknown(string $path, array $value, array $allowed): void
    {
        foreach (array_diff(array_keys($value), $allowed) as $key) {
            $this->error("{$path}.{$key}", 'Unknown field.');
        }
    }

    private function invalid(string $path, string $message, mixed $fallback): mixed
    {
        $this->error($path, $message);

        return $fallback;
    }

    private function error(string $path, string $message): void
    {
        if (count($this->errors) < self::MAX_ERRORS) {
            $this->errors[$path] ??= $message;
        }
    }
}
