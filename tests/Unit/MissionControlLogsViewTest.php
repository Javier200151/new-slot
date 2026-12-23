<?php

namespace Tests\Unit;

use Tests\TestCase;

class MissionControlLogsViewTest extends TestCase
{
    public function test_logs_are_a_separate_read_only_tab_and_never_html(): void
    {
        $view = file_get_contents(resource_path('views/filament/pages/servidores-juego.blade.php'));
        $js = file_get_contents(public_path('js/filament-game-servers-control.js'));
        $this->assertStringContainsString('Logs de los servidores', $view);
        $this->assertStringContainsString('activeView', $view);
        $this->assertStringContainsString('x-ref="logOutput"', $view);
        $this->assertStringNotContainsString('x-html="logText"', $view);
        $this->assertStringContainsString('pre.textContent = text;', $js);
        $this->assertStringContainsString('this.logOffset = end;', $js);
        $this->assertStringContainsString('lines.slice(-20000)', $js);
        $this->assertStringContainsString('},3000);', $js);
    }
}
