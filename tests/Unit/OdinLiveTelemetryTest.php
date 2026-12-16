<?php

namespace Tests\Unit;

use App\Services\Odin\OdinLiveTelemetry as Telemetry;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class OdinLiveTelemetryTest extends TestCase
{
    private const SESSION = '2026-12-15-18-54-0-123-123456-1';
    private const LAUNCH = '11111111-1111-4111-8111-111111111111';
    private function inspect(string $tail): array
    {
        return Telemetry::inspect($tail, new DateTimeImmutable('2026-12-15T18:45:25Z'), new DateTimeImmutable('2026-12-15T18:55:25Z'));
    }
    private function start(): string { return '19:54:00 "ODIN START '.self::SESSION.' altis 850 size=30720 launch_id='.self::LAUNCH.'"'; }
    private function player(string $seconds = '80.0'): string { return '19:55:20 "ODIN PLAYER '.self::SESSION.' ['.$seconds.',1,""Test"",[]]"'; }

    public function test_recent_samples_and_matching_start_verify_recording(): void
    {
        $data = $this->inspect($this->start()."\n".$this->player());
        self::assertTrue($data['recent']);
        self::assertSame(self::LAUNCH, $data['launch_id']);
        self::assertSame(4, $data['age']);
        self::assertSame('recording', Telemetry::status($data, true, self::LAUNCH, 10));
        self::assertSame('unauthorized', Telemetry::status($data, true, null, 10));
        self::assertSame('unauthorized', Telemetry::status($data, true, 'another', 10));
        self::assertSame('unexpected', Telemetry::status($data, false, null, 10));
    }

    public function test_start_old_samples_and_truncated_samples_are_not_recording(): void
    {
        foreach ([$this->start(), str_replace(self::SESSION, '2026-12-15-18-50-0-123-123456-1', $this->player('0')), '19:55:20 "ODIN PLAYER '.self::SESSION.' [80,1', 'garbage '.$this->player()] as $tail) {
            self::assertFalse($this->inspect($tail)['recent']);
        }
        self::assertSame('missing', Telemetry::status($this->inspect($this->start()), true, self::LAUNCH, 10));
        self::assertSame('waiting', Telemetry::status($this->inspect(''), true, null, 0));
        self::assertSame('disabled', Telemetry::status($this->inspect(''), false, null, 10));
        self::assertSame('unknown', Telemetry::status(null, true, self::LAUNCH, 10));
    }

    public function test_tail_can_start_mid_session_but_end_closes_and_old_process_is_rejected(): void
    {
        $mid = $this->inspect($this->player('8.0e1'));
        self::assertTrue($mid['recent']);
        self::assertFalse($mid['start_seen']);
        $end = '19:55:23 "ODIN END '.self::SESSION.' 83 mission-ended"';
        self::assertFalse($this->inspect($this->player()."\n".$end)['recent']);
        self::assertFalse($this->inspect($end."\n".$this->player())['recent']);
        self::assertFalse($this->inspect(str_replace(self::SESSION, '2026-12-15-18-44-0-123-123456-1', $this->player('680')))['recent']);
    }

    public function test_rpt_selection_rejects_hc_old_and_ambiguous_files(): void
    {
        $started = new DateTimeImmutable('2026-12-15T18:45:25Z');
        $name = 'arma3server_x64_2026-12-15_19-45-25.rpt';
        $catalog = ['fuentes' => [
            ['id'=>'HC1','archivos'=>[['nombre'=>$name]]],
            ['id'=>'server','archivos'=>[['nombre'=>'arma3server_x64_2026-12-14_19-45-25.rpt'],['nombre'=>$name]]],
        ]];
        self::assertSame(['source'=>'server','name'=>$name], Telemetry::selectRpt($catalog, $started));
        self::assertNull(Telemetry::selectRpt(['fuentes'=>[$catalog['fuentes'][0]]], $started));
        $catalog['fuentes'][1]['archivos'][] = ['nombre'=>'arma3server_x64_2026-12-15_19-45-26.rpt'];
        self::assertNull(Telemetry::selectRpt($catalog, $started));
    }
    public function test_real_mission_control_catalog_selects_current_process_with_alias(): void
    {
        $started = new DateTimeImmutable('2026-12-15T23:36:55.70555+01:00');
        $name = 'arma3server_x64_2026-12-15_23-36-55.rpt';
        $catalog = ['archivos' => [
            ['fuente'=>'servidor','nombre'=>$name,'tamano'=>713318,'modificado'=>'2026-12-15T23:52:20.3695846+01:00','ultimo'=>true],
            ['fuente'=>'hc3','nombre'=>'arma3server_x64_2026-12-15_23-38-03.rpt','modificado'=>'2026-12-15T23:43:36.124191+01:00','ultimo'=>true],
            ['fuente'=>'servidor','nombre'=>'arma3server_x64_2026-12-15_23-36-40.rpt','modificado'=>'2026-12-15T23:36:48.1805189+01:00','ultimo'=>false],
            ['fuente'=>'servidor','nombre'=>'arma3server_x64_2026-12-15_19-45-25.rpt','modificado'=>'2026-12-15T22:34:15.0731644+01:00','ultimo'=>false],
        ]];
        foreach (['server','servidor'] as $source) {
            self::assertSame(['source'=>'servidor','name'=>$name], Telemetry::selectRpt($catalog, $started, $source));
        }
        $catalog['archivos'][0]['ultimo'] = false;
        self::assertNull(Telemetry::selectRpt($catalog, $started));
        $catalog['archivos'][0]['ultimo'] = true;
        $catalog['archivos'][0]['modificado'] = '2026-12-15T23:36:48+01:00';
        self::assertNull(Telemetry::selectRpt($catalog, $started));
    }

    public function test_conflicting_latest_metadata_does_not_override_better_match(): void
    {
        $started = new DateTimeImmutable('2026-12-15T23:36:55+01:00');
        $catalog = ['archivos' => [
            ['fuente'=>'servidor','nombre'=>'arma3server_x64_2026-12-15_23-36-55.rpt','modificado'=>'2026-12-15T23:52:20+01:00','ultimo'=>false],
            ['fuente'=>'servidor','nombre'=>'arma3server_x64_2026-12-15_23-36-56.rpt','modificado'=>'2026-12-15T23:52:21+01:00','ultimo'=>true],
        ]];
        self::assertNull(Telemetry::selectRpt($catalog, $started));
        $catalog['archivos'][0]['ultimo'] = true;
        self::assertNull(Telemetry::selectRpt($catalog, $started));
    }
}
