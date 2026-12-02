<?php

declare(strict_types=1);

namespace Tests\Feature\Money;

use App\Modules\Accounting\Enums\AccountRole;
use App\Modules\Inventory\Item\Models\ItemUom;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\ExpectationFailedException;

/** Costs that never divide evenly: stock and the Inventory account must stay equal to the cent. */
class RoundingTest extends MoneyTestCase
{
    /** @return array<string, array{string}> */
    public static function methods(): array
    {
        return ['moving average' => ['moving_average'], 'fifo' => ['fifo'], 'standard' => ['standard']];
    }

    #[DataProvider('methods')]
    public function test_a_transfer_in_parts_brings_exactly_what_left(string $method): void
    {
        $this->costing($method);
        $this->receive(7, 1.111111);
        $sent = $this->dispatchTransfer(7);
        foreach ([1, 2, 1] as $quantity) {
            $this->send('POST', "stock/transfers/{$sent['id']}/receive", [
                'lines' => [['stock_transfer_line_id' => $this->lineId($sent), 'quantity' => $quantity]],
            ])->assertOk();
        }
        $line = fn (string $outcome, int $quantity): array => ['lines' => [[
            'stock_transfer_line_id' => $this->lineId($sent), 'outcome' => $outcome, 'quantity' => $quantity,
            'stock_adjustment_reason_id' => $this->ids['reason_out'],
        ]]];
        $this->send('POST', "stock/transfers/{$sent['id']}/close-open", $line('return', 1))->assertOk();
        $this->send('POST', "stock/transfers/{$sent['id']}/close-open", $line('write_off', 2))->assertOk();
        $this->assertBooksHold();
        $this->sell(1, 10);
        $this->sell(4, 10, 'item', 'wh_b');
        $this->assertStock(0, 0);
        $this->assertStock(0, 0, 'item', 'wh_b');
    }

    #[DataProvider('methods')]
    public function test_a_cancelled_transfer_puts_back_exactly_what_left(string $method): void
    {
        $this->costing($method);
        $this->receive(3, 3.333333);
        $sent = $this->dispatchTransfer(2);
        $this->send('POST', "stock/transfers/{$sent['id']}/cancel")->assertOk();
        $this->assertStock(3, $method === 'standard' ? 3 : 10);
    }

    public function test_the_standard_cost_changes_while_goods_are_on_the_way(): void
    {
        $this->costing('standard');
        $this->receive(10, 1);
        $sent = $this->dispatchTransfer(4);
        $this->tenant->run(fn () => ItemUom::query()->where('item_id', $this->ids['item'])->update(['cost_price' => 3]));
        $this->send('POST', "stock/transfers/{$sent['id']}/receive", [
            'lines' => [['stock_transfer_line_id' => $this->lineId($sent), 'quantity' => 4]],
        ])->assertOk();
        $this->assertStock(4, 12, 'item', 'wh_b');
    }

    /** @return array<string, array{string, int}> */
    public static function walks(): array
    {
        $out = [];
        foreach (['moving_average', 'fifo', 'standard'] as $method) {
            foreach ([22, 47] as $seed) {
                $out["{$method} {$seed}"] = [$method, $seed];
            }
        }

        return $out;
    }

    /** Any order of receipts, sales, returns, transfers, counts and reversals, above and below zero. */
    #[DataProvider('walks')]
    public function test_any_order_of_documents_keeps_the_books(string $method, int $seed): void
    {
        mt_srand($seed);
        $this->costing($method);
        $this->allowNegative();
        $done = [];
        $history = [];
        for ($i = 0; $i < 30; $i++) {
            $quantity = mt_rand(1, 7);
            $cost = round(mt_rand(10, 999) / 130, 4);
            $action = ['receive', 'receive', 'sell', 'sell', 'sell', 'adjust', 'credit', 'transfer', 'count', 'reverse', 'reverse', 'reverse'][mt_rand(0, 11)];
            $pick = $done === [] ? null : mt_rand(0, count($done) - 1);
            $history[] = "{$action} {$quantity} @{$cost} #{$pick}";
            if ($action === 'receive') {
                $done[] = ['stock/goods-receipts', $this->receive($quantity, $cost)];
            } elseif ($action === 'sell') {
                $done[] = ['sales-invoices', $this->sell($quantity, 10)];
            } elseif ($action === 'adjust') {
                $this->adjust(mt_rand(0, 1) ? $quantity : -$quantity, $cost);
            } elseif ($action === 'transfer') {
                $this->transfer($quantity, ...(mt_rand(0, 1) ? ['wh_a', 'wh_b'] : ['wh_b', 'wh_a']));
            } elseif ($action === 'count') {
                $this->countStock($quantity, $cost);
            } elseif ($pick !== null) {
                [$path, $document] = $done[$pick];
                array_splice($done, $pick, 1);
                if ($action === 'reverse') {
                    $this->reverse($path, $document['id']);
                } elseif ($path === 'sales-invoices') {
                    $this->creditNote($document, 1);
                }
            }

            try {
                $this->assertBooksHold();
            } catch (ExpectationFailedException $e) {
                $this->fail(implode(', ', $history)."\n".$e->getMessage().' '.$e->getComparisonFailure()?->getMessage().' inventory '.$this->accountBalance(AccountRole::Inventory));
            }
        }
    }
}
