<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * The verified M-PESA number an organizer's withdrawals go to.
 *
 * @property int $id
 * @property int $user_id
 * @property string $phone
 * @property CarbonImmutable $verified_at
 */
class PayoutDestination extends Model
{
    protected $guarded = [];

    protected $hidden = ['phone'];

    protected function casts(): array
    {
        return ['verified_at' => 'immutable_datetime'];
    }
}
