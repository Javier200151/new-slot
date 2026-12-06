<?php

namespace App\Services\Odin;

use Illuminate\Http\Response;

final class OdinViewer
{
    public static function available(): bool
    {
        return is_file(resource_path('odin/viewer.html'));
    }

    public static function render(array $context): Response
    {
        abort_unless(self::available(), 503);
        $html = file_get_contents(resource_path('odin/viewer.html'));
        abort_unless(is_string($html) && substr_count($html, '<!-- ODIN_WEB_CONTEXT -->') === 1, 503);
        $json = json_encode($context, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
        $html = str_replace('<!-- ODIN_WEB_CONTEXT -->', '<script id="odin-web-context" type="application/json">'.$json.'</script>', $html);
        // RPT has no consistent OS file-type association (notably in Safari).
        // Leave the native picker unrestricted; the import endpoint validates extensions.
        $html = str_replace(' accept=".rpt,.txt"', '', $html);
        // Apply the site's palette without altering the original viewer or its scripts.
        $theme = file_get_contents(resource_path('odin/squad-alpha-theme.css'));
        if (is_string($theme) && $theme !== '') {
            $styleEnd = strpos($html, '</style>');
            if ($styleEnd !== false) {
                $html = substr_replace($html, "\n".$theme."\n", $styleEnd, 0);
            }
        }

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ]);
    }
}
