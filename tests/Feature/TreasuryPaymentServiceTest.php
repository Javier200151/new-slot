<?php

namespace Tests\Feature;

use App\Filament\Pages\MarkTreasuryPayment;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\MemberProcedures\GoogleSheetsService;
use App\Services\Treasury\TreasuryPaymentException;
use App\Services\Treasury\TreasuryPaymentPlanner;
use App\Services\Treasury\TreasuryPaymentService;
use App\Services\Treasury\TreasurySheetParser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TreasuryPaymentFixture as F;
use Tests\TestCase;

class TreasuryPaymentServiceTest extends TestCase
{
    private FakeTreasuryPaymentSheets $sheets;
    private AuditLogger $audit;
    private TreasuryPaymentService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $connection = config('database.default');
        $this->assertSame('sqlite', config("database.connections.{$connection}.driver"));
        $this->assertSame(':memory:', config("database.connections.{$connection}.database"));
        $this->travelTo(Carbon::parse('2026-12-13 12:00:00', 'Europe/Madrid'));
        config(['cache.default' => 'array']);
        Schema::create('member_procedure_settings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('alpha_metopa_id')->nullable();
            $table->string('treasury_spreadsheet_id');
            $table->timestamps();
        });
        DB::table('member_procedure_settings')->insert(['id' => 1, 'alpha_metopa_id' => 1, 'treasury_spreadsheet_id' => 'fixture-sheet']);
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('nick');
            $table->softDeletes();
        });
        DB::table('users')->insert(['id' => 900, 'nick' => 'Aquiles87']);
        $this->sheets = new FakeTreasuryPaymentSheets;
        $this->audit = Mockery::mock(AuditLogger::class);
        $this->service = new TreasuryPaymentService($this->sheets, new TreasurySheetParser, new TreasuryPaymentPlanner, $this->audit);
        $this->app->instance(TreasuryPaymentService::class, $this->service);
        $this->signIn(true);
    }

    private function signIn(bool $allowed): void
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->setRawAttributes(['id' => 901, 'nick' => 'TesoreroPrueba'], true);
        $user->exists = true;
        $user->shouldReceive('can')->with(TreasuryPaymentService::PERMISSION)->andReturn($allowed);
        $this->actingAs($user);
    }

    public function test_permission_is_independent_and_denial_precedes_any_google_request(): void
    {
        self::assertSame('Marcar pago de cuota', config('newslot-permissions.groups.treasury.resources.treasury-settings.actions.register-payments'));
        $this->signIn(false);
        self::assertFalse(MarkTreasuryPayment::canAccess());
        try {
            $this->service->catalog();
            self::fail('Expected forbidden access.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }
        try {
            $this->service->register([F::payment()]);
            self::fail('Expected forbidden write.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }
        self::assertSame(0, $this->sheets->reads);
        self::assertSame(0, $this->sheets->writes);
    }

    public function test_catalog_uses_the_real_selector_and_existing_quarter_logic_and_excludes_ambiguous_players(): void
    {
        $this->sheets->players[] = [60, 'Ambiguo', 'Miembro', '01/01/2025', 0, 0, '', '061 | Ambiguo'];
        $this->sheets->players[] = [61, 'Duplicado', 'Miembro', '01/01/2025', 0, 0, '', '061 | Duplicado'];
        $this->sheets->players[] = [61, 'Otro', 'Miembro', '01/01/2025', 0, 0, '', '061 | Otro'];
        $result = $this->service->catalog();
        self::assertSame(3, $result['omitted']);
        self::assertCount(3, $result['players']);
        self::assertSame('029 | Mauro365', $result['players'][29]['selector']);
        self::assertTrue($result['players'][29]['paid']);
        self::assertFalse($result['players'][4]['paid']);
        self::assertSame('1.er trimestre 2027', $result['players'][29]['quarter']);
        self::assertSame(0, $this->sheets->writes);
    }

    public function test_a_verified_batch_writes_only_input_cells_and_clears_the_existing_cache_keys(): void
    {
        $this->audit->shouldReceive('action')->once()->with('treasury.payments.registered', Mockery::on(fn ($properties) => count($properties['payments']) === 2));
        $memberKey = 'newslot:treasury:member:'.sha1('fixture-sheet|900|Aquiles87|2026-12');
        $publicKey = 'newslot:treasury:public:'.sha1('fixture-sheet');
        Cache::put($memberKey, 'stale', 600);
        Cache::put($publicKey, 'stale', 600);
        $previous = $this->sheets->movements[5];
        $formulas = $this->sheets->formulas[6];
        $registered = $this->service->register([F::payment(59, ['account' => 'PayPal', 'amount' => '6,25']), F::payment()]);
        self::assertSame(1, $this->sheets->writes);
        self::assertSame([7, 8], array_column($registered, 'row'));
        self::assertSame($previous, $this->sheets->movements[5]);
        self::assertSame('004 | Aquiles87', $this->sheets->movements[6][2]);
        self::assertSame('Banco', $this->sheets->movements[6][6]);
        self::assertSame('Pago cuota de Aquiles87', $this->sheets->movements[6][9]);
        self::assertSame('PayPal', $this->sheets->movements[7][6]);
        self::assertSame($formulas[3], $this->sheets->formulas[6][3]);
        self::assertSame($formulas[8], $this->sheets->formulas[6][8]);
        self::assertFalse(Cache::has($memberKey));
        self::assertFalse(Cache::has($publicKey));
        try {
            $this->service->register([F::payment()]);
            self::fail('Expected duplicate protection.');
        } catch (TreasuryPaymentException $exception) {
            self::assertStringContainsString('pago idéntico', $exception->getMessage());
        }
        self::assertSame(1, $this->sheets->writes);
    }

    public function test_backdated_payment_preserves_mauro_and_verifies_every_shifted_row(): void
    {
        $this->audit->shouldReceive('action')->once()->with('treasury.payments.registered', Mockery::type('array'));
        $previous = $this->sheets->movements[5];
        $formulas = $this->sheets->formulas;
        $registered = $this->service->register([F::payment(4, ['date' => '2026-12-09'])]);
        self::assertSame([6], array_column($registered, 'row'));
        self::assertSame('004 | Aquiles87', $this->sheets->movements[5][2]);
        self::assertSame($previous, $this->sheets->movements[6]);
        foreach ([5, 6] as $i) {
            self::assertSame($formulas[$i][3], $this->sheets->formulas[$i][3]);
            self::assertSame($formulas[$i][8], $this->sheets->formulas[$i][8]);
        }
        self::assertSame(1, $this->sheets->writes);
    }

    public function test_invalid_historical_date_identifies_row_without_sending_any_write(): void
    {
        $this->sheets->movements[5][0] = '31/02/2026';
        $this->sheets->formulas[5][0] = '31/02/2026';
        try {
            $this->service->register([F::payment()]);
            self::fail('Expected invalid historical date.');
        } catch (TreasuryPaymentException $exception) {
            self::assertStringContainsString('fila 6, columna A', $exception->getMessage());
            self::assertStringContainsString('31/02/2026', $exception->getMessage());
            self::assertFalse($exception->uncertain);
        }
        self::assertSame(0, $this->sheets->writes);
    }

    public function test_fresh_paid_state_is_rechecked_before_writing(): void
    {
        self::assertFalse($this->service->catalog()['players'][4]['paid']);
        $this->sheets->players[2][5] = 15;
        try {
            $this->service->register([F::payment()]);
            self::fail('Expected a new confirmation.');
        } catch (TreasuryPaymentException $exception) {
            self::assertStringContainsString('Confirma', $exception->getMessage());
        }
        self::assertSame(0, $this->sheets->writes);
    }

    public function test_uncertain_write_is_not_reported_as_success_and_cannot_be_blindly_retried(): void
    {
        $this->audit->shouldReceive('action')->once()->with('treasury.payments.unverified', Mockery::type('array'));
        $this->sheets->failWrite = true;
        foreach ([1, 2] as $attempt) {
            try {
                $this->service->register([F::payment()]);
                self::fail('Expected uncertain result.');
            } catch (TreasuryPaymentException $exception) {
                self::assertTrue($exception->uncertain);
                self::assertStringContainsString($attempt === 1 ? 'No se pudo confirmar' : 'intento anterior sin confirmar', $exception->getMessage());
            }
        }
        self::assertSame(1, $this->sheets->writes);
    }

    public function test_payment_views_compile_to_valid_php(): void
    {
        foreach (['filament/pages/mark-treasury-payment', 'filament/pages/partials/treasury-payment-player'] as $view) {
            $compiled = \Illuminate\Support\Facades\Blade::compileString(file_get_contents(resource_path('views/'.$view.'.blade.php')));
            self::assertNotEmpty(token_get_all($compiled, TOKEN_PARSE), $view);
        }
    }

    public function test_page_defaults_and_individual_overrides_with_second_confirmation(): void
    {
        $page = app(MarkTreasuryPayment::class);
        $page->mount();
        $page->loadPlayers();
        self::assertSame('2026-12-13', $page->date);
        self::assertSame('9.00', $page->amount);
        self::assertSame('', $page->account);
        $page->togglePlayer(29);
        $page->togglePlayer(4);
        $page->account = 'Banco';
        self::assertFalse($page->canSubmit());
        $page->confirmations[29] = true;
        $page->overrides[29] = ['amount' => '6.50', 'account' => 'PayPal'];
        self::assertTrue($page->canSubmit());
        self::assertSame(15.5, $page->total());
        $page->togglePlayer(29);
        self::assertArrayNotHasKey(29, $page->confirmations);
        self::assertSame(9.0, $page->total());
        self::assertSame(0, $this->sheets->writes);
    }
}

/** An in-memory sheet: no credentials or HTTP calls are used by these tests. */
class FakeTreasuryPaymentSheets extends GoogleSheetsService
{
    public array $players;
    public array $movements;
    public array $formulas;
    public int $reads = 0;
    public int $writes = 0;
    public bool $failWrite = false;

    public function __construct()
    {
        $this->players = F::players();
        $this->movements = F::movements();
        $this->formulas = F::formulas();
    }

    public function hasCredentials(): bool { return true; }

    public function readSpreadsheetValues(string $spreadsheetId, string $range, string $renderOption = 'UNFORMATTED_VALUE', string $dateTimeRenderOption = 'FORMATTED_STRING'): array
    {
        $this->reads++;
        if ($spreadsheetId !== 'fixture-sheet') {
            throw new RuntimeException('Unexpected spreadsheet in isolated test.');
        }
        if (str_starts_with($range, "'Movimientos'!")) {
            if ($dateTimeRenderOption !== 'SERIAL_NUMBER') {
                throw new RuntimeException('Movimientos must request serial dates.');
            }
            $rows = $renderOption === 'FORMULA' ? $this->formulas : $this->movements;
            if (preg_match('/!A(\d+):J(\d+)$/', $range, $matches)) {
                return array_slice($rows, (int) $matches[1] - 1, (int) $matches[2] - (int) $matches[1] + 1);
            }
            return $rows;
        }
        return match ($range) {
            "'Jugadores'!A1:H" => $this->players,
            "'Vista pública cuotas'!A1:Z" => F::dues(),
            "'Control mensual'!A1:P" => F::control(),
            default => throw new RuntimeException('Unexpected range in test: '.$range),
        };
    }

    public function batchWriteSpreadsheetValues(string $spreadsheetId, array $data): void
    {
        if ($spreadsheetId !== 'fixture-sheet') {
            throw new RuntimeException('Unexpected spreadsheet in isolated test.');
        }
        $this->writes++;
        if ($this->failWrite) {
            throw new RuntimeException('Simulated ambiguous transport failure.');
        }
        $changed = [];
        foreach ($data as $part) {
            if (!preg_match('/!([A-J])(\d+):[A-J]\d+$/', $part['range'], $match)) {
                throw new RuntimeException('Unexpected write range.');
            }
            $index = (int) $match[2] - 1;
            $column = ord($match[1]) - ord('A');
            $this->movements[$index] = array_pad($this->movements[$index] ?? [], 10, '');
            foreach ($part['values'][0] as $offset => $value) {
                $this->movements[$index][$column + $offset] = $value;
                $this->formulas[$index][$column + $offset] = $value;
            }
            $changed[$index] = true;
        }
        foreach (array_keys($changed) as $index) {
            $this->movements[$index][3] = $this->movements[$index][2] === '' ? '' : (int) explode('|', $this->movements[$index][2])[0];
            $this->movements[$index][8] = $this->movements[$index][1] === 'Pago jugador' ? $this->movements[$index][7] : 0;
        }
        ksort($this->movements);
    }
}
