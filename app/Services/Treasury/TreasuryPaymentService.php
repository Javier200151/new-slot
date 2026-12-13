<?php

namespace App\Services\Treasury;

use App\Models\MemberProcedureSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\MemberProcedures\GoogleSheetsService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class TreasuryPaymentService
{
    public const PERMISSION = 'treasury-settings.register-payments';

    public function __construct(
        private readonly GoogleSheetsService $sheets,
        private readonly TreasurySheetParser $parser,
        private readonly TreasuryPaymentPlanner $planner,
        private readonly AuditLogger $audit,
    ) {}

    public static function allowed(): bool
    {
        return auth()->user()?->can(self::PERMISSION) ?? false;
    }

    private function spreadsheet(): string
    {
        abort_unless(self::allowed(), 403);
        $id = trim((string) MemberProcedureSetting::current()->treasury_spreadsheet_id);
        if (preg_match('~/spreadsheets/d/([^/]+)~', $id, $match)) {
            $id = $match[1];
        }
        if ($id === '' || !$this->sheets->hasCredentials()) {
            throw new TreasuryPaymentException('Tesorería no está configurada.');
        }
        return $id;
    }

    private function read(string $id, string $sheet, string $range, string $mode = 'UNFORMATTED_VALUE'): array
    {
        return $this->sheets->readSpreadsheetValues($id, "'{$sheet}'!{$range}", $mode, $sheet === 'Movimientos' ? 'SERIAL_NUMBER' : 'FORMATTED_STRING');
    }

    private function nickKey(string $nick): string
    {
        return trim((string) preg_replace('/[^A-Z0-9]+/', ' ', strtoupper(Str::ascii(trim($nick)))));
    }

    private function snapshot(string $id): array
    {
        $players = $this->read($id, 'Jugadores', 'A1:H');
        $dues = $this->read($id, 'Vista pública cuotas', 'A1:Z');
        $movements = $this->read($id, 'Movimientos', 'A1:J');
        $control = $this->read($id, 'Control mensual', 'A1:P');
        $catalog = $this->catalogFromRows($players, $dues, $movements, $control);
        return ['catalog' => $catalog, 'movements' => $movements];
    }

    public function catalogFromRows(array $players, array $dues, array $movements, array $control): array
    {
        $table = $this->parser->playersTable($players);
        if (!$table['valid'] || trim((string) ($players[$table['header_row'] - 1][7] ?? '')) !== 'Selector') {
            throw new TreasuryPaymentException('No se encuentra la columna Selector de Jugadores.');
        }
        $idCounts = array_count_values(array_map(fn ($entry) => (int) $entry['id'], $table['entries']));
        $nickCounts = array_count_values(array_map(fn ($entry) => $this->nickKey($entry['nick']), $table['entries']));
        $catalog = [];
        $omitted = 0;
        $now = now('Europe/Madrid');
        $controlInfo = $this->parser->monthlyControl($control, $now);
        $controlNicks = [];
        if ($controlInfo['valid']) {
            $headers = $control[$controlInfo['header_row'] - 1] ?? [];
            $nickColumn = null;
            foreach ($headers as $column => $header) {
                if (in_array($this->nickKey((string) $header), ['JUGADOR', 'NICK'], true)) {
                    $nickColumn = $column;
                    break;
                }
            }
            if ($nickColumn !== null) {
                foreach (array_slice($control, $controlInfo['header_row']) as $row) {
                    $key = $this->nickKey((string) ($row[$nickColumn] ?? ''));
                    $controlNicks[$key] = ($controlNicks[$key] ?? 0) + 1;
                }
            }
        }
        foreach ($table['entries'] as $entry) {
            $id = (int) $entry['id'];
            $nick = $entry['nick'];
            $selector = (string) ($players[$entry['row'] - 1][7] ?? '');
            if ($id <= 0 || $idCounts[$id] !== 1 || $nickCounts[$this->nickKey($nick)] !== 1
                || !preg_match('/^(\d+)\s*\|\s*(.+)$/uD', $selector, $matches)
                || (int) $matches[1] !== $id || trim($matches[2]) !== $nick) {
                $omitted++;
                continue;
            }
            $member = $this->parser->member($players, $dues, $movements, $nick);
            $quarter = $this->parser->quarterlyBalance($control, $nick, $member['remanent'], $now);
            $paid = $member['remanent'] === null || !$controlInfo['valid'] || ($controlNicks[$this->nickKey($nick)] ?? 0) !== 1 ? null : $quarter['quarter_paid'];
            // The public dues sheet can independently flag a paid quarter.
            // Do not suppress a warning when the two indicators differ.
            $sheetPaid = in_array($this->nickKey((string) ($member['next_quarter'] ?? '')), ['PAGADO', 'PAGADA', 'AL DIA', 'AL CORRIENTE'], true);
            $catalog[$id] = ['id' => $id, 'nick' => $nick, 'selector' => $selector, 'state' => $entry['state'], 'paid' => $paid, 'sheet_paid' => $sheetPaid, 'missing' => $paid === null ? null : $quarter['quarter_missing'], 'quarter' => $quarter['quarter_label'], 'last_payment' => $member['last_payment']];
        }
        uasort($catalog, fn ($a, $b) => strnatcasecmp($a['nick'], $b['nick']));
        return ['players' => $catalog, 'omitted' => $omitted];
    }

    public function catalog(): array
    {
        return $this->snapshot($this->spreadsheet())['catalog'];
    }

    public function register(array $payments): array
    {
        $id = $this->spreadsheet();
        try {
            return Cache::lock('newslot:treasury:payments:'.sha1($id), 300)->block(5, fn () => $this->registerLocked($id, $payments));
        } catch (LockTimeoutException) {
            throw new TreasuryPaymentException('Otro responsable está registrando pagos. Inténtalo cuando termine; este lote no se ha enviado.');
        }
    }

    private function registerLocked(string $id, array $payments): array
    {
        foreach ($payments as $payment) {
            if (is_string($payment['date'] ?? null) && $payment['date'] > now('Europe/Madrid')->toDateString()) {
                throw new TreasuryPaymentException('No se puede registrar un pago con una fecha futura.');
            }
        }
        $snapshot = $this->snapshot($id);
        $formulas = $this->read($id, 'Movimientos', 'A1:J', 'FORMULA');
        $plan = $this->planner->plan($snapshot['movements'], $formulas, $snapshot['catalog']['players'], $payments);
        $range = 'A'.$plan['first'].':J'.$plan['last'];
        // Detect changes since planning. The Sheets API has no compare-and-swap
        // against concurrent edits from the Google Sheets interface.
        $freshFormulas = $this->read($id, 'Movimientos', 'A1:J', 'FORMULA');
        if ($freshFormulas !== $formulas || $this->read($id, 'Movimientos', 'A1:J') !== $snapshot['movements']) {
            throw new TreasuryPaymentException('Las filas previstas han cambiado. Recarga antes de registrar.');
        }
        // Keep a short-lived receipt per payment before sending. If the HTTP
        // result is ambiguous (or the process crashes), block blind retries.
        $receipts = [];
        foreach ($plan['payments'] as $payment) {
            $key = 'newslot:treasury:payment-pending:'.sha1(json_encode([$id, $payment['id'], $payment['date'], $payment['account'], $payment['cents']], JSON_THROW_ON_ERROR));
            if (Cache::has($key)) {
                throw new TreasuryPaymentException('Hay un intento anterior sin confirmar para '.$payment['nick'].'. Revisa Movimientos antes de repetirlo. La protección se mantiene durante 24 horas.', true);
            }
            $receipts[$key] = true;
        }
        if (!Cache::putMany($receipts, now()->addDay())) {
            throw new TreasuryPaymentException('No se pudo preparar la protección contra duplicados. No se ha enviado el lote.');
        }
        try {
            $this->sheets->batchWriteSpreadsheetValues($id, $plan['data']);
            $rows = $this->read($id, 'Movimientos', $range);
            $afterFormulas = $this->read($id, 'Movimientos', $range, 'FORMULA');
            $beforeFormulas = array_slice($formulas, $plan['first'] - 1, $plan['last'] - $plan['first'] + 1);
            foreach ($beforeFormulas as $index => $before) {
                foreach ([3, 8] as $col) {
                    if (($afterFormulas[$index][$col] ?? null) !== ($before[$col] ?? null)) {
                        throw new TreasuryPaymentException('Una fórmula D/I ha cambiado tras la escritura.');
                    }
                }
            }
            if (!$this->planner->verifiedPlan($rows, $plan)) {
                throw new TreasuryPaymentException('No coincide la verificación de los movimientos escritos.');
            }
        } catch (Throwable $exception) {
            $this->audit->action('treasury.payments.unverified', ['payments' => $plan['payments'], 'exception' => $exception::class]);
            report($exception);
            $this->invalidate($id, $plan['payments']);
            throw new TreasuryPaymentException('No se pudo confirmar la escritura. Puede haberse realizado. Comprueba Movimientos antes de volver a registrar. El intento queda protegido durante 24 horas.', true);
        }
        $this->audit->action('treasury.payments.registered', ['payments' => $plan['payments']]);
        $this->invalidate($id, $plan['payments']);
        try {
            foreach (array_keys($receipts) as $key) {
                Cache::forget($key);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
        return $plan['payments'];
    }

    private function invalidate(string $id, array $payments): void
    {
        try {
            Cache::forget('newslot:treasury:public:'.sha1($id));
            foreach (['Resumen' => 'A1:H40', 'Movimientos' => 'A1:J', 'Jugadores' => 'A1:H', 'Vista pública cuotas' => 'A1:Z', 'Control mensual' => 'A1:P'] as $sheet => $range) {
                Cache::forget('newslot:treasury:range:'.sha1($id.'|'.$sheet.'|'.$range));
            }
            $nicks = array_map(fn ($p) => $this->nickKey($p['nick']), $payments);
            foreach (User::query()->get(['id', 'nick']) as $user) {
                if (in_array($this->nickKey((string) $user->nick), $nicks, true)) {
                    Cache::forget('newslot:treasury:member:'.sha1($id.'|'.$user->id.'|'.$user->nick.'|'.now('Europe/Madrid')->format('Y-m')));
                }
            }
        } catch (Throwable $exception) {
            report($exception); // A cache problem cannot turn a verified payment into a retry.
        }
    }
}
