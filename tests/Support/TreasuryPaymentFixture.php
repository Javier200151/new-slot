<?php

namespace Tests\Support;

final class TreasuryPaymentFixture
{
    public static function movements(): array
    {
        return [
            ['SQUAD ALPHA · MOVIMIENTOS 2026'],
            ['BANCO', '', '', 'PAYPAL'],
            [],
            ['Fecha', 'Tipo', 'Jugador (ID | Nick)', "ID\n(auto)", 'Categoría', 'Cuenta origen', 'Cuenta destino', 'Importe (€)', "Impacto saldo\n(auto)", 'Concepto / notas'],
            ['03/12/2026', 'Gasto', '', '', 'Servidor', 'Banco', '', 179.90, 0, 'Hetzner'],
            ['13/12/2026', 'Pago jugador', '029 | Mauro365', 29, 'Cuota', '', 'PayPal', 9, 9, 'Pago cuota Mauro365'],
            ['', '', '', '', '', '', '', '', 0],
        ];
    }

    public static function formulas(): array
    {
        $rows = self::movements();
        foreach (range(5, 12) as $row) {
            $rows[$row - 1] = array_pad($rows[$row - 1] ?? [], 10, '');
            $rows[$row - 1][3] = '=IF(C'.$row.'="","",VALUE(LEFT(C'.$row.',3)))';
            $rows[$row - 1][8] = '=IF(B'.$row.'="Pago jugador",H'.$row.',0)';
        }
        return $rows;
    }

    public static function players(): array
    {
        return [
            ['ID', 'Nick', 'Estado', 'Fecha alta', 'Saldo arranque 01/01 (€)', 'Remanente actual (€)', 'Notas', 'Selector'],
            [29, 'Mauro365', 'Miembro', '01/01/2025', 0, 12, '', '029 | Mauro365'],
            [4, 'Aquiles87', 'Miembro', '01/01/2025', 0, 0, '', '004 | Aquiles87'],
            [59, 'Speirs', 'Miembro', '01/01/2025', 0, 0, '', '059 | Speirs'],
        ];
    }

    public static function dues(): array
    {
        return [
            ['JUGADOR', 'ESTADO', 'REMANENTE', 'PROX. TRIMESTRE'],
            ['Mauro365', 'Miembro', 12, 'PAGADO'],
            ['Aquiles87', 'Miembro', 0, 'DEBE 9 €'],
            ['Speirs', 'Miembro', 0, 'DEBE 9 €'],
        ];
    }

    public static function control(): array
    {
        return [
            ['SQUAD ALPHA · CONTROL MENSUAL 2026'],
            ['ID', 'Jugador', 'Estado', 'Remanente (€)', 'ENE', 'FEB', 'MAR', 'ABR', 'MAY', 'JUN', 'JUL', 'AGO', 'SEP', 'OCT', 'NOV', 'DIC'],
            [29, 'Mauro365', 'Miembro', 12, 'X', 'X', 'X', 'X', 'X', 'X', 'X', 'X', 'X', 'X', 'X', 'X'],
            [4, 'Aquiles87', 'Miembro', 0, 'X', 'X', 'X', 'X', 'X', 'X', 'X', 'X', 'X', 'X', 'X', 'X'],
            [59, 'Speirs', 'Miembro', 0, 'X', 'X', 'X', 'X', 'X', 'X', 'X', 'X', 'X', 'X', 'X', 'X'],
        ];
    }

    public static function catalog(): array
    {
        return [
            29 => ['nick' => 'Mauro365', 'selector' => '029 | Mauro365', 'paid' => true, 'sheet_paid' => true],
            4 => ['nick' => 'Aquiles87', 'selector' => '004 | Aquiles87', 'paid' => false, 'sheet_paid' => false],
            59 => ['nick' => 'Speirs', 'selector' => '059 | Speirs', 'paid' => false, 'sheet_paid' => false],
        ];
    }

    public static function payment(int $id = 4, array $overrides = []): array
    {
        return array_replace([
            'id' => $id,
            'selector' => self::catalog()[$id]['selector'],
            'date' => '2026-12-13',
            'amount' => '9.00',
            'account' => 'Banco',
            'confirm' => false,
        ], $overrides);
    }
}
