<?php

namespace App\Models;

use App\Enums\MessageChannel;
use App\Models\Concern\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A message the villa sends by itself. Without English text, English guests get the Indonesian one. */
class MessageTemplate extends Model
{
    use BelongsToTenant;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'channel' => MessageChannel::class,
            'is_active' => 'boolean',
        ];
    }

    public function logs(): HasMany
    {
        return $this->hasMany(MessageLog::class, 'template_id');
    }
}
