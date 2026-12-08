<?php

namespace Tests\Feature;

use App\Http\Controllers\OdinImportController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OdinImportEventsTest extends TestCase
{
    use \Tests\Support\OdinPageFixture;

    public function test_event_picker_lists_only_eligible_events_and_requires_import_permission(): void
    {
        $previous = config('database.default');
        config(['database.connections.odin_picker' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        DB::setDefaultConnection('odin_picker');
        try {
            $this->installOdinPage();
            foreach ([
                'CREATE TABLE platforms (id INTEGER PRIMARY KEY, name TEXT)',
                'CREATE TABLE activities (id INTEGER PRIMARY KEY, platform_id INTEGER, deleted_at TEXT)',
                'CREATE TABLE events (id INTEGER PRIMARY KEY, activity_id INTEGER, name TEXT, date TEXT, deleted_at TEXT)',
                "INSERT INTO platforms VALUES (1,'Arma 3'),(2,'Arma Reforger')",
                "INSERT INTO activities VALUES (1,1,NULL),(2,2,NULL),(3,1,'deleted')",
                "INSERT INTO events VALUES (1,1,'Alfa','2026-12-08 20:00:00',NULL),(2,1,'Alfa','2026-12-09 20:00:00',NULL),(3,2,'Other','2026-12-09 20:00:00',NULL),(4,1,'Deleted','2026-12-09 20:00:00','deleted'),(5,3,'Deleted activity','2026-12-09 20:00:00',NULL)",
            ] as $sql) { DB::statement($sql); }
            $user = \Mockery::mock(User::class)->makePartial();
            $user->shouldReceive('hasRole')->with('admin')->andReturn(false);
            $user->shouldReceive('can')->with('odin.import')->andReturn(true, false);
            $request = Request::create('/odin/api/v1/importaciones/eventos');
            $request->setUserResolver(fn () => $user);
            $controller = new OdinImportController;
            $response = $controller->events($request);
            self::assertSame([2, 1], array_column($response->getData(true)['data'], 'id'));
            self::assertSame('09/12/2026 20:00', $response->getData(true)['data'][0]['date']);
            try {
                $controller->events($request);
                self::fail('Import permission is required.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $error) {
                self::assertSame(403, $error->getStatusCode());
            }
        } finally {
            DB::setDefaultConnection($previous);
            DB::purge('odin_picker');
        }
    }
}
