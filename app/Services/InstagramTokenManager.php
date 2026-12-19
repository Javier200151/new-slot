<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** Lifecycle of an Instagram Login long-lived token. Tokens are never logged. */
final class InstagramTokenManager
{
    private function envToken(): string
    {
        return trim((string) config('services.instagram.access_token'));
    }

    /** Adopt a replacement .env token without reverting later automatic refreshes. */
    private function state(): ?object
    {
        $row = DB::table('instagram_tokens')->where('id', 1)->first();
        $env = $this->envToken();
        $fingerprint = $env !== '' ? hash('sha256', $env) : null;

        if (! $row) {
            if ($env === '') {
                return null;
            }
            DB::table('instagram_tokens')->insert([
                'id' => 1, 'token_ciphertext' => Crypt::encryptString($env),
                'env_fingerprint' => $fingerprint, 'initialized_at' => now(),
                'updated_at' => now(),
            ]);
            return DB::table('instagram_tokens')->where('id', 1)->first();
        }

        if ($env !== '' && ! hash_equals((string) ($row->env_fingerprint ?? ''), $fingerprint)) {
            DB::table('instagram_tokens')->where('id', 1)->update([
                'token_ciphertext' => Crypt::encryptString($env),
                'env_fingerprint' => $fingerprint,
                'initialized_at' => now(), 'refreshed_at' => null,
                'expires_at' => null, 'last_attempt_at' => null,
                'last_error_at' => null, 'last_error_code' => null,
                'last_error_message' => null, 'updated_at' => now(),
            ]);
            $this->clearFeedCache();
            Log::info('Instagram: detectado nuevo token de configuración; reiniciado seguimiento de renovación.');
            return DB::table('instagram_tokens')->where('id', 1)->first();
        }
        return $row;
    }

    public function token(): string
    {
        $state = $this->state();
        return $state ? Crypt::decryptString($state->token_ciphertext) : '';
    }

    /** @return array{needs_attention:bool,message:string,expires_at:?string,last_success_at:?string} */
    public function status(): array
    {
        $row = $this->state();
        if (! $row) {
            return ['needs_attention' => true, 'message' => 'No hay token configurado. Genera uno en Meta Developers.', 'expires_at' => null, 'last_success_at' => null];
        }
        $expiry = $row->expires_at ? \Illuminate\Support\Carbon::parse($row->expires_at) : null;
        $expired = $expiry && $expiry->isPast();
        $lastError = $row->last_error_message ?? null;
        $anchor = $row->refreshed_at ?: $row->initialized_at;
        $overdue = $anchor && \Illuminate\Support\Carbon::parse($anchor)->addDays(32)->isPast();
        $issue = (bool) ($expired || $lastError || $overdue);
        $message = $expired
            ? 'Token caducado según la última fecha conocida. Genera uno nuevo en Meta Developers y actualiza INSTAGRAM_ACCESS_TOKEN.'
            : ($lastError ?: ($overdue
                ? 'Renovación atrasada: han pasado más de 32 días sin éxito. Verifica Laravel Scheduler (schedule:run) y ejecuta la renovación manual.'
                : 'Sin incidencias registradas. La renovación automática se comprueba diariamente.'));

        return [
            'needs_attention' => $issue,
            'message' => $message,
            'expires_at' => $expiry?->format('d/m/Y H:i'),
            'last_success_at' => $row->refreshed_at,
        ];
    }

    /** Run every day; renew on/after day 30; retry failures on following days. */
    public function refreshIfDue(): bool
    {
        $state = $this->state();
        if (! $state) {
            Log::warning('Instagram: renovación automática imposible, falta token.');
            return false;
        }
        $anchor = $state->refreshed_at ?: $state->initialized_at;
        if ($anchor && \Illuminate\Support\Carbon::parse($anchor)->addDays(30)->isFuture()) {
            return false;
        }
        $this->refresh();
        return true;
    }

    /** @return array{expires_at: string} */
    public function refresh(): array
    {
        $token = $this->token();
        if ($token === '') {
            throw new RuntimeException('No hay un token de Instagram configurado.');
        }
        DB::table('instagram_tokens')->where('id', 1)->update(['last_attempt_at' => now(), 'updated_at' => now()]);

        try {
            $response = Http::timeout(15)->acceptJson()->get('https://graph.instagram.com/refresh_access_token', [
                'grant_type' => 'ig_refresh_token', 'access_token' => $token,
            ]);
        } catch (Throwable $e) {
            $this->failure('connection', 'No se pudo contactar con Meta. Se reintentará automáticamente.', null);
            throw new RuntimeException('No se pudo contactar con Instagram. Se volverá a intentar.', previous: $e);
        }

        if (! $response->successful()) {
            $code = (string) ($response->json('error.code') ?? $response->status());
            $expired = $code === '190' || $response->status() === 401;
            $message = $expired
                ? 'Meta rechazó el token (error 190/401). Puede estar caducado o revocado: genera uno nuevo en Meta Developers y actualiza INSTAGRAM_ACCESS_TOKEN.'
                : 'Meta rechazó la renovación (HTTP '.$response->status().', código '.$code.'). Se reintentará automáticamente.';
            $this->failure($code, $message, $response->status());
            throw new RuntimeException($message);
        }

        $newToken = $response->json('access_token');
        $expiresIn = $response->json('expires_in');
        if (! is_string($newToken) || $newToken === '' || ! is_numeric($expiresIn) || (int) $expiresIn < 1) {
            $this->failure('invalid_response', 'Meta devolvió una respuesta incompleta. Se reintentará automáticamente.', $response->status());
            throw new RuntimeException('Instagram devolvió una respuesta de renovación incompleta.');
        }

        $expiresAt = now()->addSeconds((int) $expiresIn);
        DB::table('instagram_tokens')->where('id', 1)->update([
            'token_ciphertext' => Crypt::encryptString($newToken),
            'expires_at' => $expiresAt, 'refreshed_at' => now(),
            'last_error_at' => null, 'last_error_code' => null,
            'last_error_message' => null, 'updated_at' => now(),
        ]);
        $this->clearFeedCache();
        Log::info('Instagram: token renovado correctamente.', ['expires_at' => $expiresAt->toDateTimeString()]);
        return ['expires_at' => $expiresAt->toDateTimeString()];
    }

    private function failure(string $code, string $message, ?int $httpStatus): void
    {
        DB::table('instagram_tokens')->where('id', 1)->update([
            'last_error_at' => now(), 'last_error_code' => $code,
            'last_error_message' => $message, 'updated_at' => now(),
        ]);
        Log::error('Instagram: fallo en renovación.', ['code' => $code, 'http_status' => $httpStatus]);
    }

    private function clearFeedCache(): void
    {
        for ($limit = 1; $limit <= 12; $limit++) {
            Cache::forget('homepage.instagram.v1.'.$limit);
        }
    }
}
