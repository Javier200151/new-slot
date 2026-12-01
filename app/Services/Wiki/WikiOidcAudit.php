<?php

namespace App\Services\Wiki;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class WikiOidcAudit
{
    public function record(Request $request, string $operation, int $status, bool $verified, ?User $user = null, ?string $reason = null): void
    {
        $success = $status === 200;
        $event = 'wiki_oidc_'.$operation.($success ? '_succeeded' : '_rejected');

        try {
            $logger = activity('security')->event($event)->withProperties([
                'service' => 'BookStack',
                'client_verified' => $verified,
                'operation' => $operation === 'exchange' ? 'authorization_code' : 'userinfo',
                'result' => $success ? 'accepted' : 'rejected',
                'status' => $status,
                'reason' => $reason,
            ]);
            if ($user !== null) {
                $logger->performedOn($user)->causedBy($user);
            } else {
                $logger->causedByAnonymous();
            }
            $activity = $logger->log($event);
            if ($activity === null) {
                return;
            }
            // Suppress the generic receipt only after the specific entry was written.
            $request->attributes->set('wiki_oidc_audited', true);
        } catch (\Throwable $exception) {
            Log::error('No se pudo registrar la operación OIDC.', [
                'event' => $event,
                'exception' => $exception::class,
            ]);
        }
    }
}
