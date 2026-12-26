<?php

namespace App\Http\Requests;

use App\Enums\EventCategory;
use App\Models\Event;
use App\Models\PaymentAttempt;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && ($user->isOrganizer() || $user->isAdmin());
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'title' => [
                'required',
                'string',
                'max:255',
            ],
            'description' => [
                'nullable',
                'string',
            ],
            'venue' => [
                'required',
                'string',
                'max:255',
            ],
            'location' => [
                'nullable',
                'string',
                'max:255',
            ],
            'image_url' => [
                'nullable',
                'url',
                'starts_with:https://',
                'max:255',
            ],
            'category' => [
                'nullable',
                Rule::enum(EventCategory::class),
            ],
            'venue_details' => [
                'nullable',
                'string',
                'max:1000',
            ],
            'gallery_urls' => [
                'nullable',
                'array',
                'max:6',
            ],
            'gallery_urls.*' => [
                'required',
                'distinct',
                'url',
                'starts_with:https://',
                'max:255',
            ],
            'starts_at' => [
                'required',
                'date',
            ],
            'ends_at' => [
                'required',
                'date',
                'after:starts_at',
            ],
            'ticket_types' => [
                'sometimes',
                'array',
                'min:1',
            ],
            'ticket_types.*.id' => [
                'integer',
            ],
            'ticket_types.*.name' => [
                'required_with:ticket_types',
                'string',
                'max:255',
            ],
            'ticket_types.*.price' => [
                'required_with:ticket_types',
                'numeric',
                'min:0',
            ],
            'ticket_types.*.quantity' => [
                'required_with:ticket_types',
                'integer',
                'min:1',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $event = $this->route('event');
            $ticketTypes = $this->input('ticket_types', []);

            if ($event instanceof Event && $validator->errors()->isEmpty() && $this->reschedulesSettledEvent($event)) {
                $validator->errors()->add('ends_at', 'This event has ended and its payments are settled, so its dates can no longer change.');
            }

            if (! $event instanceof Event || empty($ticketTypes)) {
                return;
            }

            $existingEventTicketTypeIds = $event->ticketTypes()->pluck('id')->toArray();

            foreach ($ticketTypes as $index => $type) {
                if (isset($type['id']) && ! in_array($type['id'], $existingEventTicketTypeIds, true)) {
                    $validator->errors()->add(
                        "ticket_types.{$index}.id",
                        'The selected ticket type does not belong to this event.'
                    );
                }
            }
        });
    }

    /** Once an event is over, its earnings can be withdrawn, so its dates are final. */
    private function reschedulesSettledEvent(Event $event): bool
    {
        return $event->ends_at->isPast()
            && (! $event->starts_at->equalTo($this->date('starts_at')) || ! $event->ends_at->equalTo($this->date('ends_at')))
            && PaymentAttempt::whereRelation('booking', 'event_id', $event->id)
                ->whereIn('status', ['succeeded', 'late_success'])->exists();
    }
}
