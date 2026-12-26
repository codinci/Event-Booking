<?php

namespace App\Http\Requests\Settings;

use App\Concerns\ProfileValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileUpdateRequest extends FormRequest
{
    use ProfileValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->profileRules($this->user()->id),
            // Only shown to people who can run events, and shown publicly on their organizer page.
            'organizer_bio' => $this->user()->isOrganizer() || $this->user()->isAdmin()
                ? ['nullable', 'string', 'max:1000']
                : ['exclude'],
        ];
    }
}
