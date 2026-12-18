<?php

namespace App\Support;

use App\Enums\TenantPlan;

/**
 * Which changes to the theme and the arrangement of pages and sections the plan allows. The draft that arrives is compared with
 * the stored one, so pages and sections from a larger plan stay editable after a downgrade and are never removed
 * automatically. A plan without extra pages may still remove the ones it has, but not add, move or readdress them, and a
 * plan without themes may only return to the template's own style.
 */
final class WebsiteLayout
{
    /**
     * @param  array<string, mixed>  $before  The stored draft.
     * @param  array<string, mixed>  $after  The normalized draft that arrived.
     */
    public static function check(array $before, array $after, TenantPlan $plan): void
    {
        $rules = WebsiteContract::get()['plans'][$plan->value];
        $theme = $after['theme'] !== null && WebsiteContent::canonical($after['theme']) !== WebsiteContent::canonical($before['theme']);
        abort_if($theme && ! $rules['theme'], 402, "The {$plan->value} plan cannot change the theme.");
        $old = array_column($before['pages'], null, 'id');
        $new = array_column($after['pages'], null, 'id');

        if (array_diff_key($new, $old) !== []) {
            abort_if($rules['extra_pages'] === 0, 402, "The {$plan->value} plan cannot add pages.");
            abort_if(count($new) - 1 > $rules['extra_pages'], 402, "The {$plan->value} plan has room for {$rules['extra_pages']} extra pages.");
        }
        if ($rules['extra_pages'] === 0) {
            abort_if(array_keys(array_intersect_key($old, $new)) !== array_keys($new), 402, "The {$plan->value} plan cannot change the order of pages.");
            foreach ($new as $id => $page) {
                abort_if($page['slug'] !== $old[$id]['slug'], 402, "The {$plan->value} plan cannot change page addresses.");
            }
        }
        if ($rules['edit_sections']) {
            return;
        }
        // Sections that moved to another page count as added there.
        foreach (array_intersect_key($new, $old) as $id => $page) {
            $was = self::sections($old[$id]);
            $is = self::sections($page);
            abort_if(array_diff($is, $was) !== [], 402, "The {$plan->value} plan cannot add sections.");
            // A default section could not be added back on this plan, so it can only be hidden.
            $defaults = array_filter(array_diff($was, $is), fn (string $section) => ! str_starts_with($section, 's_'));
            abort_if($defaults !== [], 402, "The {$plan->value} plan cannot remove default sections. Hide them instead.");
            abort_if(array_values(array_intersect($was, $is)) !== $is, 402, "The {$plan->value} plan cannot change the order of sections.");
        }
    }

    /**
     * @param  array<string, mixed>  $page
     * @return list<string>
     */
    private static function sections(array $page): array
    {
        return array_map(fn (array $section) => $section['id'].':'.$section['type'], $page['sections']);
    }
}
