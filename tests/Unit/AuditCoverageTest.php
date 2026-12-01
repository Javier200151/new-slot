<?php

namespace Tests\Unit;

use App\Support\AuditRedactor;
use App\Support\AuditRequestPolicy;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

class AuditCoverageTest extends TestCase
{
    public function test_redaction_is_recursive_and_preserves_file_names(): void
    {
        $this->assertSame(['stored_name' => 'a.pdf', 'nested' => ['access_token' => '[REDACTED]', 'client_secret' => '[REDACTED]']], AuditRedactor::clean([
            'stored_name' => 'a.pdf', 'nested' => ['access_token' => 'secret', 'client_secret' => 'secret'],
        ]));
    }

    public function test_livewire_receipt_never_copies_params_or_polling(): void
    {
        $request = Request::create('/livewire/update', 'POST', ['components' => [['calls' => [
            ['method' => 'save', 'params' => ['password']],
            ['method' => 'readLog', 'params' => ['secret']],
        ]]]]);
        $this->assertSame(['save'], AuditRequestPolicy::actions($request));
        $this->assertSame([], AuditRequestPolicy::actions(Request::create('/image.png', 'GET')));
    }
}
