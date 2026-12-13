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

    public function test_historical_dates_insert_before_later_movements_without_overwriting_them(): void
    {
        $plan = $this->plan([F::payment(4, ['date' => '2026-12-09']), F::payment(59)]);
        self::assertSame(6, $plan['first']);
        self::assertSame(8, $plan['last']);
        self::assertSame([6, 8], array_column($plan['payments'], 'row'));
        self::assertSame(F::movements()[5], $plan['history'][7]);
        self::assertSame(['13/12/2026', 'Pago jugador', '029 | Mauro365'], $plan['data'][3]['values'][0]);
        self::assertSame([['Pago cuota Mauro365']], $plan['data'][5]['values']);
        self::assertSame("'Movimientos'!A6:C6", $plan['data'][0]['range']);
        self::assertSame("'Movimientos'!J8:J8", $plan['data'][8]['range']);
        $rows = [
            [(new TreasuryPaymentPlanner)->dateSerial('2026-12-09'), 'Pago jugador', '004 | Aquiles87', 4, 'Cuota', '', 'Banco', 9, 9, 'Pago cuota de Aquiles87'],
            F::movements()[5],
            [(new TreasuryPaymentPlanner)->dateSerial('2026-12-13'), 'Pago jugador', '059 | Speirs', 59, 'Cuota', '', 'Banco', 9, 9, 'Pago cuota de Speirs'],
        ];
        self::assertTrue((new TreasuryPaymentPlanner)->verifiedPlan($rows, $plan));
        $rows[1][9] = 'Concepto histórico alterado';
        self::assertFalse((new TreasuryPaymentPlanner)->verifiedPlan($rows, $plan));
    }

    public function test_historical_insertion_preserves_expenses_empty_gaps_and_same_day_order(): void
    {
        $movements = F::movements();
        $movements[6] = ['', '', '', '', '', '', '', '', 0, ''];
        $movements[7] = ['14/12/2026', 'Gasto', '', '', 'Servidor', 'Banco', '', 179.90, 0, 'Servidor'];
        $formulas = F::formulas();
        foreach ([6, 7] as $i) {
            foreach ([0, 1, 2, 4, 5, 6, 7, 9] as $col) {
                $formulas[$i][$col] = $movements[$i][$col];
            }
        }
        $plan = $this->plan([F::payment(4, ['date' => '2026-12-09']), F::payment(59, ['date' => '2026-12-13'])], $formulas, movements: $movements);
        self::assertSame([6, 9], array_column($plan['payments'], 'row'));
        self::assertSame($movements[5], $plan['history'][7]);
        self::assertSame($movements[6], $plan['history'][8]);
        self::assertSame($movements[7], $plan['history'][10]);
        self::assertSame(10, $plan['last']);
    }

    public function test_existing_dates_accept_serial_short_year_spanish_and_iso_dates(): void
    {
        $planner = new TreasuryPaymentPlanner;
        foreach ([$planner->dateSerial('2026-12-13'), '13/12/26', '13/12/2026', '13-12-26', '13.12.2026', '2026-12-13', '13/12/2026 10:00:00', '2026-12-13T10:00:00', "\u{00a0}13/12/26\u{00a0}"] as $date) {
            $movements = F::movements();
            $formulas = F::formulas();
            $movements[5][0] = $formulas[5][0] = $date;
            $plan = $this->plan([F::payment(4, ['date' => '2026-12-09'])], $formulas, movements: $movements);
            self::assertSame(6, $plan['payments'][0]['row']);
            self::assertSame($date, $plan['history'][7][0]);
        }
    }

    public function test_empty_formula_rows_are_ignored_and_invalid_occupied_dates_name_the_row(): void
    {
        $movements = F::movements();
        $movements[6] = [' ', '', '', '', '', '', '', '', 0, ''];
        $plan = $this->plan([F::payment()], movements: $movements);
        self::assertSame(7, $plan['first']);
        $movements[5][0] = '31/02/2026';
        $this->expectException(TreasuryPaymentException::class);
        $this->expectExceptionMessage('fila 6, columna A');
        $this->plan([F::payment()], movements: $movements);
    }

    public function test_backdated_insertion_blocks_if_historical_input_is_formula_or_has_changed(): void
    {
        foreach (['=TODAY()', '14/12/2026'] as $value) {
            $formulas = F::formulas();
            $formulas[5][0] = $value;
            try {
                $this->plan([F::payment(4, ['date' => '2026-12-09'])], $formulas);
                self::fail('Expected source check.');
            } catch (TreasuryPaymentException $exception) {
                self::assertStringContainsString('desplazar la fila 6', $exception->getMessage());
            }
        }
    }

    public function test_existing_disorder_is_not_silently_sorted(): void
    {
        $movements = F::movements();
        $movements[5][0] = '01/12/2026';
        $this->expectException(TreasuryPaymentException::class);
        $this->expectExceptionMessage('desordenado cronológicamente (fila 6)');
        $this->plan([F::payment(4, ['date' => '2026-12-01'])], movements: $movements);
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
