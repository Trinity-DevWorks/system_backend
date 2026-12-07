<?php

declare(strict_types=1);

namespace App\Services\Central;

use App\Models\Central\Plan;
use App\Models\Module;
use App\Models\Tenant;
use App\Models\TenantModule;

/**
 * What a tenant pays per billing period: its plan's base price plus the price of each module it
 * chose (for the plan's billing cycle). Totals are per currency; a module priced in another currency
 * than the plan is flagged rather than converted.
 */
final class TenantPriceService
{
    /**
     * @return array{billing_cycle: string|null, plan: array{name: string, price: string, currency: string}|null, modules: list<array{code: string, name: string, price: string, currency: string, disabled_pages: int}>, totals: list<array{currency: string, amount: string}>, currency_mismatch: bool}
     */
    public function summary(Tenant $tenant): array
    {
        $plan = $tenant->relationLoaded('plan') ? $tenant->plan : $tenant->plan()->first();
        $cycle = $plan instanceof Plan ? $plan->billing_cycle->value : 'monthly';

        $rows = TenantModule::query()->where('tenant_id', (string) $tenant->id)->get()->keyBy('module_code');
        $modules = Module::query()->whereIn('code', $rows->keys())->orderBy('sort_order')->orderBy('code')->get();

        $totals = [];
        if ($plan instanceof Plan) {
            $totals[(string) $plan->currency] = (float) $plan->price;
        }

        $lines = [];
        foreach ($modules as $module) {
            $price = $module->priceFor($cycle);
            $currency = (string) $module->currency;
            $totals[$currency] = ($totals[$currency] ?? 0.0) + (float) $price;
            $disabled = $rows->get($module->code)?->disabled_resources ?? [];
            $lines[] = [
                'code' => (string) $module->code,
                'name' => (string) $module->name,
                'price' => self::money((float) $price),
                'currency' => $currency,
                'disabled_pages' => count($disabled),
            ];
        }

        return [
            'billing_cycle' => $plan instanceof Plan ? $cycle : null,
            'plan' => $plan instanceof Plan ? [
                'name' => (string) $plan->name,
                'price' => self::money((float) $plan->price),
                'currency' => (string) $plan->currency,
            ] : null,
            'modules' => $lines,
            'totals' => array_map(
                fn (string $currency, float $amount): array => ['currency' => $currency, 'amount' => self::money($amount)],
                array_keys($totals),
                array_values($totals),
            ),
            'currency_mismatch' => count($totals) > 1,
        ];
    }

    private static function money(float $value): string
    {
        return number_format(round($value, 2), 2, '.', '');
    }
}
