<?php

namespace App\Models;

use App\Enums\InvitationType;
use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Database\Factories\TenantInvitationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantInvitation extends Model
{
    /** @use HasFactory<TenantInvitationFactory> */
    use BelongsToTenant, HasFactory, HasPublicUlid;

    protected $fillable = ['email'];

    protected $hidden = ['token_hash'];

    public function setEmailAttribute(string $email): void
    {
        $this->attributes['email'] = strtolower(trim($email));
    }

    protected function casts(): array
    {
        return [
            'type' => InvitationType::class,
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
