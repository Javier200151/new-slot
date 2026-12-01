<?php

namespace App\Support;

final class AuditRedactor
{
    public static function clean(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match('/(?:password|passwd|secret|token|credential|authorization|cookie|api[_-]?key|private[_-]?key|hmac|webhook[_-]?url)/i', $key)) {
                $data[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $data[$key] = self::clean($value);
            } elseif ($value instanceof \Illuminate\Support\Collection) {
                $data[$key] = self::clean($value->all());
            }
        }
        return $data;
    }
}
