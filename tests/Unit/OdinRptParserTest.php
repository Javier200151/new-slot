<?php

namespace Tests\Unit;

use App\Services\Odin\OdinRptParser;
use PHPUnit\Framework\TestCase;

final class OdinRptParserTest extends TestCase
{
    public function test_extracts_two_sessions_and_preserves_quoted_arrays(): void
    {
        $id = '2026-12-5-11-40-21-500-421302-1';
        $id2 = '2026-12-5-12-0-0-1-2-2';
        $player = '[0.001,1,""Jugador"",""ALPHA 1-1"",[1,2,3],[0,1,0],[],[],[],[],[]]';
        $source = "Mission name: Prueba\n12:40:21 \"ODIN START $id Chernarus_2035 850 combat size=20480\"\n".
            "12:40:21 \"ODIN PLAYER $id $player\"\nsecret unrelated line\n".
            "12:40:21 \"ODIN PLAYER $id2 $player\"\n12:40:22 \"ODIN END $id2 25 finished\"\n";
        $r = (new OdinRptParser)->parse($source);
        self::assertCount(2, $r['sessions']);
        [$a, $b] = $r['sessions'];
        self::assertSame('2026-12-05 11:40:21', $a['started_at']);
        self::assertSame('Chernarus_2035', $a['world_id']);
        self::assertSame(20480, $a['world_size_m']);
        self::assertFalse($a['closed']);
        self::assertTrue($b['closed']);
        self::assertSame(25.0, $b['duration_seconds']);
        self::assertNull($b['world_id']);
        self::assertStringContainsString($player, $a['content']);
        self::assertStringNotContainsString('secret', $a['content']);
        self::assertStringNotContainsString($id2, $a['content']);
        self::assertSame($a['content'], (new OdinRptParser)->parse($a['content'])['sessions'][0]['content']);
    }

    public function test_preserves_vehicle_telemetry_from_updated_addon(): void
    {
        $source = 'ODIN PLAYER 1-2 [1,2,"player","group",[1,2,3],[0,1,0],[]]'."\n".
            'ODIN VEHICLE 1-2 [2,2,"vehicle","flight",[150,130,-2,90,90,1,-1,true,false,true,false,false,false,"",4]]'."\n";
        $result = (new OdinRptParser)->parse($source);
        self::assertCount(1, $result['sessions']);
        self::assertSame(0, $result['skipped']);
        self::assertSame(2.0, $result['sessions'][0]['duration_seconds']);
        self::assertStringContainsString('ODIN VEHICLE 1-2', $result['sessions'][0]['content']);
    }

    public function test_global_batches_are_preserved_while_player_count_remains_unchanged(): void
    {
        $source = "ODIN START 1-2 Altis 850 global1 size=30720\n".
            'ODIN PLAYER 1-2 [0,1,"P","G",[1,2,3],[0,1,0],[]]' . "\n".
            'ODIN GLOBAL 1-2 [2,[["e1","O_soldier_F","ai",[10,20,0],true,true,"","","hostile",90,-1]]]' . "\n".
            'ODIN GLOBAL 1-2 [3,[["e1","","removed",[0,0],false,false,"","","unknown",0,-1]]]' . "\n";
        $result = (new OdinRptParser)->parse($source);
        self::assertSame(0, $result['skipped']);
        self::assertSame(1, $result['sessions'][0]['player_samples']);
        self::assertSame(3.0, $result['sessions'][0]['duration_seconds']);
        self::assertSame(2, substr_count($result['sessions'][0]['content'], 'ODIN GLOBAL '));
    }

    public function test_flat_global_records_from_live_addon_are_preserved_without_changing_players(): void
    {
        $id = '2026-12-21-9-10-11-835-123188-1';
        $source = "ODIN START $id Altis 850 global1 size=30720\n".
            "ODIN PLAYER $id [0,1,\"P\",\"G\",[1,2,3],[0,1,0],[]]\n".
            "ODIN GLOBAL $id [0.00100708,\"2:312\",\"I_COGUEF_Desertor_UGL_WDL_01\",\"ai\",[9760.62,5749.09,3.74031],114,[0,0,0],true,\"GUER\",\"\",\"Ropata Naitaku\",1]\n".
            "ODIN GLOBAL $id [0.00100708,\"2:315\",\"I_COGUEF_Desertor_UGL_WDL_01\",\"ai\",[9759.27,5746.83,3.74024],105,[0,0,0],true,\"GUER\",\"\",\"Lagi Tuikabe\",1]\n";
        $result = (new OdinRptParser)->parse($source);
        self::assertSame(0, $result['skipped']);
        self::assertSame(1, $result['sessions'][0]['player_samples']);
        self::assertSame(2, substr_count($result['sessions'][0]['content'], 'ODIN GLOBAL '));
    }

    public function test_real_global_aircraft_and_ship_samples_are_accepted_without_relaxing_other_kinds(): void
    {
        $id = '2026-12-21-9-10-11-835-123188-1';
        $sample = static fn (string $kind): string =>
            "ODIN GLOBAL $id [1,\"veh-1\",\"B_Plane_CAS_01_F\",\"$kind\",[9760.62,5749.09,3.7],114,[0,0,0],true,\"WEST\",\"\",\"Aircraft\",1]\n";
        $source = "ODIN START $id Altis 850 global1 size=30720\n".
            "ODIN PLAYER $id [0,1,\"P\",\"G\",[1,2,3],[0,1,0],[]]\n".
            $sample('aircraft').$sample('ship').$sample('untrusted');
        $result = (new OdinRptParser)->parse($source);
        self::assertSame(1, $result['skipped']);
        self::assertSame(1, $result['sessions'][0]['player_samples']);
        self::assertSame(2, substr_count($result['sessions'][0]['content'], 'ODIN GLOBAL '));
    }

    public function test_live_static_weapons_and_mines_are_preserved_without_accepting_unknown_global_types(): void
    {
        $id = '2026-12-23-23-26-8-748-622653-1';
        $source = "ODIN START $id UMB_Colombia 850 global1 size=10240\n".
            "ODIN PLAYER $id [0,1,\"P\",\"G\",[9760,5749,3],[0,1,0],[]]\n".
            "ODIN GLOBAL $id [0.0039978,\"2:15\",\"I_COGUEF_Ametralladora_pesada_M2_de_50_elevada_WDL_01\",\"static\",[10334.1,5393.26,5.95546],136,[0,0,0],true,\"GUER\",\"\",\"Ametralladora pesada M2 de .50 (elevada)\",1]\n".
            "ODIN GLOBAL $id [0.0039978,\"2:167\",\"ACE_APERSMine_ToePopper_Ammo\",\"mine\",[9930.35,5781.31,13.2495],0,[0,0,0],true,\"unknown\",\"\",\"ACE_APERSMine_ToePopper_Ammo\",0]\n".
            "ODIN GLOBAL $id [1,\"2:999\",\"unknown\",\"unsafe_kind\",[1,2,3],0,[0,0,0],true,\"unknown\",\"\",\"unknown\",0]\n";
        $r = (new OdinRptParser)->parse($source);
        self::assertSame(3, $r['global_seen']);
        self::assertSame(2, $r['global_accepted']);
        self::assertSame(1, $r['global_rejected']);
        self::assertSame(1, $r['skipped']);
        self::assertCount(1, $r['sessions']);
        self::assertSame(1, $r['sessions'][0]['player_samples']);
        self::assertSame(2, substr_count($r['sessions'][0]['content'], 'ODIN GLOBAL '));
        self::assertStringNotContainsString('unsafe_kind', $r['sessions'][0]['content']);
    }

    public function test_global_counts_invalid_records_and_futuristic_odin_kinds_without_leaking_them_to_replay(): void
    {
        $id = '2026-12-21-11-19-36-440-483787-1';
        $source = "ODIN START $id Altis 850 global1 size=20480\n".
            "ODIN PLAYER $id [1,1,\"P\",\"G\",[1,2,3],[0,1,0],[]]\n".
            "ODIN GLOBAL $id [2,\"2:32\",\"B_HMG_01_high_F\",\"vehicle\",[1,2,3],180,[0,0,0],true,\"WEST\",\"\",\"M2\",1]\n".
            "ODIN GLOBAL $id [3,\"2:32\",\"B_HMG_01_high_F\",\"unexpected_kind\",[1,2,3],180,[0,0,0],true,\"WEST\",\"\",\"M2\",1]\n".
            "ODIN SENSOR_V2 $id [4,\"future-telemetry\"]\n";
        $result = (new OdinRptParser)->parse($source);
        self::assertSame(2, $result['global_seen']);
        self::assertSame(1, $result['global_accepted']);
        self::assertSame(1, $result['global_rejected']);
        self::assertSame(1, $result['skipped']);
        self::assertSame(['SENSOR_V2' => 1], $result['unknown_kinds']);
        self::assertCount(1, $result['sessions']);
        self::assertSame(1, substr_count($result['sessions'][0]['content'], 'ODIN GLOBAL '));
        self::assertStringNotContainsString('SENSOR_V2', $result['sessions'][0]['content']);
    }

    public function test_valid_flat_and_batched_global_have_no_rejections(): void
    {
        $id = '2026-12-21-11-19-36-440-483787-1';
        $source = "ODIN START $id Altis 850 global1\n".
            "ODIN PLAYER $id [0,1,\"P\",\"G\",[1,2,3],[0,1,0],[]]\n".
            "ODIN GLOBAL $id [1,\"2:312\",\"B_HMG_01_high_F\",\"vehicle\",[1,2,3],0,[0,0,0],true,\"WEST\",\"\",\"M2\",1]\n".
            "ODIN GLOBAL $id [2,[[\"e1\",\"B_soldier_F\",\"ai\",[1,2,3],true,true,\"\",\"\",\"unknown\",0,-1]]]\n";
        $r = (new OdinRptParser)->parse($source);
        self::assertSame(2, $r['global_seen']);
        self::assertSame(2, $r['global_accepted']);
        self::assertSame(0, $r['global_rejected']);
        self::assertSame(0, $r['skipped']);
    }

    public function test_invalid_player_is_not_a_recording_and_prefix_must_be_exact(): void
    {
        $r = (new OdinRptParser)->parse('ODIN PLAYER 1-2 [1,2,"bad","group",[1],[1,2],[]]');
        self::assertSame([], $r['sessions']);
        self::assertSame(1, $r['skipped']);
        self::assertTrue(OdinRptParser::extends("a\n", "a\nb\n"));
        self::assertFalse(OdinRptParser::extends("a\n", "b\na\n"));
        self::assertFalse(OdinRptParser::extends("a\n", "a\n"));
    }
    public function test_v3_launch_id_is_per_session_and_marker_events_remain_original(): void
    {
        $launch = '9a4f5b25-2b9f-45bf-ae2b-468a3054cde8';
        $source = "ODIN START 1-2 Altis 850 markers1 size=30720 launch_id=$launch\n".
            'ODIN PLAYER 1-2 [1,2,"P","G",[1,2,3],[0,1,0],[]]' . "\n".
            'ODIN EVENT 1-2 [2,2,"mapMarker","",[],[],["delete",1]]' . "\n".
            "ODIN START 3-4 Altis 850 size=30720\n".
            'ODIN PLAYER 3-4 [1,2,"P","G",[1,2,3],[0,1,0],[]]' . "\n";
        $parsed = (new OdinRptParser)->parse($source);
        self::assertSame($launch, $parsed['sessions'][0]['launch_id']);
        self::assertNull($parsed['sessions'][1]['launch_id']);
        self::assertFalse($parsed['sessions'][0]['launch_invalid']);
        self::assertSame(0, $parsed['skipped']);
        self::assertStringContainsString('mapMarker', $parsed['sessions'][0]['content']);
        $bad = (new OdinRptParser)->parse($source."ODIN START 1-2 Altis 850 size=30720 launch_id=invalid\n");
        self::assertTrue($bad['sessions'][0]['launch_invalid']);
    }

    public function test_updated_original_local_marker_fragments_preserve_scope_and_channel(): void
    {
        $source = "ODIN START 1-2 Altis 850 markers1 size=30720\n".
            'ODIN PLAYER 1-2 [1,2,"P","G",[1,2,3],[0,1,0],[]]'."\n".
            'ODIN EVENT 1-2 [2,0,"mapMarker","",[],[],["set",1,[66,"ICON",[100,200],[1,1],0,"ColorDefault",1,"Local","b_inf","Solid"],1,0]]'."\n".
            'ODIN EVENT 1-2 [2,0,"mapMarker","",[],[],["scope",1,[2]]]'."\n".
            'ODIN EVENT 1-2 [3,0,"mapMarker","",[],[],["delete",1]]'."\n";
        $result = (new OdinRptParser)->parse($source);
        self::assertCount(1, $result['sessions']);
        self::assertSame(0, $result['skipped']);
        $content = $result['sessions'][0]['content'];
        self::assertStringContainsString('[66,""ICON""', $content);
        self::assertStringContainsString('[""scope"",1,[2]]', $content);
        self::assertStringContainsString('[""delete"",1]', $content);
        self::assertSame($content, (new OdinRptParser)->parse($content)['sessions'][0]['content']);
    }

}
