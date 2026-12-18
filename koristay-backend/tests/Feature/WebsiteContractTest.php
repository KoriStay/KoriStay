<?php

use App\Support\WebsiteContract;

// The contract is shared with Nuxt, so a mistake in it breaks both apps. These checks guard edits to the file.

const CONTRACT_TYPES = ['text', 'localized_text', 'localized_paragraphs', 'select', 'boolean', 'media', 'media_list', 'property_ref', 'repeater'];

function contractPattern(string $pattern): string
{
    return '~'.str_replace('~', '\~', $pattern).'~D';
}

/**
 * @return list<string>
 */
function contractFieldErrors(string $path, array $field, array $formats, bool $inItem = false): array
{
    $type = $field['type'] ?? null;
    if (! in_array($type, CONTRACT_TYPES, true)) {
        return ["{$path}: unknown type"];
    }
    $errors = [];
    $text = in_array($type, ['text', 'localized_text', 'localized_paragraphs'], true);
    if (! array_key_exists('default', $field)) {
        $errors[] = "{$path}: no default";
    }
    if ($text && (! is_int($field['max'] ?? null) || $field['max'] < 1)) {
        $errors[] = "{$path}: max";
    }
    if (($text || in_array($type, ['media', 'property_ref'], true)) !== is_bool($field['required'] ?? null)) {
        $errors[] = "{$path}: required";
    }
    if (isset($field['format']) && ! isset($formats[$field['format']])) {
        $errors[] = "{$path}: format";
    }
    if ($type === 'select' && (! ($field['options'] ?? []) || count(array_unique($field['options'])) !== count($field['options']))) {
        $errors[] = "{$path}: options";
    }
    if (in_array($type, ['media_list', 'repeater'], true) && ! (is_int($field['min'] ?? null) && is_int($field['max'] ?? null) && $field['min'] >= 0 && $field['min'] <= $field['max'])) {
        $errors[] = "{$path}: min and max";
    }
    if ($type === 'repeater') {
        if ($inItem || ! ($field['item'] ?? [])) {
            return [...$errors, "{$path}: repeater"];
        }
        foreach ($field['item'] as $key => $item) {
            if (in_array($item['type'] ?? null, ['repeater', 'media_list'], true)) {
                $errors[] = "{$path}.{$key}: lists inside an item";
            }
            array_push($errors, ...contractFieldErrors("{$path}.item.{$key}", $item, $formats, true));
        }
    }
    if (! array_key_exists('default', $field)) {
        return $errors;
    }

    $value = $field['default'];
    $valid = match ($type) {
        'text' => $value === null || (is_string($value) && trim($value) === $value && $value !== '' && mb_strlen($value) <= $field['max']
            && (! isset($field['format']) || preg_match(contractPattern($formats[$field['format']]), $value))),
        'localized_text', 'localized_paragraphs' => is_array($value) && array_keys($value) === ['id', 'en']
            && ! ($value['id'] === null && $value['en'] !== null)
            && collect($value)->every(fn ($text) => $text === null || (is_string($text) && $text !== '' && mb_strlen($text) <= $field['max']
                && ($type === 'localized_paragraphs' || ! str_contains($text, "\n")))),
        'select' => in_array($value, $field['options'] ?? [], true),
        'boolean' => is_bool($value),
        'media', 'property_ref' => $value === null,
        'media_list', 'repeater' => $value === [],
    };

    return $valid ? $errors : [...$errors, "{$path}: default"];
}

it('describes every field with a known type, limits and a valid default', function () {
    $contract = WebsiteContract::get();
    $formats = $contract['formats'];
    foreach ($formats as $pattern) {
        expect(@preg_match(contractPattern($pattern), ''))->not->toBeFalse();
    }
    $errors = [];
    foreach ($contract['groups'] as $group => $fields) {
        foreach ($fields as $key => $field) {
            array_push($errors, ...contractFieldErrors("groups.{$group}.{$key}", $field, $formats));
        }
    }
    foreach ($contract['theme'] as $key => $field) {
        array_push($errors, ...contractFieldErrors("theme.{$key}", $field, $formats));
        // Laravel stores a theme that only follows the template as null.
        if ($field['type'] !== 'select' || $field['default'] !== 'template') {
            $errors[] = "theme.{$key}: follows the template by default";
        }
    }
    foreach ($contract['page']['fields'] as $key => $field) {
        array_push($errors, ...contractFieldErrors("page.{$key}", $field, $formats));
    }
    foreach ($contract['sections'] as $type => $section) {
        if (! preg_match(contractPattern($contract['ids']['section']), $type) || str_starts_with($type, 's_')) {
            $errors[] = "sections.{$type}: name";
        }
        if ($section['max_per_page'] !== null && $section['max_per_page'] < 1) {
            $errors[] = "sections.{$type}: max_per_page";
        }
        foreach ($section['fields'] as $key => $field) {
            array_push($errors, ...contractFieldErrors("sections.{$type}.{$key}", $field, $formats));
        }
    }

    expect($errors)->toBe([])
        ->and($contract['templates'])->toContain($contract['default_template'])
        ->and(array_keys($contract['plans']))->toBe(['starter', 'professional', 'business'])
        ->and(WebsiteContract::unitPhotoLimit())->toBe(20);
});

it('starts a new website with default sections that fit the page rules', function () {
    $contract = WebsiteContract::get();
    $home = collect($contract['default_home']);

    expect($home->pluck('id')->duplicates())->toBeEmpty()
        ->and($home->count())->toBeLessThanOrEqual($contract['limits']['sections_per_page']);
    foreach ($home as $section) {
        expect($section['id'])->toMatch(contractPattern($contract['ids']['section']))->not->toStartWith('s_')
            ->and($contract['sections'])->toHaveKey($section['type'])
            ->and($section['visible'])->toBeBool();
    }
    foreach ($home->countBy('type') as $type => $count) {
        $max = $contract['sections'][$type]['max_per_page'];
        expect($max === null || $count <= $max)->toBeTrue();
    }
});

it('tells generated identifiers apart from default ones', function () {
    $ids = array_map(contractPattern(...), WebsiteContract::get()['ids']);

    foreach (['hero', 'about', 's_ab12cd34'] as $valid) {
        expect($valid)->toMatch($ids['section']);
    }
    foreach (['s_AB12', 'x', 's_ab12cd345', 'Hero', "hero\n"] as $invalid) {
        expect(preg_match($ids['section'], $invalid))->toBe(0);
    }
    expect('home')->toMatch($ids['page'])->and('p_0a1b2c3d')->toMatch($ids['page'])
        ->and(preg_match($ids['page'], 'p_x'))->toBe(0)
        ->and('i_0a1b2c3d')->toMatch($ids['item'])->and(preg_match($ids['item'], 'i_0a1b'))->toBe(0);
});

it('catches broken field definitions', function () {
    expect(contractFieldErrors('a', ['type' => 'select', 'options' => ['left'], 'default' => 'right'], []))->toBe(['a: default'])
        ->and(contractFieldErrors('b', ['type' => 'text', 'required' => false, 'default' => null], []))->toBe(['b: max'])
        ->and(contractFieldErrors('c', ['type' => 'localized_text', 'max' => 5, 'required' => true, 'default' => ['id' => null, 'en' => 'Hi']], []))->toBe(['c: default'])
        ->and(contractFieldErrors('d', ['type' => 'repeater', 'min' => 0, 'max' => 2, 'default' => [], 'item' => [
            'x' => ['type' => 'repeater', 'min' => 0, 'max' => 1, 'default' => [], 'item' => ['y' => ['type' => 'boolean', 'default' => true]]],
        ]], []))->toContain('d.x: lists inside an item', 'd.item.x: repeater');
});
