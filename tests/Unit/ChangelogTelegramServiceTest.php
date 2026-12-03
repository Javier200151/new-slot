<?php

namespace Tests\Unit;

use App\Services\ChangelogTelegramService;
use App\Services\MemberProcedures\TelegramService;
use Tests\TestCase;

class ChangelogTelegramServiceTest extends TestCase
{
    public function test_message_uses_exact_network_template_and_dynamic_version(): void
    {
        $this->assertSame("Actualización de la web v1.6.0\n\nhttps://www.squadalpha.es/area/foro/changelog\n\nNuevas adiciones, cambios y fixes en la web.\n\nPor favor hacernos llegar cualquier fallo o bug que os encontréis.", ChangelogTelegramService::message('v1.6.0'));
        $this->assertStringStartsWith('Actualización de la web v1.7.0', ChangelogTelegramService::message('v1.7.0'));
    }

    public function test_disabled_telegram_does_not_query_pending_entries(): void
    {
        $telegram = $this->mock(TelegramService::class);
        $telegram->shouldReceive('isConfigured')->once()->andReturn(false);
        $telegram->shouldNotReceive('sendMessage');
        $this->assertSame(0, app(ChangelogTelegramService::class)->notifyDue());
    }
}
