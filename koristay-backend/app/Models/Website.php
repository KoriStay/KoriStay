<?php

namespace App\Models;

use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The villa website of one workspace. Until someone saves it, the workspace has none and editors see the default
 * draft with revision 0.
 */
class Website extends Model
{
    use BelongsToTenant, HasPublicUlid;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'draft' => 'array',
            'draft_revision' => 'integer',
            'draft_restored_from' => 'integer',
            'draft_updated_at' => 'immutable_datetime',
        ];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(WebsiteVersion::class);
    }

    /** Guests see the newest version. */
    public function live(): HasOne
    {
        return $this->hasOne(WebsiteVersion::class)->ofMany('number');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'draft_updated_by');
    }
}
