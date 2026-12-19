<?php

namespace Tests\Unit;

use App\Services\Odin\OdinReplayMode;
use PHPUnit\Framework\TestCase;

final class OdinReplayModeTest extends TestCase
{
    public function test_tactical_stream_removes_only_global_telemetry(): void
    {
        $source = "12:01 \"ODIN PLAYER 1-2 [0,1,\"\"Player\"\",\"\"Group\"\",[0,0,0],[1,0,0],[]]\"\n".
            "12:02 \"ODIN GLOBAL 1-2 [1,[[\"\"secret\"\"]]]\"\n".
            "12:03 \"ODIN CONTACTS 1-2 [1,1,[]]\"\n";
        $stream = fopen('php://temp','w+b');
        fwrite($stream,$source);rewind($stream);
        ob_start(); OdinReplayMode::stream($stream, 'tactical'); $filtered=ob_get_clean();
        fclose($stream);
        self::assertStringContainsString('ODIN PLAYER', $filtered);
        self::assertStringContainsString('ODIN CONTACTS', $filtered);
        self::assertStringNotContainsString('ODIN GLOBAL ', $filtered);
        self::assertStringNotContainsString('secret', $filtered);
    }

    public function test_global_stream_keeps_original_rpt_and_unknown_mode_defaults_to_tactical(): void
    {
        self::assertSame('tactical', OdinReplayMode::normalize('whatever'));
        self::assertSame('global', OdinReplayMode::normalize('global'));
        $stream=fopen('php://temp','w+b');fwrite($stream,"ODIN GLOBAL 1-2 [0,[]]\n");rewind($stream);
        ob_start();OdinReplayMode::stream($stream, 'global');$text=ob_get_clean();fclose($stream);
        self::assertSame("ODIN GLOBAL 1-2 [0,[]]\n", $text);
    }
}
