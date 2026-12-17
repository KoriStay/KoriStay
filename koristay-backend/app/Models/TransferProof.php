<?php

namespace App\Models;

use App\Enums\ProofRejection;
use App\Enums\ProofStatus;
use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file a guest handed in to show a bank transfer. While one waits for staff, the booking keeps its dates.
 */
class TransferProof extends Model
{
    use BelongsToTenant, HasPublicUlid;

    /**
     * After this long without an answer the owner is reminded. The booking is never cancelled for it.
     */
    public const REMIND_AFTER_HOURS = 24;

    /**
     * Time a guest gets to send another proof after a rejection.
     */
    public const RETRY_MINUTES = 60;

    public const DISK = 'local';

    protected $guarded = ['*'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return [
            'status' => ProofStatus::class,
            'reject_reason' => ProofRejection::class,
            'size' => 'integer',
            'reviewed_at' => 'datetime',
            'reminded_at' => 'datetime',
        ];
    }

    public function overdue(): bool
    {
        return $this->status === ProofStatus::Submitted && $this->created_at->lte(now()->subHours(self::REMIND_AFTER_HOURS));
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
