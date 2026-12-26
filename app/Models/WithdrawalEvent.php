<?php

namespace App\Models;

use App\Enums\WithdrawalStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $withdrawal_id
 * @property int|null $actor_id
 * @property WithdrawalStatus|null $from_status
 * @property WithdrawalStatus $to_status
 * @property string|null $note
 * @property CarbonImmutable $created_at
 * @property-read User|null $actor
 */
class WithdrawalEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'from_status' => WithdrawalStatus::class,
            'to_status' => WithdrawalStatus::class,
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
