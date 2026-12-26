<?php

namespace App\Models;

use App\Enums\WithdrawalStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $organizer_id
 * @property string $reference Also the provider's OriginatorConversationID and part of the callback URL, so never shown to users.
 * @property string $idempotency_key
 * @property int $amount
 * @property string $currency
 * @property string $phone
 * @property WithdrawalStatus $status
 * @property string|null $gateway
 * @property int $attempts
 * @property CarbonImmutable|null $next_attempt_at
 * @property string|null $conversation_id
 * @property string|null $transaction_id
 * @property string|null $result_code
 * @property string|null $result_desc
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $completed_at
 * @property int|null $resolved_by
 * @property CarbonImmutable|null $resolved_at
 * @property CarbonImmutable $created_at
 * @property-read User $organizer
 * @property-read User|null $resolver
 */
class Withdrawal extends Model
{
    protected $guarded = [];

    protected $hidden = ['reference', 'idempotency_key', 'phone', 'conversation_id'];

    protected function casts(): array
    {
        return [
            'status' => WithdrawalStatus::class,
            'next_attempt_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** @return HasMany<WithdrawalEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(WithdrawalEvent::class);
    }

    /** The reference people see and quote. */
    public function number(): string
    {
        return 'WD-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Atomically move the withdrawal from one status to another and record it.
     * Returns false when another request already moved it.
     *
     * @param  list<WithdrawalStatus>  $from
     * @param  array<string, mixed>  $attributes
     */
    public function transition(array $from, WithdrawalStatus $to, array $attributes = [], ?string $note = null, ?User $actor = null): bool
    {
        return DB::transaction(function () use ($from, $to, $attributes, $note, $actor) {
            $current = static::query()->lockForUpdate()->findOrFail($this->id)->status;

            if (! in_array($current, $from, true)) {
                return false;
            }

            $moved = static::whereKey($this->id)->where('status', $current)
                ->update(['status' => $to, ...$attributes, 'updated_at' => now()]) === 1;

            if ($moved) {
                $this->events()->create([
                    'actor_id' => $actor?->id,
                    'from_status' => $current,
                    'to_status' => $to,
                    'note' => $note === null ? null : mb_substr($note, 0, 255),
                ]);
                $this->refresh();
            }

            return $moved;
        });
    }
}
