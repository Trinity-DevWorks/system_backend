<?php

declare(strict_types=1);

namespace App\Modules\Sales\SalesCreditNote\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SyncSalesCreditNoteLinesRequest extends FormRequest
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
            'lines' => ['present', 'array'],
            'lines.*.sales_invoice_line_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.line_total' => ['nullable', 'numeric', 'min:0'],
            'lines.*.restock' => ['sometimes', 'boolean'],
            'lines.*.return_action' => ['nullable', 'string', 'in:restock,waste'],
            'lines.*.serial_numbers' => ['nullable', 'array', 'max:5000'],
            'lines.*.serial_numbers.*' => ['nullable', 'string', 'max:100'],
            'lines.*.components' => ['nullable', 'array', 'max:200'],
            'lines.*.components.*.item_id' => ['required', 'uuid'],
            'lines.*.components.*.lot_id' => ['nullable', 'integer'],
            'lines.*.components.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.components.*.serial_numbers' => ['nullable', 'array', 'max:5000'],
            'lines.*.components.*.serial_numbers.*' => ['nullable', 'string', 'max:100'],
            'lines.*.warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
        ];
    }
}
