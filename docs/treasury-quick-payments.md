# Registro rápido de cuotas (022)

## Uso

Filament > Tesorería > Marcar pago de cuota. Disponible con `treasury-settings.register-payments` y acceso a Filament; la migración lo concede al rol admin. No requiere permiso para cambiar la configuración de Tesorería. Usa el Spreadsheet ID de Tesorería y la Service Account ya existentes.

Selecciona jugadores de la hoja Jugadores mediante su Selector exacto (columna H) e ID. Fecha de hoy (Europe/Madrid) e importe de 9,00 € por defecto. Elige Banco o PayPal explícitamente. Puedes cambiar los valores de cada seleccionado. Los jugadores al corriente según el cálculo trimestral de la web o marcados pagados en Vista pública cuotas requieren confirmación individual; los estados no verificables también requieren revisión. Los jugadores de ID/nick/selector ambiguo no son seleccionables.

La acción no cobra dinero: registra pagos ya recibidos. Una fila por jugador; escribe solo A:C, E:H y J, usando fecha serial y cantidad numérica con `RAW`. Respeta D/I, formato y validaciones existentes. Ordena el lote por fecha e ID. Utiliza las filas contiguas libres posteriores al último movimiento real; no usa huecos históricos. No permite fecha futura ni una anterior a la fecha más reciente registrada. Un pago histórico deberá registrarse manualmente conservando el orden, sin alterar su fecha real. Si no existen fórmulas D/I en las filas preparadas, ampliar la tabla manualmente antes de volver a registrar.

## Integridad

- Lectura fresca al abrir y antes de escribir; no se utiliza la caché como fuente de verdad.
- Bloqueo de aplicación por Spreadsheet ID mediante el almacén de caché configurado (debe ser compartido entre procesos; en producción se recomienda el almacén database existente).
- Rechazo de mismo jugador/fecha/cuenta/importe, incluso si el concepto histórico es distinto y aunque se confirme un pago adicional. Para dos pagos reales exactamente iguales, revisión y anotación manual.
- Se comprueban cabecera, filas vacías y fórmulas D/I; se vuelve a leer el rango de destino antes de una única escritura por lotes. La API de valores no proporciona una operación condicional compare-and-swap. No editar Movimientos manualmente al mismo tiempo que se registra un lote desde Filament.
- Verificación de fecha, selector, ID calculado, tipo, categoría, cuenta, importe, impacto calculado y concepto tras la escritura. Un resultado incierto no se considera éxito y no se reintenta automáticamente. Se conservan marcas de protección por pago durante 24 horas si la respuesta es ambigua; comprobar el Excel antes de cualquier intervención manual. Los intentos confirmados y no confirmados se auditan por separado.
- Se invalidan las cachés de resumen, rangos y saldos de los jugadores afectados tras una escritura confirmada o incierta.

## Validación antes de producción

1. Aplicar el ZIP en develop, comprobar que el único cambio en `config/newslot-permissions.php` es la nueva acción y ejecutar la migración local.
2. Ejecutar `php artisan test --filter=TreasuryPayment`, `php artisan test` y `node --test "tests/Js/*.test.cjs"`. Las nuevas pruebas usan una hoja simulada, nunca Google Sheets real.
3. Para la prueba visual/funcional, usar una copia independiente del Google Sheet con las mismas pestañas, fórmulas y validaciones; compartir únicamente esa copia con la cuenta de servicio y configurar temporalmente su ID en la instalación local. Verificar que la configuración local no apunta a la hoja de producción antes de pulsar Registrar pagos.
4. Comprobar un lote de varios jugadores, Banco/PayPal, fecha/importe individuales, confirmación de jugador en verde, repetición idéntica, orden, formato y fórmulas D/I. Confirmar que la vista de cuotas se actualiza y aparecen los logs de auditoría. Comprobar móvil y permisos de un usuario sin acceso.
5. No hacer merge hasta aprobar los tests y la prueba funcional sobre la copia. No cambiar Launcher, ODIN, OCAP ni las credenciales de Google Sheets para este parche.
