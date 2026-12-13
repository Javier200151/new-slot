<?php

namespace Tests\Unit;

use App\Services\Treasury\TreasuryPaymentException;
use App\Services\Treasury\TreasuryPaymentPlanner;
use PHPUnit\Framework\TestCase;
use Tests\Support\TreasuryPaymentFixture as F;

class TreasuryPaymentPlannerTest extends TestCase
{
    private function plan(array $payments, ?array $formulas = null, ?array $players = null, ?array $movements = null): array
    {
        return (new TreasuryPaymentPlanner)->plan($movements ?? F::movements(), $formulas ?? F::formulas(), $players ?? F::catalog(), $payments);
    }

    public function test_appends_one_row_per_player_in_date_order_without_writing_formula_columns(): void
    {
        $plan = $this->plan([F::payment(59, ['date' => '2026-12-14', 'amount' => '6,25', 'account' => 'PayPal']), F::payment()]);
        self::assertSame(7, $plan['first']);
        self::assertSame(8, $plan['last']);
        self::assertSame([4, 59], array_column($plan['payments'], 'id'));
        self::assertSame([900, 625], array_column($plan['payments'], 'cents'));
        self::assertSame(["'Movimientos'!A7:C7", "'Movimientos'!E7:H7", "'Movimientos'!J7:J7", "'Movimientos'!A8:C8", "'Movimientos'!E8:H8", "'Movimientos'!J8:J8"], array_column($plan['data'], 'range'));
        self::assertSame('004 | Aquiles87', $plan['data'][0]['values'][0][2]);
        self::assertSame(['Cuota', '', 'Banco', 9], $plan['data'][1]['values'][0]);
        self::assertSame([['Pago cuota de Aquiles87']], $plan['data'][2]['values']);
        self::assertSame(['Cuota', '', 'PayPal', 6.25], $plan['data'][4]['values'][0]);
    }

    public function test_paid_player_requires_second_confirmation_but_can_make_a_different_real_payment(): void
    {
        try {
            $this->plan([F::payment(29)]);
            self::fail('Expected explicit confirmation.');
        } catch (TreasuryPaymentException $exception) {
            self::assertStringContainsString('Confirma', $exception->getMessage());
        }
        $plan = $this->plan([F::payment(29, ['confirm' => true])]);
        self::assertSame(29, $plan['payments'][0]['id']);
    }

    public function test_an_exact_existing_payment_is_rejected_even_with_confirmation_and_different_concept(): void
    {
        $this->expectException(TreasuryPaymentException::class);
        $this->expectExceptionMessage('Ya existe un pago idéntico');
        $this->plan([F::payment(29, ['confirm' => true, 'account' => 'PayPal'])]);
    }

    public function test_historical_dates_do_not_overwrite_or_reorder_the_ledger(): void
    {
        $this->expectException(TreasuryPaymentException::class);
        $this->expectExceptionMessage('anterior al último movimiento');
        $this->plan([F::payment(4, ['date' => '2026-12-12'])]);
    }

    public function test_stale_selector_and_repeated_player_are_rejected(): void
    {
        foreach ([[F::payment(4, ['selector' => '004 | Otro'])], [F::payment(), F::payment()]] as $batch) {
            try {
                $this->plan($batch);
                self::fail('Expected identity check.');
            } catch (TreasuryPaymentException $exception) {
                self::assertStringContainsString('identidad', $exception->getMessage());
            }
        }
    }

    public function test_prepared_formulas_are_required_and_unexpected_existing_inputs_are_not_overwritten(): void
    {
        $formulas = F::formulas();
        $formulas[6][8] = '';
        try {
            $this->plan([F::payment()], $formulas);
            self::fail('Expected prepared formula check.');
        } catch (TreasuryPaymentException $exception) {
            self::assertStringContainsString('fórmulas D/I', $exception->getMessage());
        }
        $formulas = F::formulas();
        $formulas[6][9] = 'Movimiento escrito por otra persona';
        $this->expectException(TreasuryPaymentException::class);
        $this->expectExceptionMessage('no está vacía');
        $this->plan([F::payment()], $formulas);
    }

    public function test_invalid_amount_account_date_and_header_fail_closed(): void
    {
        foreach ([['amount' => '0'], ['amount' => '9.001'], ['amount' => '=SUM(9)'], ['account' => 'Otro'], ['date' => '2026-02-30']] as $bad) {
            try {
                $this->plan([F::payment(4, $bad)]);
                self::fail('Expected payment validation.');
            } catch (TreasuryPaymentException) {
                self::assertTrue(true);
            }
        }
        $movements = F::movements();
        $movements[3][6] = 'Otra columna';
        $this->expectException(TreasuryPaymentException::class);
        $this->expectExceptionMessage('cabecera de Movimientos');
        $this->plan([F::payment()], movements: $movements);
    }

    public function test_verification_accepts_serial_and_formatted_dates_and_requires_correct_calculated_id_and_impact(): void
    {
        $planner = new TreasuryPaymentPlanner;
        $plan = $this->plan([F::payment()]);
        $row = ['13/12/2026', 'Pago jugador', '004 | Aquiles87', 4, 'Cuota', '', 'Banco', 9, 9, 'Pago cuota de Aquiles87'];
        self::assertTrue($planner->verified([$row], $plan['payments']));
        $row[0] = $planner->dateSerial('2026-12-13');
        self::assertTrue($planner->verified([$row], $plan['payments']));
        $row[3] = 29;
        self::assertFalse($planner->verified([$row], $plan['payments']));
        $row[3] = 4;
        $row[8] = 0;
        self::assertFalse($planner->verified([$row], $plan['payments']));
    }
}
