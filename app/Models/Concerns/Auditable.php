<?php

namespace App\Models\Concerns;

use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

trait Auditable
{
    use LogsActivity;

    protected static function bootAuditable(): void
    {
        static::created(function ($model): void {
            app(\App\Services\FileAuditService::class)->recordChanges($model, false, true);
        });
        static::updated(function ($model): void {
            app(\App\Services\FileAuditService::class)->recordChanges($model, false);
        });
        static::deleted(function ($model): void {
            app(\App\Services\FileAuditService::class)->recordChanges($model, true);
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()

            /*
             * Logs normales de cambios de BD.
             */
            ->useLogName('audit')

            /*
             * Guardar todos los campos.
             */
            ->logAll()

            /*
             * JAMÁS guardar estas credenciales.
             */
            ->logExcept([
                'password',
                'remember_token',
            ])

            /*
             * No generar log solo porque Laravel
             * haya cambiado updated_at.
             */
            ->dontLogIfAttributesChangedOnly([
                'updated_at',
            ])

            /*
             * En updates guardar únicamente
             * los campos modificados.
             */
            ->logOnlyDirty()

            /*
             * No guardar actividades vacías.
             */
            ->dontLogEmptyChanges();
    }
}