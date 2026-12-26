<?php

namespace App\services;

use App\Enums\EventCategory;
use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\TicketType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * What the public can see: published events that have not started yet, soonest first.
 *
 * @phpstan-type Filters array{search: string, category: string, location: string, from: string, to: string, min_price: string, max_price: string}
 */
class EventCatalog
{
    /** @return Builder<Event> */
    public function upcoming(): Builder
    {
        return Event::query()
            ->where('status', EventStatus::Published)
            ->where('starts_at', '>', now())
            ->with('ticketTypes:id,event_id,name,price,quantity,available_quantity')
            ->orderBy('starts_at')->orderBy('id');
    }

    /**
     * Read filters from a URL. People edit and share these links, so anything
     * that makes no sense is left out instead of causing an error.
     *
     * @param  array<array-key, mixed>  $query
     * @return Filters Every filter, with '' for the ones that are not in use.
     */
    public static function filters(array $query): array
    {
        $text = function (string $key) use ($query): string {
            $value = $query[$key] ?? '';

            return is_string($value) && mb_check_encoding($value, 'UTF-8') ? mb_substr(trim($value), 0, 100) : '';
        };
        $date = fn (string $key): string => CarbonImmutable::hasFormat($text($key), 'Y-m-d') ? $text($key) : '';
        $price = fn (string $key): string => preg_match('/^\d{1,8}$/', $text($key)) === 1 ? (string) (int) $text($key) : '';

        return [
            'search' => $text('search'),
            'category' => EventCategory::tryFrom($text('category'))->value ?? '',
            'location' => $text('location'),
            'from' => $date('from'),
            'to' => $date('to'),
            'min_price' => $price('min_price'),
            'max_price' => $price('max_price'),
        ];
    }

    /**
     * @param  Filters  $filters
     * @return Builder<Event>
     */
    public function search(array $filters): Builder
    {
        return $this->upcoming()
            ->when($filters['search'] !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereRaw("title like ? escape '!'", [self::contains($filters['search'])])
                ->orWhereRaw("venue like ? escape '!'", [self::contains($filters['search'])])
                ->orWhereRaw("location like ? escape '!'", [self::contains($filters['search'])])))
            ->when($filters['location'] !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereRaw("location like ? escape '!'", [self::contains($filters['location'])])
                ->orWhereRaw("venue like ? escape '!'", [self::contains($filters['location'])])))
            ->when($filters['category'] !== '', fn (Builder $query) => $query->where('category', $filters['category']))
            ->when($filters['from'] !== '', fn (Builder $query) => $query
                ->where('starts_at', '>=', CarbonImmutable::parse($filters['from'])->startOfDay()))
            ->when($filters['to'] !== '', fn (Builder $query) => $query
                ->where('starts_at', '<', CarbonImmutable::parse($filters['to'])->startOfDay()->addDay()))
            // One ticket type has to fit the whole range, not two different ones.
            ->when($filters['min_price'] !== '' || $filters['max_price'] !== '', fn (Builder $query) => $query
                ->whereHas('ticketTypes', fn (Builder $query) => $query
                    ->when($filters['min_price'] !== '', fn (Builder $query) => $query->where('price', '>=', $filters['min_price']))
                    ->when($filters['max_price'] !== '', fn (Builder $query) => $query->where('price', '<=', $filters['max_price']))));
    }

    /** @return array<string, mixed> */
    public static function card(Event $event): array
    {
        return [
            'id' => $event->id,
            'title' => $event->title,
            'description' => $event->description,
            'category' => $event->category?->label(),
            'venue' => $event->venue,
            'image_url' => $event->image_url,
            'location' => $event->location,
            'starts_at' => $event->starts_at,
            'ends_at' => $event->ends_at,
            'ticket_types' => $event->ticketTypes->map(fn (TicketType $ticketType) => [
                'id' => $ticketType->id,
                'name' => $ticketType->name,
                'price' => $ticketType->price,
                'available_quantity' => $ticketType->available_quantity,
            ])->values(),
        ];
    }

    /** Matches % and _ literally. "!" works as the escape character on both MySQL and SQLite. */
    private static function contains(string $text): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text).'%';
    }
}
