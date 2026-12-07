<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

class FileAuditService
{
    public function uploaded(string $original, string $disk, string $path, ?Model $subject = null, ?string $field = null): void
    {
        $this->record('file_uploaded', $disk, $path, $subject, $field, [
            'original_name' => $this->filename($original),
            'result' => 'stored',
        ]);
    }

    public function delete(string $disk, string $path, ?Model $subject = null, ?string $field = null): bool
    {
        $storage = Storage::disk($disk);
        $exists = $storage->exists($path);
        $deleted = $storage->delete($path);
        $this->record($deleted && $exists && ! $storage->exists($path) ? 'file_deleted' : 'file_delete_attempt', $disk, $path, $subject, $field, [
            'result' => ! $exists ? 'already_missing' : ($deleted && ! $storage->exists($path) ? 'deleted' : 'failed'),
        ]);
        return $deleted;
    }

    // A removed model reference is NOT proof of physical deletion.
    public function recordChanges(Model $model, bool $deleted, bool $created = false): void
    {
        foreach ($model->getAttributes() as $field => $value) {
            if (! preg_match('/(?:^|_)(?:image|images|photo|photos|file|files|attachment|attachments|document|documents|pbo|logo|icon|banner|pdf|path)(?:_|$)/i', $field)
                && ! in_array($field, ['briefing_sections', 'description_sections'], true)) {
                continue;
            }
            if (! $deleted && ! $created && ! $model->wasChanged($field)) {
                continue;
            }
            $before = $created ? [] : self::paths($deleted ? $model->getAttribute($field) : $model->getOriginal($field));
            $after = $deleted ? [] : self::paths($model->getAttribute($field));
            foreach (array_diff($before, $after) as $path) {
                $this->record('file_detached', $this->diskFor($path), $path, $model, $field, ['result' => 'reference_removed']);
            }
            foreach (array_diff($after, $before) as $path) {
                $this->record('file_attached', $this->diskFor($path), $path, $model, $field, ['result' => 'reference_added']);
            }
        }
    }

    public static function paths(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_unique(array_merge([], ...array_map(self::paths(...), array_values($value)))));
        }
        if (! is_string($value)) {
            return [];
        }
        if (str_starts_with(ltrim($value), '[') || str_starts_with(ltrim($value), '{')) {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? self::paths($decoded) : [];
        }
        // Only relative storage paths, not URLs, inline markup or bare names.
        if (strlen($value) > 1024 || str_contains($value, '..') || ! preg_match('~\A[A-Za-z0-9_-]+/(?:[^/\\\\\x00-\x1f<>:]+/)*[^/\\\\\x00-\x1f<>:]+\.[A-Za-z0-9]{1,12}\z~D', $value)) {
            return [];
        }
        return [$value];
    }

    private function diskFor(string $path): string
    {
        if (str_starts_with($path, 'maps/cartography/')) { return 'odin'; }
        return str_starts_with($path, 'activity-pbos/') ? 'local' : 'public';
    }

    private function filename(string $name): string
    {
        return Str::limit(preg_replace('/[\x00-\x1f\x7f]/', '', basename(str_replace('\\', '/', $name))) ?? '', 255, '');
    }

    private function record(string $event, string $disk, string $path, ?Model $subject, ?string $field, array $extra): void
    {
        try {
            if (! array_key_exists('original_name', $extra)) {
                $prior = Activity::query()->where('log_name', 'audit')->where('event', 'file_uploaded')
                    ->where('properties->disk', $disk)->where('properties->stored_path', $path)
                    ->latest('id')->first();
                $extra['original_name'] = $prior?->properties?->get('original_name');
            }
            $properties = [
                'disk' => $disk,
                'stored_path' => $path,
                'stored_name' => basename($path),
                'field' => $field,
                ...$extra,
            ];
            $logger = activity('audit')->event($event)->withProperties($properties);
            if ($subject?->exists || $subject?->getKey()) {
                $logger->performedOn($subject);
            }
            if (auth()->user() instanceof Model) {
                $logger->causedBy(auth()->user());
            }
            $logger->log($event);
        } catch (\Throwable $exception) {
            // Preserve the existing storage operation and make audit failures visible.
            report($exception);
        }
    }
}
