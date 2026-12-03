<?php

namespace App\Services;

use App\Models\ChangelogEntry;
use App\Models\MemberProcedureSetting;
use App\Services\MemberProcedures\TelegramService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class ChangelogTelegramService
{
    public function __construct(private readonly TelegramService $telegram) {}

    public static function message(?string $version): string
    {
        $version = trim((string) $version);
        $title = $version === '' ? 'Actualización de la web' : 'Actualización de la web '.$version;

        return $title."\n\nhttps://www.squadalpha.es/area/foro/changelog\n\n"
            ."Nuevas adiciones, cambios y fixes en la web.\n\n"
            ."Por favor hacernos llegar cualquier fallo o bug que os encontréis.";
    }

    public function notifyDue(): int
    {
        if (! $this->telegram->isConfigured()) {
            return 0;
        }

        $chat = trim((string) MemberProcedureSetting::query()->value('telegram_network_chat_id'));
        if ($chat === '') {
            return 0;
        }

        $count = 0;
        ChangelogEntry::query()->where('is_published', true)
            ->whereNotNull('published_at')->where('published_at', '<=', now())
            ->whereNull('telegram_announced_at')->select('id')
            ->chunkById(50, function ($entries) use ($chat, &$count): void {
                foreach ($entries as $entry) {
                    try {
                        // Serialize competing scheduler invocations. Telegram is external:
                        // a crash after delivery but before commit can still cause a duplicate.
                        $sent = DB::transaction(function () use ($entry, $chat): bool {
                            $current = ChangelogEntry::query()->lockForUpdate()->find($entry->id);
                            if (! $current || ! $current->is_published || ! $current->published_at
                                || $current->published_at->isFuture() || $current->telegram_announced_at) {
                                return false;
                            }
                            $result = $this->telegram->sendMessage($chat, self::message($current->version));
                            if ((int) ($result['message_id'] ?? 0) <= 0) {
                                throw new \RuntimeException('Telegram no confirmó el mensaje.');
                            }
                            DB::table('changelog_entries')->where('id', $current->id)
                                ->update(['telegram_announced_at' => now()]);
                            return true;
                        });
                        $count += (int) $sent;
                    } catch (\Throwable) {
                        // No tokens, chat IDs or remote request details in logs.
                        Log::warning('No se pudo anunciar el changelog en Network.', ['changelog_id' => $entry->id]);
                    }
                }
            });
        return $count;
    }
}
