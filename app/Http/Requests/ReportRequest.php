<?php

namespace App\Http\Requests;

use App\Payments\LedgerFilter;
use Illuminate\Foundation\Http\FormRequest;

class ReportRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
        ];
    }

    public function filter(?int $organizerId = null): LedgerFilter
    {
        return LedgerFilter::forDates($this->dates(), $organizerId);
    }

    /** @return array{from: string|null, to: string|null} */
    public function dates(): array
    {
        return [
            'from' => $this->validated('from'),
            'to' => $this->validated('to'),
        ];
    }
}
