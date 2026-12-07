<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

use App\Models\Central\PlatformMaintenance;
use App\Models\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePlatformMaintenanceRequest extends FormRequest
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
        return [
            'is_enabled' => ['required', 'boolean'],
            'applies_to' => ['required', Rule::in([PlatformMaintenance::APPLIES_ALL, PlatformMaintenance::APPLIES_SELECTED])],
            'tenant_ids' => ['nullable', 'array', 'required_if:applies_to,'.PlatformMaintenance::APPLIES_SELECTED],
            'tenant_ids.*' => ['string', Rule::exists((new Tenant)->getTable(), 'id')],
            'message_en' => ['nullable', 'string', 'max:500'],
            'message_ar' => ['nullable', 'string', 'max:500'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => array_values(array_filter([
                'nullable',
                'date',
                // Turning it off must still save when the old end time has passed.
                $this->boolean('is_enabled') ? 'after:now' : null,
                $this->filled('starts_at') ? 'after:starts_at' : null,
            ])),
        ];
    }
}
