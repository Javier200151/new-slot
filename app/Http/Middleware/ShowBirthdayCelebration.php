<?php

namespace App\Http\Middleware;

use App\Services\BirthdayNotificationService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Attach the original birthday greeting to whichever HTML page is visited first. */
final class ShowBirthdayCelebration
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $user = $request->user();

        if (! $request->isMethod('GET') || ! $user || ! app(BirthdayNotificationService::class)->isBirthdayToday($user)
            || $response->getStatusCode() !== 200 || $response instanceof StreamedResponse
            || $response instanceof BinaryFileResponse) {
            return $response;
        }

        $type = strtolower((string) $response->headers->get('Content-Type', ''));
        if (! str_contains($type, 'text/html')) {
            return $response;
        }

        $html = $response->getContent();
        if (! is_string($html) || stripos($html, '</body>') === false) {
            return $response;
        }

        $nick = htmlspecialchars((string) ($user->nick ?: 'compañero'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $date = now('Europe/Madrid')->format('Y-m-d');
        $key = htmlspecialchars('sqa-birthday-'.(string) $user->getAuthIdentifier().'-'.$date, ENT_QUOTES, 'UTF-8');
        $css = asset('css/birthday-celebration.css').'?v='.filemtime(public_path('css/birthday-celebration.css'));
        $js = asset('js/birthday-celebration.js').'?v='.filemtime(public_path('js/birthday-celebration.js'));
        $css = htmlspecialchars($css, ENT_QUOTES, 'UTF-8');
        $js = htmlspecialchars($js, ENT_QUOTES, 'UTF-8');

        $widget = <<<HTML
<link rel="stylesheet" href="{$css}">
<div class="birthday-celebration" data-sqa-birthday="{$key}" hidden>
    <div class="birthday-message" role="status" aria-live="polite">
        <strong>🎂 Feliz cumpleaños, {$nick}</strong>
        <span>Squad Alpha te desea un gran día.</span>
    </div>
</div>
<script src="{$js}" defer></script>
HTML;

        $response->setContent(preg_replace('~</body>~i', $widget."\n</body>", $html, 1));
        $response->headers->remove('Content-Length');

        return $response;
    }
}
