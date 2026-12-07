<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

use App\Models\Central\Announcement;
use App\Models\Central\Plan;
use App\Models\Tenant;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create and update share these rules (an update sends the whole form). */
class StoreAnnouncementRequest extends FormRequest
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
            'title_en' => ['nullable', 'string', 'max:150', 'required_without:title_ar'],
            'title_ar' => ['nullable', 'string', 'max:150', 'required_without:title_en'],
            'body_en' => ['nullable', 'string', 'max:2000'],
            'body_ar' => ['nullable', 'string', 'max:2000'],
            'type' => ['required', Rule::in(Announcement::TYPES)],
            'audience' => ['required', Rule::in(Announcement::AUDIENCES)],
            'plan_ids' => ['nullable', 'array', 'required_if:audience,'.Announcement::AUDIENCE_PLANS],
            'plan_ids.*' => ['integer', Rule::exists((new Plan)->getTable(), 'id')],
            'tenant_ids' => ['nullable', 'array', 'required_if:audience,'.Announcement::AUDIENCE_SELECTED],
            'tenant_ids.*' => ['string', Rule::exists((new Tenant)->getTable(), 'id')],
            'user_scope' => ['required', Rule::in(Announcement::SCOPES)],
            'link_url' => ['nullable', 'string', 'max:500', function (string $attribute, mixed $value, Closure $fail): void {
                $ok = is_string($value) && (
                    (str_starts_with($value, '/') && ! str_starts_with($value, '//'))
                    || (filter_var($value, FILTER_VALIDATE_URL) !== false && preg_match('#^https?://#i', $value) === 1)
                );
                if (! $ok) {
                    $fail('The link must start with https:// or with / (a page of the app).');
                }
            }],
            'link_label_en' => ['nullable', 'string', 'max:60'],
            'link_label_ar' => ['nullable', 'string', 'max:60'],
            'is_dismissible' => ['required', 'boolean'],
            'is_published' => ['required', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => array_values(array_filter([
                'nullable',
                'date',
                $this->filled('starts_at') ? 'after:starts_at' : null,
            ])),
            'send_email' => ['required', 'boolean'],
        ];
    }
}
