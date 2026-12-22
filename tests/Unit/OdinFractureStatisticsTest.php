<?php

namespace Tests\Unit;

use App\Services\Statistics\MetricCatalog;
use App\Services\Statistics\OdinMetricExtractor;
use PHPUnit\Framework\TestCase;

final class OdinFractureStatisticsTest extends TestCase
{
    private function extract(array $records): array
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, "ODIN START 1-2-3 world 850 combat odin2 medical2\n");
        foreach ($records as [$kind, $data]) {
            fwrite($stream, "ODIN {$kind} 1-2-3 ".json_encode($data, JSON_THROW_ON_ERROR)."\n");
        }
        fwrite($stream, "ODIN END 1-2-3 100 end\n");
        rewind($stream);
        try { return (new OdinMetricExtractor())->extract($stream); }
        finally { fclose($stream); }
    }

    private function player(int $id = 1): array
    {
        return [0, $id, 'Jugador'.$id, 'ALPHA', [0,0,0], [0,1,0], [], [], ['Consciente',-1,[],[],[],[]], '', []];
    }

    private function medical(float $time, array $parts, int $id = 1): array
    {
        return [$time, $id, [$parts, '', 0, false]];
    }

    public function test_fractures_are_new_transitions_not_repeated_samples_or_unconsciousness(): void
    {
        $result = $this->extract([
            ['PLAYER', $this->player()],
            ['MEDICAL', $this->medical(1, [0,0,0,0,0,0])],
            ['MEDICAL', $this->medical(5, [0,0,1,0,0,0])],
            ['MEDICAL', $this->medical(10, [0,0,1,0,0,0])],
            ['MEDICAL', $this->medical(15, [0,0,2,1,0,0])],
            ['MEDICAL', $this->medical(20, [0,0,3,1,0,0])],
            ['MEDICAL', $this->medical(25, [0,0,1,1,0,0])],
            ['MEDICAL', $this->medical(30, [0,0,0,1,0,0])],
            ['MEDICAL', $this->medical(35, [0,0,1,1,0,0])],
        ]);
        self::assertSame(3, $result['players'][1]['metrics']['fractures']);
        self::assertSame(0, $result['players'][1]['metrics']['unconscious']);
        self::assertCount(3, $result['players'][1]['evidence']['fractures']);
        self::assertSame(5.0, $result['players'][1]['evidence']['fractures'][0]['t']);
    }

    public function test_existing_initial_fracture_counts_once_and_invalid_medical_is_ignored(): void
    {
        $result = $this->extract([
            ['PLAYER', $this->player()],
            ['MEDICAL', $this->medical(1, [0,0,0,0,1,2])],
            ['MEDICAL', $this->medical(5, [0,0,0,0,1,2])],
            ['MEDICAL', $this->medical(7, [1])],
        ]);
        self::assertSame(2, $result['players'][1]['metrics']['fractures']);
    }

    public function test_badges_keep_distinct_criteria(): void
    {
        $definitions = MetricCatalog::defaults();
        $old = current(array_filter($definitions, fn ($row) => $row[0] === 'cristal'));
        $new = current(array_filter($definitions, fn ($row) => $row[0] === 'fracturas'));
        self::assertSame('El rey de las siestas', $old[1]);
        self::assertSame('unconscious_avg', $old[2]);
        self::assertSame('El hombre de cristal', $new[1]);
        self::assertSame('fractures', $new[2]);
    }
}
