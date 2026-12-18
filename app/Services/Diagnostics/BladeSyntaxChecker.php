<?php

namespace App\Services\Diagnostics;

use Illuminate\Support\Facades\File;
use ParseError;
use Throwable;

final class BladeSyntaxChecker
{
    /**
     * Compile application Blade views in memory and parse the resulting PHP.
     * Do not render templates or run their database/session-dependent code.
     *
     * @return array{checked: int, errors: array<string, string>}
     */
    public function check(string $directory): array
    {
        $compiler = app('blade.compiler');
        $previousPath = $compiler->getPath();
        $checked = 0;
        $errors = [];

        try {
            foreach (File::allFiles($directory) as $file) {
                if (! str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }

                ++$checked;
                $relative = str_replace('\\', '/', $file->getRelativePathname());

                try {
                    $compiler->setPath($file->getPathname());
                    $compiled = $compiler->compileString(File::get($file->getPathname()));

                    // TOKEN_PARSE uses the actual running PHP parser, not a regex.
                    token_get_all($compiled, TOKEN_PARSE);
                } catch (ParseError $exception) {
                    $errors[$relative] = 'PHP: '.$exception->getMessage().' (línea compilada '.$exception->getLine().')';
                } catch (Throwable $exception) {
                    $errors[$relative] = 'Blade: '.$exception->getMessage();
                }
            }
        } finally {
            $compiler->setPath($previousPath);
        }

        ksort($errors);

        return ['checked' => $checked, 'errors' => $errors];
    }
}
