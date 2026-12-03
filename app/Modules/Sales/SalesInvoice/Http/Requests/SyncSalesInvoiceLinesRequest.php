<?php

declare(strict_types=1);

namespace App\Modules\Sales\SalesInvoice\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncSalesInvoiceLinesRequest extends FormRequest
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
            'lines.*.sales_order_line_id' => ['nullable', 'integer', 'exists:sales_order_lines,id'],
            'lines.*.delivery_note_line_id' => ['nullable', 'integer', 'exists:delivery_note_lines,id'],
            'lines.*.item_id' => ['required', 'uuid', 'exists:items,id'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0.000001', 'max:999999.999999'],
            'lines.*.item_uom_id' => ['nullable', 'integer', Rule::exists('item_uoms', 'id')],
            'lines.*.warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'lines.*.lot_id' => ['nullable', 'integer', 'exists:inventory_lots,id'],
            'lines.*.serial_numbers' => ['nullable', 'array', 'max:5000'],
            'lines.*.serial_numbers.*' => ['nullable', 'string', 'max:100'],
            'lines.*.components' => ['nullable', 'array', 'max:200'],
            'lines.*.components.*.item_id' => ['required', 'uuid'],
            'lines.*.components.*.lot_id' => ['nullable', 'integer'],
            'lines.*.components.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'lines.*.components.*.serial_numbers' => ['nullable', 'array', 'max:5000'],
            'lines.*.components.*.serial_numbers.*' => ['nullable', 'string', 'max:100'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999999.9999'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
