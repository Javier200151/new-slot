<?php

namespace Tests\Feature;

use App\Http\Middleware\ShowBirthdayCelebration;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class BirthdayCelebrationEveryPageTest extends TestCase
{
    private function runBirthdayMiddleware(?User $user, Response $response): Response
    {
        // Test the response decorator directly: the application's dynamic
        // /{page:slug} fallback would otherwise swallow temporary test URLs
        // and query the pages table in an unmigrated SQLite test database.
        $request = Request::create('/cualquier-pagina', 'GET');
        $request->setUserResolver(static fn () => $user);

        return app(ShowBirthdayCelebration::class)->handle($request, static fn () => $response);
    }

    public function test_birthday_widget_is_added_to_any_html_page_for_logged_in_user(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00:00', 'Europe/Madrid'));
        $user = new User(['nick' => 'ALPHA', 'birth_at' => '1990-12-21']);
        $user->id = 41;

        $response = $this->runBirthdayMiddleware($user, response('<html><body><main>Perfil o cualquier página</main></body></html>')->header('Content-Type', 'text/html'));
        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('data-sqa-birthday="sqa-birthday-41-2026-12-21"', (string) $response->getContent());
        self::assertStringContainsString('Feliz cumpleaños, ALPHA', (string) $response->getContent());
        self::assertStringContainsString('birthday-celebration.js', (string) $response->getContent());
    }

    public function test_guest_and_out_of_date_birthday_never_receive_widget(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00:00', 'Europe/Madrid'));
        $html = '<html><body><p>Sin celebración</p></body></html>';
        $guestResponse = $this->runBirthdayMiddleware(null, response($html)->header('Content-Type', 'text/html'));
        self::assertSame($html, $guestResponse->getContent());

        $user = new User(['nick' => 'ALPHA', 'birth_at' => '1990-12-20']);
        $user->id = 42;
        $otherDayResponse = $this->runBirthdayMiddleware($user, response($html)->header('Content-Type', 'text/html'));
        self::assertSame($html, $otherDayResponse->getContent());
    }

    public function test_json_responses_are_never_modified_even_on_birthday(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00:00', 'Europe/Madrid'));
        $user = new User(['nick' => 'ALPHA', 'birth_at' => '1990-12-21']);
        $user->id = 43;
        $json = response()->json(['ok' => true]);
        $result = $this->runBirthdayMiddleware($user, $json);
        self::assertSame(200, $result->getStatusCode());
        self::assertSame($json->getContent(), $result->getContent());
        self::assertSame(['ok' => true], json_decode($result->getContent(), true));
    }
}
