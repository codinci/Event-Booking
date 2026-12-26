<?php

namespace App\Payments;

use Carbon\CarbonImmutable;

/** Which payments a report covers. Dates are whole days, both included. */
final readonly class LedgerFilter
{
    public function __construct(
        public ?int $organizerId = null,
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
    ) {}

    /** @param array{from?: string|null, to?: string|null} $dates */
    public static function forDates(array $dates, ?int $organizerId = null): self
    {
        return new self(
            $organizerId,
            isset($dates['from']) ? CarbonImmutable::parse($dates['from'])->startOfDay() : null,
            isset($dates['to']) ? CarbonImmutable::parse($dates['to'])->startOfDay() : null,
        );
    }

    public function label(): string
    {
        return match (true) {
            $this->from !== null && $this->to !== null => $this->from->format('j M Y').' to '.$this->to->format('j M Y'),
            $this->from !== null => 'From '.$this->from->format('j M Y'),
            $this->to !== null => 'Up to '.$this->to->format('j M Y'),
            default => 'All time',
        };
    }
}
