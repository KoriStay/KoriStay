<?php

namespace App\Models;

use App\Models\Concern\BelongsToTenant;
use App\Models\Concern\HasPublicUlid;
use Illuminate\Database\Eloquent\Model;

/**
 * An account guests of a villa website transfer to.
 */
class BankAccount extends Model
{
    use BelongsToTenant, HasPublicUlid;

    protected $fillable = ['bank_name', 'account_number', 'account_holder'];
}
