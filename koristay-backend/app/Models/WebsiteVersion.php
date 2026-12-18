<?php

namespace App\Models;

use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A published website. The database refuses to change it. */
class WebsiteVersion extends Model
{
    use BelongsToTenant, HasPublicUlid;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'number' => 'integer',
            'schema_version' => 'integer',
            'restored_from' => 'integer',
            'published_at' => 'immutable_datetime',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
