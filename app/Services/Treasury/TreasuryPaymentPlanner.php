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

    private function existingDate(mixed $value, ?int $row = null): int
    {
        $text = is_scalar($value) ? trim((string) preg_replace('/[\s\x{00a0}\x{202f}]+/u', ' ', (string) $value)) : '';
        if (is_numeric($text) && (float) $text >= $this->dateSerial('2000-01-01') && (float) $text < $this->dateSerial('2099-12-31') + 1) {
            return (int) floor((float) $text);
        }
        // Text dates in the Spanish spreadsheet are day/month/year; never guess US order.
        if (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4}|\d{2})(?: (?:[01]?\d|2[0-3]):[0-5]\d(?::[0-5]\d)?)?$/D', $text, $m)) {
            $year = (int) $m[3];
            if (strlen($m[3]) === 2) {
                $year += 2000;
            }
            $day = (int) $m[1];
            $month = (int) $m[2];
        } elseif (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T](?:[01]?\d|2[0-3]):[0-5]\d(?::[0-5]\d)?)?$/D', $text, $m)) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        }
        if (isset($year) && $year >= 2000 && $year <= 2099 && checkdate($month, $day, $year)) {
            $parsed = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, $month, $day));
            return (int) (new DateTimeImmutable('1899-12-30'))->diff($parsed)->format('%a');
        }
        $label = $row === null ? '' : ' (Movimientos, fila '.$row.', columna A)';
        $shown = $text === '' ? 'vacía' : '«'.substr($text, 0, 100).'»';
        throw new TreasuryPaymentException('Fecha no válida'.$label.': '.$shown.'. Revisa esa celda antes de registrar pagos.');
    }

    private function blank(mixed $value): bool
    {
        return $value === null || (is_string($value) && preg_match('/^\s*$/uD', $value) === 1);
    }

    private function emptyInputs(array $row): bool
    {
        return !array_filter(self::INPUTS, fn ($col) => !$this->blank($row[$col] ?? null));
    }

    private function sameCell(mixed $a, mixed $b): bool
    {
        if ($this->blank($a) && $this->blank($b)) {
            return true;
        }
        return $a === $b || ((is_int($a) || is_float($a)) && (is_int($b) || is_float($b)) && (float) $a === (float) $b);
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
        $datedRows = [];
        $previousDate = 0;
        $outOfOrder = null;
        foreach (array_slice($movements, $header + 1, null, true) as $index => $row) {
            if ($this->emptyInputs($row)) {
                continue;
            }
            $lastRow = $index + 1;
            $date = $this->existingDate($row[0] ?? null, $lastRow);
            $datedRows[$lastRow] = $date;
            if ($date < $previousDate && $outOfOrder === null) {
                $outOfOrder = $lastRow;
            }
            $previousDate = $date;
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
                    throw new TreasuryPaymentException('Hay un pago de cuota histórico sin ID o importe válido en Movimientos, fila '.$lastRow.'. Revisa esa fila.');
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
        // Preserve the relative order of historical rows (including empty gaps).
        // Backdated payments go after all existing movements on the same date.
        $insertions = [];
        foreach ($normalized as $index => $payment) {
            if ($payment['date'] < $lastDate && $outOfOrder !== null) {
                throw new TreasuryPaymentException('Movimientos ya está desordenado cronológicamente (fila '.$outOfOrder.'). Revisa el orden antes de insertar un pago anterior.');
            }
            $before = $lastRow + 1;
            foreach ($datedRows as $row => $date) {
                if ($date > $payment['date']) {
                    $before = $row;
                    break;
                }
            }
            $insertions[$before][] = $index;
        }
        $first = min(array_keys($insertions));
        $last = $lastRow + count($normalized);
        $data = [];
        $expected = [];
        $history = [];
        $destination = $first;
        for ($source = $first; $source <= $lastRow + 1; $source++) {
            foreach ($insertions[$source] ?? [] as $index) {
                $payment = &$normalized[$index];
                $payment['row'] = $destination;
                $expected[$destination] = [$payment['date'], 'Pago jugador', $payment['selector'], $payment['id'], 'Cuota', '', $payment['account'], $payment['cents'] / 100, $payment['cents'] / 100, 'Pago cuota de '.$payment['nick']];
                $destination++;
                unset($payment);
            }
            if ($source <= $lastRow) {
                $old = array_pad($movements[$source - 1] ?? [], 10, '');
                $raw = $formulas[$source - 1] ?? [];
                foreach (self::INPUTS as $col) {
                    // Never replace an input formula or a changed source value with a literal.
                    if (str_starts_with((string) ($raw[$col] ?? ''), '=') || !$this->sameCell($old[$col], $raw[$col] ?? null)) {
                        throw new TreasuryPaymentException('No se puede desplazar la fila '.$source.': contiene una fórmula de entrada o ha cambiado. No se ha escrito nada.');
                    }
                }
                $expected[$destination] = $old;
                $history[$destination] = $old;
                $destination++;
            }
        }
        for ($row = $first; $row <= $last; $row++) {
            $prepared = $formulas[$row - 1] ?? [];
            if ($row > $lastRow && (!$this->emptyInputs($prepared) || !$this->emptyInputs($movements[$row - 1] ?? []))) {
                throw new TreasuryPaymentException('La fila '.$row.' no está vacía. No se ha escrito nada.');
            }
            foreach ([3, 8] as $col) {
                if (!str_starts_with((string) ($prepared[$col] ?? ''), '=')) {
                    throw new TreasuryPaymentException('La fila '.$row.' no tiene las fórmulas D/I preparadas. Amplía la tabla de Movimientos antes de continuar.');
                }
            }
            $values = array_map(fn ($value) => $value ?? '', $expected[$row]); // RAW null would skip the cell instead of clearing it.
            $data[] = ['range' => "'Movimientos'!A{$row}:C{$row}", 'values' => [array_slice($values, 0, 3)]];
            $data[] = ['range' => "'Movimientos'!E{$row}:H{$row}", 'values' => [array_slice($values, 4, 4)]];
            $data[] = ['range' => "'Movimientos'!J{$row}:J{$row}", 'values' => [[$values[9]]]];
        }
        return ['payments' => $normalized, 'data' => $data, 'first' => $first, 'last' => $last, 'history' => $history];
    }

    /** Verify all affected rows, not just the newly registered payments. */
    public function verifiedPlan(array $rows, array $plan): bool
    {
        foreach ($plan['history'] as $row => $expected) {
            $actual = $rows[$row - $plan['first']] ?? [];
            foreach (range(0, 9) as $col) {
                if (!$this->sameCell($expected[$col] ?? null, $actual[$col] ?? null)) {
                    return false;
                }
            }
        }
        $newRows = [];
        foreach ($plan['payments'] as $payment) {
            $newRows[] = $rows[$payment['row'] - $plan['first']] ?? [];
        }
        return $this->verified($newRows, $plan['payments']);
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
