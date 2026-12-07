<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A tenant's modules and the pages switched off in each: `modules: [{code, disabled_resources: []}]`.
 * Codes and pages are checked against the catalog by ModuleEntitlementService::normalizeSelection.
 */
class UpdateTenantModulesRequest extends FormRequest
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
        return TenantModuleSelectionRules::rules();
    }
}
