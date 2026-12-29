<?php

namespace App\Models;

use App\Enums\WebsiteDomainFailure;
use App\Enums\WebsiteDomainStatus;
use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

/** One host of the workspace's own domain. The domain and its www version each have their own status. */
class WebsiteDomain extends Model
{
    use BelongsToTenant, HasPublicUlid;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'www' => 'boolean',
            'is_primary' => 'boolean',
            'status' => WebsiteDomainStatus::class,
            'failure' => WebsiteDomainFailure::class,
            'checks_until' => 'immutable_datetime',
            'checked_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
        ];
    }
}
