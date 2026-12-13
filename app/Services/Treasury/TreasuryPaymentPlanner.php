<?php

namespace App\Services\Treasury;

use DateTimeImmutable;

/** Pure planning: never writes to the sheet. All row numbers are one-based. */
class TreasuryPaymentPlanner
{
    private const HEADERS = ['Fecha', 'Tipo', 'Jugador (ID | Nick)', 'ID (auto)', 'Categoría', 'Cuenta origen', 'Cuenta destino', 'Importe (€)', 'Impacto saldo (auto)', 'Concepto / notas'];
    private const INPUTS = [0, 1, 2, 4, 5, 6, 7, 9];

    public function dateSerial(string $date): int
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date || $date < '2000-01-01' || $date > '2099-12-31') {
            throw new TreasuryPaymentException('Fecha de pago no válida.');
        }
        return (int) (new DateTimeImmutable('1899-12-30'))->diff($parsed)->format('%a');
    }

    private function existingDate(mixed $value): int
    {
        if (is_numeric($value) && (float) $value >= 36526 && (float) $value <= $this->dateSerial('2099-12-31')) {
            return (int) floor((float) $value);
        }
        foreach (['!d/m/Y', '!j/n/Y', '!Y-m-d', '!d-m-Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, trim((string) $value));
            $errors = DateTimeImmutable::getLastErrors();
            if ($date && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $this->dateSerial($date->format('Y-m-d'));
            }
        }
        throw new TreasuryPaymentException('Hay un movimiento con fecha no válida. Revisa Movimientos antes de registrar pagos.');
    }

    private function blank(mixed $value): bool
    {
        return $value === null || $value === '';
    }

    private function header(array $rows): int
    {
        foreach (array_slice($rows, 0, 20, true) as $index => $row) {
            $headers = array_map(fn ($value) => trim((string) preg_replace('/\s+/u', ' ', (string) $value)), array_slice($row, 0, 10));
            if ($headers === self::HEADERS) {
                return $index;
            }
        }
        throw new TreasuryPaymentException('La cabecera de Movimientos no coincide con las diez columnas previstas. No se ha escrito nada.');
    }

    /** @param array<int,array> $players fresh catalog keyed by actual sheet ID */
    public function plan(array $movements, array $formulas, array $players, array $payments): array
    {
        $header = $this->header($movements);
        if ($header !== $this->header($formulas)) {
            throw new TreasuryPaymentException('La estructura de Movimientos ha cambiado. Recarga la página.');
        }
        if (!$payments || count($payments) > 100) {
            throw new TreasuryPaymentException('Selecciona entre 1 y 100 jugadores.');
        }
        $lastRow = $header + 1;
        $lastDate = 0;
        $existing = [];
        foreach (array_slice($movements, $header + 1, null, true) as $index => $row) {
            if (!array_filter(self::INPUTS, fn ($col) => !$this->blank($row[$col] ?? null))) {
                continue;
            }
            $lastRow = $index + 1;
            $date = $this->existingDate($row[0] ?? null);
            $lastDate = max($lastDate, $date);
            if (strcasecmp(trim((string) ($row[1] ?? '')), 'Pago jugador') === 0 && strcasecmp(trim((string) ($row[4] ?? '')), 'Cuota') === 0) {
                $id = (int) ($row[3] ?? 0);
                if (preg_match('/^\s*(\d+)\s*\|/', (string) ($row[2] ?? ''), $matches)) {
                    $id = (int) $matches[1];
                }
                $rawAmount = $row[7] ?? null;
                $amount = is_numeric($rawAmount) ? (float) $rawAmount : null;
                if ($amount === null) {
                    $text = str_replace(['€', ' ', "\xc2\xa0"], '', (string) $rawAmount);
                    if (preg_match('/^\d+(?:\.\d{3})*,\d{1,2}$/D', $text)) {
                        $amount = (float) str_replace(',', '.', str_replace('.', '', $text));
                    }
                }
                if ($id <= 0 || $amount === null) {
                    throw new TreasuryPaymentException('Hay un pago de cuota histórico sin ID o importe válido. Revisa Movimientos.');
                }
                $existing[] = [$id, $date, trim((string) ($row[6] ?? '')), (int) round($amount * 100)];
            }
        }
        $seen = [];
        $normalized = [];
        foreach ($payments as $payment) {
            $id = (int) ($payment['id'] ?? 0);
            $player = $players[$id] ?? null;
            if (!$player || ($payment['selector'] ?? null) !== $player['selector'] || isset($seen[$id])) {
                throw new TreasuryPaymentException('La identidad de un jugador ha cambiado o está duplicada. Recarga y vuelve a seleccionar.');
            }
            $seen[$id] = true;
            if ((($player['paid'] ?? null) !== false || ($player['sheet_paid'] ?? false)) && ($payment['confirm'] ?? false) !== true) {
                throw new TreasuryPaymentException('Confirma expresamente el pago adicional o el estado no verificado de '.$player['nick'].'. Si no aparece la casilla, actualiza jugadores.');
            }
            $date = $this->dateSerial((string) ($payment['date'] ?? ''));
            if ($date < $lastDate) {
                throw new TreasuryPaymentException('La fecha de '.$player['nick'].' es anterior al último movimiento. Registra el pago histórico manualmente para conservar el orden.');
            }
            $account = $payment['account'] ?? '';
            if (!in_array($account, ['Banco', 'PayPal'], true)) {
                throw new TreasuryPaymentException('Selecciona Banco o PayPal para cada pago.');
            }
            $amount = $payment['amount'] ?? '';
            if (!is_scalar($amount) || !preg_match('/^\d{1,5}(?:[.,]\d{1,2})?$/D', (string) $amount)) {
                throw new TreasuryPaymentException('Importe inválido (máximo dos decimales).');
            }
            $cents = (int) round((float) str_replace(',', '.', (string) $amount) * 100);
            if ($cents <= 0) {
                throw new TreasuryPaymentException('El importe debe ser superior a cero.');
            }
            if (in_array([$id, $date, $account, $cents], $existing, true)) {
                throw new TreasuryPaymentException('Ya existe un pago idéntico de '.$player['nick'].' en Movimientos. Revisa el Excel; no se ha registrado el lote.');
            }
            $normalized[] = ['id' => $id, 'nick' => $player['nick'], 'selector' => $player['selector'], 'date' => $date, 'account' => $account, 'cents' => $cents];
        }
        usort($normalized, fn ($a, $b) => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);
        $data = [];
        foreach ($normalized as $index => &$payment) {
            $row = $lastRow + 1 + $index;
            $prepared = $formulas[$row - 1] ?? [];
            if (array_filter(self::INPUTS, fn ($col) => !$this->blank($prepared[$col] ?? null))) {
                throw new TreasuryPaymentException('La fila '.$row.' no está vacía. No se ha escrito nada.');
            }
            foreach ([3, 8] as $col) {
                if (!str_starts_with((string) ($prepared[$col] ?? ''), '=')) {
                    throw new TreasuryPaymentException('La fila '.$row.' no tiene las fórmulas D/I preparadas. Amplía la tabla de Movimientos antes de continuar.');
                }
            }
            $payment['row'] = $row;
            $data[] = ['range' => "'Movimientos'!A{$row}:C{$row}", 'values' => [[$payment['date'], 'Pago jugador', $payment['selector']]]];
            $data[] = ['range' => "'Movimientos'!E{$row}:H{$row}", 'values' => [['Cuota', '', $payment['account'], $payment['cents'] / 100]]];
            $data[] = ['range' => "'Movimientos'!J{$row}:J{$row}", 'values' => [['Pago cuota de '.$payment['nick']]]];
        }
        unset($payment);
        return ['payments' => $normalized, 'data' => $data, 'first' => $lastRow + 1, 'last' => $lastRow + count($normalized)];
    }

    public function verified(array $rows, array $payments): bool
    {
        foreach ($payments as $index => $payment) {
            $row = $rows[$index] ?? [];
            try {
                $date = $this->existingDate($row[0] ?? null);
            } catch (TreasuryPaymentException) {
                return false;
            }
            if ($date !== $payment['date'] || ($row[1] ?? '') !== 'Pago jugador'
                || ($row[2] ?? '') !== $payment['selector'] || (int) ($row[3] ?? 0) !== $payment['id']
                || ($row[4] ?? '') !== 'Cuota' || !$this->blank($row[5] ?? null)
                || ($row[6] ?? '') !== $payment['account'] || (int) round((float) ($row[7] ?? 0) * 100) !== $payment['cents']
                || (int) round((float) ($row[8] ?? 0) * 100) !== $payment['cents']
                || ($row[9] ?? '') !== 'Pago cuota de '.$payment['nick']) {
                return false;
            }
        }
        return true;
    }
}
