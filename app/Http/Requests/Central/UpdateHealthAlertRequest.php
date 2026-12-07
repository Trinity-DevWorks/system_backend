<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

use App\Models\User;
use App\Services\Central\SystemHealthAlertService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateHealthAlertRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $enabled = $this->boolean('is_enabled');
        $hasExtra = is_array($this->input('extra_emails')) && $this->input('extra_emails') !== [];

        return [
            'is_enabled' => ['required', 'boolean'],
            // Turned on: at least one person or address.
            'recipient_user_ids' => array_values(array_filter([
                'nullable',
                'array',
                $enabled && ! $hasExtra ? 'required' : null,
                $enabled && ! $hasExtra ? 'min:1' : null,
            ])),
            'recipient_user_ids.*' => ['string', Rule::exists((new User)->getTable(), 'id')->whereNotNull('central_role_id')],
            'extra_emails' => ['nullable', 'array', 'max:'.SystemHealthAlertService::MAX_EXTRA_EMAILS],
            'extra_emails.*' => ['string', 'email', 'max:255'],
            'notify_recovery' => ['required', 'boolean'],
            'reminder_hours' => ['required', 'integer', Rule::in(SystemHealthAlertService::REMINDER_CHOICES)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'recipient_user_ids.required' => 'Choose at least one person or add an email address.',
            'recipient_user_ids.min' => 'Choose at least one person or add an email address.',
        ];
    }
}
