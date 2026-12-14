<?php

namespace App\Models\Concern;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Support\Str;

trait HasPublicUlid
{
    use HasUlids;

    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function newUniqueId(): string
    {
        return (string) Str::ulid();
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    public function setUlidAttribute(string $value): void
    {
        if ($this->exists && $value !== $this->getRawOriginal('ulid')) {
            throw new \LogicException('Public identifiers are immutable.');
        }
        $this->attributes['ulid'] = $value;
    }
}
