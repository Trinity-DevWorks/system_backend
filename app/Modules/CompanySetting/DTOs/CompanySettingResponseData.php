<?php

declare(strict_types=1);

namespace App\Modules\CompanySetting\DTOs;

use App\Modules\CompanySetting\Models\CompanySetting;
use App\Modules\Currency\Models\Currency;
use App\Modules\Inventory\Stock\Support\CostingMethodLock;

readonly class CompanySettingResponseData
{
    /**
     * @param  array{id: int, code: string, name: string, symbol: string}|null  $primaryCurrency
     */
    public function __construct(
        public int $id,
        public ?int $primaryCurrencyId,
        public ?array $primaryCurrency,
        public ?string $country,
        public string $preferredLanguage,
        public string $timezone,
        public string $dateFormat,
        public string $numberFormat,
        public bool $taxEnabled,
        public string $taxPriceMode,
        public bool $allowNegativeStock,
        public string $inventoryCostingMethod,
        public bool $inventoryCostingMethodLocked,
        public string $priceRoundingMode,
        public int $priceDecimalPlaces,
        public int $fiscalYearStartMonth,
        public bool $budgetWarningsEnabled,
        public string $budgetWarningScope,
        public ?string $chartTemplate,
        public bool $autoDepreciation,
        public string $createdAt,
        public string $updatedAt,
    ) {}

    public static function fromModel(CompanySetting $settings): self
    {
        $settings->loadMissing('primaryCurrency');

        return new self(
            id: (int) $settings->id,
            primaryCurrencyId: $settings->primary_currency_id !== null ? (int) $settings->primary_currency_id : null,
            primaryCurrency: self::currencyBrief($settings->primaryCurrency),
            country: $settings->country,
            preferredLanguage: $settings->preferred_language->value,
            timezone: $settings->timezone,
            dateFormat: $settings->date_format->value,
            numberFormat: $settings->number_format->value,
            taxEnabled: (bool) $settings->tax_enabled,
            taxPriceMode: $settings->tax_price_mode->value,
            allowNegativeStock: (bool) $settings->allow_negative_stock,
            inventoryCostingMethod: $settings->inventory_costing_method->value,
            inventoryCostingMethodLocked: CostingMethodLock::company(),
            priceRoundingMode: $settings->price_rounding_mode->value,
            priceDecimalPlaces: (int) $settings->price_decimal_places,
            fiscalYearStartMonth: (int) ($settings->fiscal_year_start_month ?? 1),
            budgetWarningsEnabled: (bool) $settings->budget_warnings_enabled,
            budgetWarningScope: $settings->budget_warning_scope->value,
            chartTemplate: $settings->chart_template !== null ? (string) $settings->chart_template : null,
            autoDepreciation: (bool) $settings->auto_depreciation,
            createdAt: (string) $settings->created_at,
            updatedAt: (string) $settings->updated_at,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'primary_currency_id' => $this->primaryCurrencyId,
            'primary_currency' => $this->primaryCurrency,
            'country' => $this->country,
            'preferred_language' => $this->preferredLanguage,
            'timezone' => $this->timezone,
            'date_format' => $this->dateFormat,
            'number_format' => $this->numberFormat,
            'tax_enabled' => $this->taxEnabled,
            'tax_price_mode' => $this->taxPriceMode,
            'allow_negative_stock' => $this->allowNegativeStock,
            'inventory_costing_method' => $this->inventoryCostingMethod,
            'inventory_costing_method_locked' => $this->inventoryCostingMethodLocked,
            'price_rounding_mode' => $this->priceRoundingMode,
            'price_decimal_places' => $this->priceDecimalPlaces,
            'fiscal_year_start_month' => $this->fiscalYearStartMonth,
            'budget_warnings_enabled' => $this->budgetWarningsEnabled,
            'budget_warning_scope' => $this->budgetWarningScope,
            'chart_template' => $this->chartTemplate,
            'auto_depreciation' => $this->autoDepreciation,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
        ];
    }

    /**
     * @return array{id: int, code: string, name: string, symbol: string}|null
     */
    private static function currencyBrief(?Currency $currency): ?array
    {
        if ($currency === null) {
            return null;
        }

        return [
            'id' => (int) $currency->id,
            'code' => $currency->code,
            'name' => $currency->name,
            'symbol' => $currency->symbol,
        ];
    }
}
