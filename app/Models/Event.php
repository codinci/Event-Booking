<?php

namespace App\Models;

use App\Enums\EventCategory;
use App\Enums\EventStatus;
use Carbon\CarbonInterface;
use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $organizer_id
 * @property string $title
 * @property string|null $venue
 * @property string|null $location
 * @property string|null $description
 * @property string|null $image_url
 * @property EventCategory|null $category
 * @property string|null $venue_details
 * @property list<string>|null $gallery_urls
 * @property EventStatus $status
 * @property CarbonInterface $starts_at
 * @property CarbonInterface $ends_at
 */
class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'status' => EventStatus::class,
            'category' => EventCategory::class,
            'gallery_urls' => 'array',
        ];
    }

    protected $fillable = [
        'organizer_id',
        'title',
        'description',
        'venue',
        'location',
        'image_url',
        'category',
        'venue_details',
        'gallery_urls',
        'starts_at',
        'ends_at',
        'status',
    ];

    public function acceptsBookings(): bool
    {
        return $this->status === EventStatus::Published && $this->starts_at->isFuture();
    }

    /** @return BelongsTo<User, $this> */
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    /** @return HasMany<TicketType, $this> */
    public function ticketTypes(): HasMany
    {
        return $this->hasMany(TicketType::class);
    }

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
