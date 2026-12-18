<?php

namespace App\Support;

use App\Enums\TenantPlan;
use Illuminate\Validation\ValidationException;

/**
 * Which changes to the arrangement of pages and sections the plan allows. The draft that arrives is compared with
 * the stored one, so pages and sections from a larger plan stay editable after a downgrade and are never removed
 * automatically.
 */
final class WebsiteLayout
{
    /**
     * @param  array<string, mixed>  $before  The stored draft.
     * @param  array<string, mixed>  $after  The normalized draft that arrived.
     */
    public static function check(array $before, array $after, TenantPlan $plan): void
    {
        $pages = fn (array $content) => array_map(fn (array $page) => [$page['id'], $page['slug']], $content['pages']);
        // Extra pages and their addresses arrive with phase 3B.2.
        if ($pages($before) !== $pages($after)) {
            throw ValidationException::withMessages(['content.pages' => ['Adding, removing or moving pages is not available yet.']]);
        }
        if (WebsiteContract::get()['plans'][$plan->value]['edit_sections']) {
            return;
        }
        foreach ($after['pages'] as $i => $page) {
            $old = self::sections($before['pages'][$i]);
            $new = self::sections($page);
            abort_if(array_diff($new, $old) !== [], 402, "The {$plan->value} plan cannot add sections.");
            // A default section could not be added back on this plan, so it can only be hidden.
            $defaults = array_filter(array_diff($old, $new), fn (string $section) => ! str_starts_with($section, 's_'));
            abort_if($defaults !== [], 402, "The {$plan->value} plan cannot remove default sections. Hide them instead.");
            abort_if(array_values(array_intersect($old, $new)) !== $new, 402, "The {$plan->value} plan cannot change the order of sections.");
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
