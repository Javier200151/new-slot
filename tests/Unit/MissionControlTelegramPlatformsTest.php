<?php

namespace Tests\Unit;

use App\Models\MemberProcedureSetting;
use App\Models\Platform;
use PHPUnit\Framework\TestCase;

class MissionControlTelegramPlatformsTest extends TestCase
{
    public function test_explicit_selection_including_empty_is_not_replaced_by_default(): void
    {
        self::assertSame([], (new MemberProcedureSetting(['telegram_server_platform_ids' => []]))->serverTelegramPlatformIds());
        self::assertSame([2, 4], (new MemberProcedureSetting(['telegram_server_platform_ids' => ['2', 4, 2]]))->serverTelegramPlatformIds());
        self::assertTrue((new Platform(['name' => 'Arma 3']))->isArma3());
        self::assertFalse((new Platform(['name' => 'Arma Reforger']))->isArma3());
    }
}
