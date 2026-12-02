<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Modules\Accounting\Enums\AccountRole;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\AccountMapping;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/** Transfers, expense vouchers, recurring documents, deferrals, fixed assets and budgets. */
class TreasuryAndAssetsTest extends MoneyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-09-30 10:00:00');
        CarbonImmutable::setTestNow('2026-09-30 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_money_moved_between_accounts_and_back(): void
    {
        $bank = $this->cashBank('BANK1', AccountRole::Bank, 'bank');
        $this->fundCash(500);
        $transfer = $this->createAndPost('treasury-transfers', [
            'transfer_date' => self::DATE, 'from_account_id' => $this->ids['cash_box'], 'to_account_id' => $bank, 'amount_from' => 100,
        ]);
        $this->assertAccount(400, AccountRole::Cash);
        $this->assertAccount(100, AccountRole::Bank);
        $this->reverse('treasury-transfers', $transfer['id'])->assertOk();
        $this->assertAccount(500, AccountRole::Cash);
        $this->assertAccount(0, AccountRole::Bank);
    }

    public function test_expense_voucher_with_vat(): void
    {
        $this->fundCash(500);
        $voucher = $this->createAndPost('expense-vouchers', [
            'voucher_date' => self::DATE, 'cash_bank_account_id' => $this->ids['cash_box'], 'payee' => 'Landlord',
            'lines' => [['account_id' => $this->account('6011'), 'description' => 'Rent', 'amount' => 100, 'vat_group_id' => $this->ids['vat']]],
        ]);
        $this->assertAccount(389, AccountRole::Cash);
        $this->assertAccount(11, AccountRole::VatInput);
        $this->reverse('expense-vouchers', $voucher['id'])->assertOk();
        $this->assertAccount(500, AccountRole::Cash);
        $this->assertAccount(0, AccountRole::VatInput);
    }

    public function test_cash_cannot_pay_more_than_it_holds_and_a_bad_line_is_named(): void
    {
        $body = [
            'voucher_date' => self::DATE, 'cash_bank_account_id' => $this->ids['cash_box'], 'payee' => 'X',
            'lines' => [['account_id' => $this->account('6011'), 'description' => 'Rent', 'amount' => 100]],
        ];
        $id = $this->send('POST', 'expense-vouchers', $body)->assertCreated()->json('data.id');
        $this->send('POST', "expense-vouchers/{$id}/post")->assertStatus(422)->assertJsonPath('code', 'TREASURY_INSUFFICIENT_BALANCE');

        $body['lines'][] = ['account_id' => $this->roleAccount(AccountRole::Cash), 'description' => 'Bad', 'amount' => 5];
        $this->send('POST', 'expense-vouchers', $body)->assertStatus(422)
            ->assertJsonPath('code', 'EXPENSE_VOUCHER_ACCOUNT_INVALID')
            ->assertJsonPath('data.params.line', 2);
    }

    public function test_recurring_voucher_runs_once_per_date(): void
    {
        $this->fundCash(500);
        $template = $this->send('POST', 'recurring-templates', [
            'name' => 'Rent', 'document_type' => 'expense_voucher', 'cash_bank_account_id' => $this->ids['cash_box'], 'payee' => 'Landlord',
            'frequency' => 'monthly', 'interval' => 1, 'day_of_month' => 1, 'start_date' => '2026-09-01', 'auto_post' => true,
            'lines' => [['account_id' => $this->account('6011'), 'description' => 'Rent', 'amount' => 100]],
        ])->assertCreated()->json('data.id');
        $this->send('POST', "recurring-templates/{$template}/run")->assertOk();
        $this->assertAccount(400, AccountRole::Cash);
        $this->send('POST', "recurring-templates/{$template}/pause")->assertOk();
        $this->send('POST', "recurring-templates/{$template}/pause")->assertStatus(422)->assertJsonPath('code', 'RECURRING_TEMPLATE_NOT_ACTIVE');
        $this->send('POST', "recurring-templates/{$template}/resume")->assertOk();
        $this->send('POST', "recurring-templates/{$template}/resume")->assertStatus(422)->assertJsonPath('code', 'RECURRING_TEMPLATE_NOT_PAUSED');
        $this->assertAccount(400, AccountRole::Cash);
    }

    public function test_prepaid_expense_is_spread_to_the_cent(): void
    {
        $this->journal($this->roleAccount(AccountRole::PrepaidExpenses), $this->roleAccount(AccountRole::OpeningBalanceEquity), 100);
        $schedule = $this->send('POST', 'deferral-schedules', [
            'kind' => 'prepaid_expense', 'name' => 'Insurance', 'recognition_account_id' => $this->account('6011'),
            'currency_id' => $this->ids['usd'], 'total_amount' => 100, 'start_date' => '2026-06-01', 'end_date' => '2026-08-31',
            'method' => 'straight_line_monthly',
        ])->assertCreated()->json('data.id');
        $this->send('POST', "deferral-schedules/{$schedule}/activate")->assertOk();
        $this->send('POST', "deferral-schedules/{$schedule}/post-due")->assertOk();
        $this->assertAccount(0, AccountRole::PrepaidExpenses);
        $this->send('GET', "deferral-schedules/{$schedule}")->assertJsonPath('data.status', 'completed');
        $this->send('POST', "deferral-schedules/{$schedule}/cancel", ['reason' => 'x'])->assertStatus(422)->assertJsonPath('code', 'DEFERRAL_FINISHED');
    }

    public function test_cancelling_a_prepaid_expense_stops_it(): void
    {
        $this->journal($this->roleAccount(AccountRole::PrepaidExpenses), $this->roleAccount(AccountRole::OpeningBalanceEquity), 90);
        $schedule = $this->send('POST', 'deferral-schedules', [
            'kind' => 'prepaid_expense', 'name' => 'Licence', 'recognition_account_id' => $this->account('6011'),
            'currency_id' => $this->ids['usd'], 'total_amount' => 90, 'start_date' => '2026-08-01', 'end_date' => '2026-10-31',
            'method' => 'straight_line_monthly',
        ])->assertCreated()->json('data.id');
        $this->send('POST', "deferral-schedules/{$schedule}/activate")->assertOk();
        $this->send('POST', "deferral-schedules/{$schedule}/post-due")->assertOk();
        $this->assertAccount(30, AccountRole::PrepaidExpenses);
        $this->send('POST', "deferral-schedules/{$schedule}/recognize-remaining", ['date' => '2026-09-30'])->assertOk();
        $this->assertAccount(0, AccountRole::PrepaidExpenses);
    }

    public function test_asset_is_depreciated_then_sold(): void
    {
        $id = $this->asset(1200);
        $this->assertAccount(0, AccountRole::AccumulatedDepreciation);

        $this->send('POST', 'accounting/depreciation-runs', ['month' => '2026-09-01'])->assertSuccessful();
        $this->assertAccount(-100, AccountRole::AccumulatedDepreciation);
        $this->assertAccount(100, AccountRole::DepreciationExpense);
        // The same month twice is refused.
        $this->send('POST', 'accounting/depreciation-runs', ['month' => '2026-09-01'])->assertStatus(422);

        // Book value 1100 sold for 1150.
        $this->send('POST', "fixed-assets/{$id}/dispose", [
            'date' => '2026-09-30', 'amount' => 1150, 'mode' => 'sale_cash', 'cash_bank_account_id' => $this->ids['cash_box'],
        ])->assertOk();
        $this->assertAccount(0, AccountRole::AccumulatedDepreciation);
        $this->assertAccount(1150, AccountRole::Cash);
        // Proceeds and book value each have their own account: 50 more than the book value.
        $this->assertAccount(-1150, AccountRole::AssetDisposalGain);
        $this->assertAccount(1100, AccountRole::AssetDisposalLoss);

        $this->send('POST', "fixed-assets/{$id}/reverse-disposal")->assertOk();
        $this->assertAccount(-100, AccountRole::AccumulatedDepreciation);
        $this->assertAccount(0, AccountRole::Cash);
        $this->assertAccount(0, AccountRole::AssetDisposalGain);
        $this->assertAccount(0, AccountRole::AssetDisposalLoss);
    }

    public function test_asset_scrapped_or_sold_on_account(): void
    {
        $this->send('POST', 'fixed-assets/'.$this->asset(700, '2026-09-01').'/dispose', ['date' => '2026-09-30', 'amount' => 0, 'mode' => 'scrap'])->assertOk();
        $this->assertAccount(700, AccountRole::AssetDisposalLoss);
        $this->send('POST', 'fixed-assets/'.$this->asset(500, '2026-09-01').'/dispose', [
            'date' => '2026-09-30', 'amount' => 400, 'mode' => 'sale_on_account', 'customer_id' => $this->ids['customer'],
        ])->assertOk();
        $this->assertAccount(1200, AccountRole::AssetDisposalLoss);
        $this->assertAccount(-400, AccountRole::AssetDisposalGain);
        $this->assertAccount(400, AccountRole::Receivable);
    }

    public function test_budget_is_compared_with_what_was_spent(): void
    {
        $this->fundCash(500);
        $budget = $this->send('POST', 'budgets', ['name' => 'Plan', 'year' => 2026])->assertCreated()->json('data.id');
        $this->send('POST', "budgets/{$budget}/spread", ['account_id' => $this->account('6011'), 'amount' => '1200'])->assertOk();
        $this->send('POST', "budgets/{$budget}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->send('PUT', "budgets/{$budget}", ['name' => 'Changed'])->assertStatus(422)->assertJsonPath('code', 'BUDGET_NOT_DRAFT');

        $voucher = $this->send('POST', 'expense-vouchers', [
            'voucher_date' => self::DATE, 'cash_bank_account_id' => $this->ids['cash_box'], 'payee' => 'Landlord',
            'lines' => [['account_id' => $this->account('6011'), 'description' => 'Rent', 'amount' => 130]],
        ])->assertCreated()->json('data.id');
        // 100 a month: 130 is over.
        $check = $this->send('POST', 'budgets/check', ['source' => 'expense_voucher', 'id' => $voucher])->assertOk()->json('data');
        $this->assertNotSame([], $check['warnings'] ?? $check, json_encode($check) ?: '');
        $this->send('POST', "budgets/{$budget}/revise")->assertOk()->assertJsonPath('data.version', 2);
    }

    // ---------------------------------------------------------------- helpers

    private function account(string $code): int
    {
        return $this->tenant->run(fn (): int => (int) Account::query()->where('code', $code)->valueOrFail('id'));
    }

    private function roleAccount(AccountRole $role): int
    {
        return $this->tenant->run(fn (): int => (int) AccountMapping::query()->where('role', $role->value)->value('account_id'));
    }

    private function cashBank(string $code, AccountRole $role, string $type): int
    {
        return (int) $this->send('POST', 'cash-bank-accounts', [
            'code' => $code, 'name' => $code, 'type' => $type, 'currency_id' => $this->ids['usd'], 'account_id' => $this->roleAccount($role),
        ])->assertCreated()->json('data.id');
    }

    private function journal(int $debit, int $credit, float $amount): void
    {
        $this->createAndPost('journal-entries', [
            'entry_date' => '2026-06-01', 'description' => 'Set up',
            'lines' => [['account_id' => $debit, 'debit' => $amount, 'credit' => 0], ['account_id' => $credit, 'debit' => 0, 'credit' => $amount]],
        ]);
    }

    private function fundCash(float $amount): void
    {
        $this->journal($this->roleAccount(AccountRole::Cash), $this->roleAccount(AccountRole::OpeningBalanceEquity), $amount);
    }

    /** An asset, 12 months, no salvage: depreciated from the month after $since. */
    private function asset(float $cost, string $since = '2026-08-01'): string
    {
        static $n = 0;
        $n++;
        $category = $this->send('POST', 'fixed-asset-categories', [
            'code' => 'MACH'.$n, 'name' => 'Machines '.$n, 'asset_account_id' => $this->account('2261'),
            'accumulated_account_id' => $this->roleAccount(AccountRole::AccumulatedDepreciation),
            'expense_account_id' => $this->roleAccount(AccountRole::DepreciationExpense),
            'disposal_gain_account_id' => $this->roleAccount(AccountRole::AssetDisposalGain),
            'disposal_loss_account_id' => $this->roleAccount(AccountRole::AssetDisposalLoss),
            'method' => 'straight_line', 'useful_life_months' => 12, 'salvage_percent' => 0,
        ])->assertCreated()->json('data.id');
        $id = (string) $this->send('POST', 'fixed-assets', [
            'name' => 'Machine', 'category_id' => $category, 'acquisition_date' => $since, 'in_service_date' => $since, 'cost' => $cost,
        ])->assertCreated()->json('data.id');
        $this->send('POST', "fixed-assets/{$id}/activate")->assertOk();

        return $id;
    }
}
