<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A one-time code waiting to be entered. Each user has at most one.
 *
 * @property int $id
 * @property int $user_id
 * @property string $reference
 * @property string $phone
 * @property string $code_hash
 * @property int $attempts
 * @property CarbonImmutable $expires_at
 */
class PhoneVerification extends Model
{
    protected $guarded = [];

    protected $hidden = ['phone', 'code_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime'];
    }
}
