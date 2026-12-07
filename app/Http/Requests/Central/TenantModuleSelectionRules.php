<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

/** Shared by tenant create and the tenant Modules tab. */
final class TenantModuleSelectionRules
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'modules' => ['required', 'array', 'min:1'],
            'modules.*.code' => ['required', 'string', 'max:50', 'distinct'],
            'modules.*.disabled_resources' => ['nullable', 'array'],
            'modules.*.disabled_resources.*' => ['string', 'max:100'],
        ];
    }
}
