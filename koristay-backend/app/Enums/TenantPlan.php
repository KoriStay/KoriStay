<?php

namespace App\Enums;

enum TenantPlan: string
{
    case Starter = 'starter';
    case Professional = 'professional';
    case Business = 'business';

    /**
     * The numbers on the pricing page. Null means no limit.
     *
     * @return array{properties: int, units: int, staff: ?int}
     */
    public function limits(): array
    {
        return match ($this) {
            self::Starter => ['properties' => 1, 'units' => 3, 'staff' => 3],
            self::Professional => ['properties' => 5, 'units' => 15, 'staff' => 15],
            self::Business => ['properties' => 15, 'units' => 50, 'staff' => null],
        };
    }
}
