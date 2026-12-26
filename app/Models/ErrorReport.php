<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An error that happened at least once, without personal data.
 *
 * @property int $id
 * @property string $fingerprint
 * @property string $type
 * @property string $message
 * @property string $place
 * @property int $occurrences
 * @property string|null $last_request_id
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable $last_seen_at
 * @property CarbonImmutable|null $resolved_at
 */
class ErrorReport extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['first_seen_at' => 'immutable_datetime', 'last_seen_at' => 'immutable_datetime', 'resolved_at' => 'immutable_datetime'];
    }
}
