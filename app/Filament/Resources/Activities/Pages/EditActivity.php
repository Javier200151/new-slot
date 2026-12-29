<?php

namespace App\Filament\Resources\Activities\Pages;

use Illuminate\Validation\ValidationException;
use App\Filament\Resources\Activities\ActivityResource;
use App\Models\Addon;
use App\Models\AddonPreset;
use App\Models\Faction;
use App\Models\RadioModel;
use App\Models\SlotType;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use App\Models\Country;
use App\Models\Army;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\VerticalAlignment;
use App\Services\AuditLogger;
use App\Services\ActivityBriefingSqfExporter;
use App\Models\ActivityStatus;
use App\Support\ActivityTypeAccess;
use App\Support\ActivityEditorSelection;
use App\Support\FactionOptionLabel;
use App\Support\ActivityTypeConfiguration;
use App\Support\ActivityPbo;
use App\Support\ActivityAddonsHtml;
use App\Support\ActivityAddons;
use App\Support\ActivityAddonMemory;
use App\Services\ActivityPboExportService;
use App\Services\PersistentCampaignPbo;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use App\Support\SlotQuickSelection;
use App\Support\BriefingMarkup;
use App\Support\BriefingSectionImages;
use App\Support\RadioNetworkOrder;
use App\Support\OrbatGlobalCommand;
use App\Filament\Resources\Activities\Pages\Concerns\ConfirmsPboReplacement;

class EditActivity extends EditRecord
{
    use ConfirmsPboReplacement;
    protected static string $resource = ActivityResource::class;
    
    protected array $auditDaysBefore = [];

    protected ?string $previousPboPath = null;
    protected ?string $previousPboKey = null;
    protected bool $inheritedCampaignPbo = false;
    protected ?string $campaignPboResolution = null;
    protected ?string $campaignPboSnapshot = null;

    protected array $auditEnemyFactionsBefore = [];

    private ?array $orbatFactionOptionsCache = null;


    /**
     * Capacidades de los modelos de radio durante la petición Livewire actual.
     * Evita repetir la misma consulta por cada campo Canal/Bloque/Frecuencia.
     *
     * @var array<int, array{channel: bool, block: bool, frequency: bool}>
     */
    protected static array $radioModelCapabilitiesCache = [];

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ActivityEditorSelection::addChoiceToFormData($data);
    }

    protected function mutateFormDataBeforeSave(
        array $data
    ): array {
        $data = ActivityEditorSelection::resolveChoice($data);
        $data = ActivityTypeConfiguration::normalizeActivityData($data);
        // El valor legado de OCAP es histórico e inmutable desde Filament.
        unset($data['ocap']);
        // Addons are saved independently by the modal, never by stale form state.
        unset($data['addons']);
        $campaignId = isset($data['campaign_id']) ? (int) $data['campaign_id'] : $this->record->campaign_id;
        $conflict = PersistentCampaignPbo::hasLinkConflict($this->record, $campaignId);
        $source = PersistentCampaignPbo::source($campaignId, $this->record->id);
        $seedEmpty = ! $conflict && ! $source && PersistentCampaignPbo::campaignKey($campaignId)
            && $this->record->campaign_id !== $campaignId && $this->record->pbo_path
            && ! str_starts_with((string) $this->record->pbo_key, 'campaign:');
        $this->campaignPboResolution = $seedEmpty ? 'activity' : ($conflict ? ($data['pbo_resolution'] ?? null) : null);
        $this->campaignPboSnapshot = $conflict
            ? \App\Models\Campaign::query()->find($campaignId)?->pbo_path : null;
        $data = app(PersistentCampaignPbo::class)->inherit($data, $this->record);
        unset($data['pbo_resolution'], $data['pbo_resolution_risk']);
        $this->inheritedCampaignPbo = $conflict || ($source && ($data['pbo_path'] ?? null) === $source->pbo_path
            && $source->pbo_path !== $this->record->pbo_path);
        $data = ActivityPbo::prepare($data, $this->record);
        if ($this->inheritedCampaignPbo && $this->campaignPboResolution !== 'activity' && $source) {
            foreach (['pbo', 'pbo_size_bytes', 'pbo_uploaded_by', 'pbo_uploaded_at'] as $column) {
                $data[$column] = $source->{$column};
            }
        }
        $data['pbo_key'] = PersistentCampaignPbo::campaignKey($campaignId) ?: 'activity:' . $this->record->id;
        $this->assertPboReplacementApproved($data['pbo_path'] ?? null, $this->record->pbo_path);

        $targetOperationTypeId =
            $data['activity_type_id'] ?? null;

        if (! ActivityTypeAccess::can(
            auth()->user(),
            'activities',
            'update',
            $targetOperationTypeId,
        )) {
            throw ValidationException::withMessages([
                'data.activity_type_id' =>
                    'No tienes permiso para modificar actividades de este tipo.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Estado al que queremos pasar el actividad
        |--------------------------------------------------------------------------
        */

        $targetStatus =
            ActivityStatus::query()
                ->whereKey(
                    $data['activity_status_id']
                    ?? null
                )
                ->value('name');

        $targetActivityType = ActivityTypeConfiguration::find($targetOperationTypeId);

        // Activity::updating inicializa cualquier slot obligatorio ausente.
        // No bloqueamos la publicación de un ORBAT que aún no se ha editado.



        /*
        |--------------------------------------------------------------------------
        | Solo necesitamos comprobarlo al pasar a BORRADOR
        |--------------------------------------------------------------------------
        */

        if ($targetStatus !== 'BORRADOR') {
            return $data;
        }


        /*
        |--------------------------------------------------------------------------
        | Comprobar eventos publicados
        |--------------------------------------------------------------------------
        |
        | Un actividad BORRADOR puede tener eventos BORRADOR preparados.
        |
        | Pero si ya existe un evento ACTIVO, FINALIZADO o cualquier otro
        | estado público, el actividad no puede volver a BORRADOR.
        |
        */

        $hasPublishedEvents =
            $this->record
                ->events()
                ->whereHas(
                    'eventStatus',
                    fn ($query) =>
                        $query->where(
                            'name',
                            '!=',
                            'BORRADOR'
                        )
                )
                ->exists();

        if ($hasPublishedEvents) {
            throw ValidationException::withMessages([
                'data.activity_status_id' =>
                    'No puedes pasar esta actividad a BORRADOR '
                    . 'porque tiene uno o más eventos publicados. '
                    . 'Los eventos deben permanecer en BORRADOR '
                    . 'antes de poder cambiar el estado de la actividad.',
            ]);
        }

        return $data;
    }

    protected function beforeSave(): void
    {
        $this->previousPboPath = $this->record->pbo_path;
        $this->previousPboKey = $this->record->pbo_key;
        $this->auditDaysBefore =
            $this->record
                ->days()
                ->orderBy('name')
                ->pluck('name')
                ->values()
                ->all();

        $this->auditEnemyFactionsBefore =
            $this->record
                ->enemyFactions()
                ->orderBy('name')
                ->pluck('name')
                ->values()
                ->all();
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data): Model {
            $oldKey = $record->pbo_key;
            $oldPath = $record->pbo_path;
            if ($this->campaignPboResolution === 'activity') {
                $campaign = \App\Models\Campaign::query()->lockForUpdate()->findOrFail((int) $data['campaign_id']);
                if (! $campaign->persistent || $campaign->pbo_path !== $this->campaignPboSnapshot
                    || $oldPath !== $data['pbo_path']) {
                    throw ValidationException::withMessages(['data.pbo_resolution' =>
                        'El PBO cambió mientras editabas. Recarga la página y vuelve a elegir.']);
                }
                $filename = strtolower(basename((string) $oldPath));
                if (\App\Models\Campaign::query()->whereKeyNot($campaign->id)
                    ->where('persistent', true)->whereNotNull('pbo_path')
                    ->whereRaw('LOWER(pbo) = ?', [$filename])->exists()) {
                    throw ValidationException::withMessages(['data.pbo_resolution' =>
                        'Otra campaña persistente ya utiliza este nombre de PBO. No se puede adoptar.']);
                }
                // Keep the original file physically; all other campaign activities inherit the new reference.
                $campaign->forceFill([
                    'pbo_path' => $oldPath, 'pbo' => $record->pbo,
                    'pbo_size_bytes' => $record->pbo_size_bytes,
                    'pbo_uploaded_by' => $record->pbo_uploaded_by,
                    'pbo_uploaded_at' => $record->pbo_uploaded_at,
                    'pbo_migrated_from_activity_id' => $record->id,
                ])->save();
            } elseif ($this->campaignPboResolution === 'campaign') {
                $campaign = \App\Models\Campaign::query()->lockForUpdate()->findOrFail((int) $data['campaign_id']);
                if ($campaign->pbo_path !== $this->campaignPboSnapshot) {
                    throw ValidationException::withMessages(['data.pbo_resolution' =>
                        'El PBO de la campaña ha cambiado. Recarga antes de guardar.']);
                }
            }
            $record->update($data);
            if ($this->campaignPboResolution === 'activity') {
                app(PersistentCampaignPbo::class)->propagate($campaign);
            }
            app(PersistentCampaignPbo::class)->reconcile($record, $oldKey, $oldPath);
            return $record;
        });
    }

    protected function afterSave(): void
    {
        if ($this->campaignPboResolution === 'activity') {
            app(ActivityPboExportService::class)->queueKey('campaign:' . $this->record->campaign_id,
                replaceApproved: true);
        }
        if ($this->previousPboPath !== $this->record->pbo_path) {
            if ($this->record->pbo_path && ! $this->inheritedCampaignPbo) {
                app(ActivityPboExportService::class)->queue(
                    $this->record,
                    strcasecmp($this->approvedPboReplacementName ?? '', basename($this->record->pbo_path)) === 0,
                );
            } elseif ($this->record->pbo_path && $this->inheritedCampaignPbo) {
                if ($this->record->pboExport?->status !== 'synced') {
                    app(ActivityPboExportService::class)->queueKey($this->record->pbo_key);
                }
            } else {
                app(ActivityPboExportService::class)->queue($this->record);
            }
            // The unselected file remains available for rollback; do not delete it during reconciliation.
            if ($this->campaignPboResolution === null) {
                ActivityPbo::deletePrevious($this->previousPboPath, $this->record->pbo_path);
            }
        }
        if ($this->previousPboKey && $this->previousPboKey !== $this->record->pbo_key) {
            app(ActivityPboExportService::class)->queueKey($this->previousPboKey);
            if ($this->record->pbo_path && $this->previousPboPath === $this->record->pbo_path) {
                app(ActivityPboExportService::class)->queue($this->record);
            }
        }
        $this->resetPboUploadTracking();
        $this->record->loadMissing('activityType');

        if (! ($this->record->activityType?->usesEnemyFactions() ?? false)) {
            $this->record->enemyFactions()->detach();
        }

        $daysAfter =
            $this->record
                ->days()
                ->orderBy('name')
                ->pluck('name')
                ->values()
                ->all();

        if (
            $this->auditDaysBefore
            !== $daysAfter
        ) {
            app(AuditLogger::class)
                ->change(
                    subject: $this->record,

                    event: 'activity_days_updated',

                    old: [
                        'days' =>
                            $this->auditDaysBefore,
                    ],

                    new: [
                        'days' =>
                            $daysAfter,
                    ],

                    properties: [
                        'relation' => 'days',

                        'table' =>
                            'activity_day_assignments',
                    ],
                );
        }


        $enemyFactionsAfter =
            $this->record
                ->enemyFactions()
                ->orderBy('name')
                ->pluck('name')
                ->values()
                ->all();

        if (
            $this->auditEnemyFactionsBefore
            !== $enemyFactionsAfter
        ) {
            app(AuditLogger::class)
                ->change(
                    subject: $this->record,

                    event:
                        'activity_enemy_factions_updated',

                    old: [
                        'enemy_factions' =>
                            $this
                                ->auditEnemyFactionsBefore,
                    ],

                    new: [
                        'enemy_factions' =>
                            $enemyFactionsAfter,
                    ],

                    properties: [
                        'relation' =>
                            'enemyFactions',

                        'table' =>
                            'activity_enemy_faction',
                    ],
                );
        }
    }

    protected function getFormActions(): array
    {
        return [
            $this->getSaveFormAction()
                ->label('Guardar'),

            $this->getCancelFormAction()
                ->label('Cancelar'),
        ];
    }

    private function canDownloadBriefingSqf(): bool
    {
        $this->record->loadMissing([
            'activityType',
            'platform',
        ]);

        $activityType = strtoupper(
            Str::ascii(
                trim(
                    (string) (
                        $this->record->activityType?->name
                        ?? ''
                    )
                )
            )
        );

        $platform = strtoupper(
            preg_replace(
                '/[^A-Za-z0-9]+/',
                '',
                Str::ascii(
                    trim(
                        (string) (
                            $this->record->platform?->name
                            ?? ''
                        )
                    )
                )
            )
            ?? ''
        );

        return in_array(
            $activityType,
            [
                'OPERACION',
                'OPERATIVO',
            ],
            true,
        )
            && $platform === 'ARMA3';
    }

    private function detectBriefingSqfSide(): string
    {
        $groups = collect(
            $this->record->orbat['groups'] ?? []
        )
            ->filter(
                fn (mixed $group): bool =>
                    is_array($group)
                    && (bool) ($group['visible'] ?? true)
                    && (int) ($group['faction_id'] ?? 0) > 0
            )
            ->values();

        if ($groups->isEmpty()) {
            return 'WEST';
        }

        $factionIds = $groups
            ->pluck('faction_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->filter()
            ->unique()
            ->values();

        $factions = Faction::query()
            ->with('side:id,name,description')
            ->whereIn('id', $factionIds)
            ->get()
            ->keyBy('id');

        foreach ($groups as $group) {
            $faction = $factions->get(
                (int) ($group['faction_id'] ?? 0)
            );

            if (! $faction?->side) {
                continue;
            }

            $description = trim(
                (string) ($faction->side->description ?? '')
            );

            if ($description !== '') {
                $candidate = strtoupper(
                    trim(explode(',', $description, 2)[0])
                );

                if (preg_match('/^[A-Z_][A-Z0-9_]*$/', $candidate)) {
                    return $candidate;
                }
            }

            $sideName = strtoupper(
                Str::ascii(
                    trim((string) $faction->side->name)
                )
            );

            $candidate = match ($sideName) {
                'BLUFOR' => 'WEST',
                'OPFOR' => 'EAST',
                'INDEPENDIENTE',
                'INDEPENDENT',
                'INDFOR' => 'RESISTANCE',
                'CIVIL',
                'CIVILIAN' => 'CIVILIAN',
                default => null,
            };

            if ($candidate !== null) {
                return $candidate;
            }
        }

        return 'WEST';
    }

    private function orbatFactionOptions(): array
    {
        if ($this->orbatFactionOptionsCache !== null) {
            return $this->orbatFactionOptionsCache;
        }

        return $this->orbatFactionOptionsCache = Faction::query()
            ->with([
                'side',
                'army.country',
            ])
            ->orderBy('name')
            ->get()
            ->mapWithKeys(
                fn (Faction $faction): array => [
                    $faction->id => FactionOptionLabel::make($faction),
                ]
            )
            ->all();
    }

    private static function briefingBbcodeToolbar(): HtmlString
    {
        return \App\Filament\Forms\BbcodeToolbar::make();
    }

    private static function slotPickerSchema(): array
    {
        $groups = SlotQuickSelection::pickerGroups();
        $pickerColumns = SlotQuickSelection::pickerColumns();
        $pickerImages = SlotQuickSelection::pickerImages();

        $fieldNames = collect(array_keys($groups))
            ->mapWithKeys(
                fn (string $slotTypeName): array => [
                    $slotTypeName => SlotQuickSelection::pickerFieldName(
                        $slotTypeName
                    ),
                ]
            )
            ->all();

        $normalizeSearch = static function (mixed $value): string {
            return Str::lower(
                Str::ascii(
                    trim((string) ($value ?? ''))
                )
            );
        };

        $buildSection = function (
            array $options,
            string $slotTypeName
        ) use (
            $fieldNames,
            $normalizeSearch,
            $pickerImages
        ): Section {
            $fieldName = $fieldNames[$slotTypeName];

            $filteredOptions = static function (
                Get $get
            ) use (
                $options,
                $slotTypeName,
                $normalizeSearch
            ): array {
                $query = $normalizeSearch($get('slot_search'));

                if ($query === '') {
                    return $options;
                }

                if (
                    str_contains(
                        $normalizeSearch($slotTypeName),
                        $query
                    )
                ) {
                    return $options;
                }

                return collect($options)
                    ->filter(
                        fn (mixed $label): bool => str_contains(
                            $normalizeSearch($label),
                            $query
                        )
                    )
                    ->all();
            };

            $slotTypeImage = $pickerImages[$slotTypeName] ?? null;

            $heading = filled($slotTypeImage)
                ? new HtmlString(
                    '<span style="display:inline-flex;align-items:center;gap:8px;min-width:0;">'
                    . '<img src="' . e(Storage::disk('public')->url($slotTypeImage)) . '" '
                    . 'alt="" width="24" height="24" '
                    . 'style="display:block;width:24px;height:24px;max-width:24px;max-height:24px;object-fit:contain;flex:0 0 24px;">'
                    . '<span style="min-width:0;">' . e($slotTypeName) . '</span>'
                    . '</span>'
                )
                : $slotTypeName;

            return Section::make($heading)
                ->visible(
                    function (Get $get) use (
                        $filteredOptions
                    ): bool {
                        return $filteredOptions($get) !== [];
                    }
                )
                ->schema([
                    ToggleButtons::make($fieldName)
                        ->hiddenLabel()
                        ->options($filteredOptions)
                        ->columns(1)
                        ->live()
                        ->afterStateUpdated(
                            function (
                                $state,
                                Set $set,
                                $livewire
                            ) use (
                                $fieldName,
                                $fieldNames
                            ): void {
                                if (blank($state)) {
                                    return;
                                }

                                foreach ($fieldNames as $otherFieldName) {
                                    if ($otherFieldName !== $fieldName) {
                                        $set($otherFieldName, null);
                                    }
                                }

                                $set(
                                    'selected_slot_choice',
                                    is_string($state) ? $state : null
                                );

                                /*
                                |----------------------------------------------
                                | Selección inmediata
                                |----------------------------------------------
                                |
                                | Al pulsar una opción se aplica directamente
                                | al slot y se cierra el modal.
                                |
                                */
                                $livewire->callMountedAction();
                            }
                        ),
                ])
                ->compact();
        };

        $columns = collect($pickerColumns)
            ->map(
                fn (array $columnGroups): array => collect($columnGroups)
                    ->map(
                        fn (
                            array $options,
                            string $slotTypeName
                        ): Section => $buildSection(
                            $options,
                            $slotTypeName
                        )
                    )
                    ->values()
                    ->all()
            )
            ->values();

        return [
            TextInput::make('slot_search')
                ->label('Buscar')
                ->placeholder('Buscar tipo o nombre de slot...')
                ->live(debounce: 200)
                ->dehydrated(false)
                ->extraInputAttributes([
                    'autocomplete' => 'off',
                ])
                ->columnSpanFull(),

            Hidden::make('selected_slot_choice')
                ->required(),

            Grid::make([
                'default' => 1,
                'md' => 2,
                'xl' => 4,
            ])
                ->schema(
                    $columns
                        ->map(
                            fn (array $columnSections): Grid =>
                                Grid::make(1)
                                    ->schema($columnSections)
                                    ->columnSpan(1)
                        )
                        ->all()
                )
                ->columnSpanFull(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getSaveFormAction()
                ->submit(null)
                ->action('save')
                ->label('Guardar')
                ->extraAttributes([
                    'class' =>
                        'operation-header-action--primary',
                ]),


            $this->getCancelFormAction()
                ->label('Cancelar')
                ->extraAttributes([
                    'class' =>
                        'operation-header-action--primary',
                ]),

            DeleteAction::make()
                ->extraAttributes([
                    'class' =>
                        'operation-header-action--primary',
                ]),

            ForceDeleteAction::make()
                ->extraAttributes([
                    'class' =>
                        'operation-header-action--primary',
                ]),

            RestoreAction::make()
                ->extraAttributes([
                    'class' =>
                        'operation-header-action--primary',
                ]),

            Action::make('downloadBriefingSqf')
                ->label('Descargar briefing.sqf')
                ->icon('heroicon-o-arrow-down-tray')
                ->extraAttributes([
                    'class' =>
                        'operation-header-action--secondary',
                ])
                ->visible(
                    fn (): bool =>
                        $this->canDownloadBriefingSqf()
                )
                ->modalHeading('Exportar briefing para Arma 3')
                ->modalDescription(
                    'Indica el bando jugable y la ruta del banner .paa. '
                    . 'El resto del briefing se genera automáticamente '
                    . 'a partir de las secciones guardadas en la actividad.'
                )
                ->modalSubmitActionLabel('Descargar briefing.sqf')
                ->form([
                    TextInput::make('side')
                        ->label('Bando')
                        ->default(
                            fn (): string =>
                                $this->detectBriefingSqfSide()
                        )
                        ->required()
                        ->maxLength(40)
                        ->helperText(
                            'Se intenta detectar desde la facción del ORBAT. '
                            . 'Puedes modificarlo antes de descargar. '
                            . 'Valores habituales: WEST, EAST, RESISTANCE o CIVILIAN.'
                        )
                        ->rules([
                            'regex:/^[A-Za-z_][A-Za-z0-9_]*$/',
                        ]),

                    TextInput::make('banner_path')
                        ->label('Imagen .paa del briefing')
                        ->placeholder('images\STILLHERE_banner.paa')
                        ->maxLength(255)
                        ->helperText(
                            'Opcional. Ruta dentro de la misión. '
                            . 'Ejemplo: images\STILLHERE_banner.paa'
                        ),
                ])
                ->action(
                    function (
                        array $data,
                        ActivityBriefingSqfExporter $exporter,
                    ) {
                        $sqf = $exporter->export(
                            $this->record,
                            (string) $data['side'],
                            (string) ($data['banner_path'] ?? ''),
                        );

                        return response()->streamDownload(
                            static function () use ($sqf): void {
                                echo $sqf;
                            },
                            'briefing.sqf',
                            [
                                'Content-Type' =>
                                    'text/plain; charset=UTF-8',
                                'Cache-Control' =>
                                    'no-store, no-cache, must-revalidate',
                            ],
                        );
                    }
                ),

            Action::make('editDescription')
            ->label('Editar descripción')
            ->visible(fn (): bool => $this->record->activityType?->usesBriefing() ?? true)
            ->extraAttributes([
                'class' =>
                    'operation-header-action--secondary',
            ])
            ->modalHeading('Editor de descripción')
            ->modalSubmitActionLabel('Guardar descripción')
            ->modalWidth('7xl')

            ->fillForm(function (): array {
                $description = $this->record->description ?? [];

                $sections = $description['sections'] ?? [];

                /*
                * Compatibilidad con el formato antiguo:
                *
                * description = [
                *     'content' => ...
                * ]
                */
                if (
                    blank($sections)
                    && filled($description['content'] ?? null)
                ) {
                    $sections = [
                        [
                            'title' => 'Descripción',
                            'content' => $description['content'],
                        ],
                    ];
                }

                /*
                * Normalizamos también las secciones antiguas
                * que todavía no tenían información de imagen.
                */
                $sections = collect($sections)
                    ->map(function (array $section): array {
                        return [
                            'title' => BriefingMarkup::toEditor(
                                $section['title'] ?? ''
                            ),

                            'content' => BriefingMarkup::toEditor(
                                $section['content'] ?? null
                            ),

                            'images' => BriefingSectionImages::forEditor($section),
                        ];
                    })
                    ->values()
                    ->all();

                return [
                    'sections' => $sections,
                ];
            })

            ->form([
                Repeater::make('sections')
                    ->label('Secciones')

                    ->schema([
                        Textarea::make('title')
                            ->label('Título')
                            ->required()
                            ->rows(2)
                            ->maxLength(1000)
                            ->aboveContent(self::briefingBbcodeToolbar())
                            ->helperText('Puedes usar BBCode.')
                            ->columnSpanFull(),

                        Textarea::make('content')
                            ->label('Contenido')
                            ->rows(10)
                            ->maxLength(50000)
                            ->aboveContent(self::briefingBbcodeToolbar())
                            ->helperText('Puedes usar BBCode. Imagen por URL: [img]URL[/img].')
                            ->columnSpanFull(),

                        Repeater::make('images')
                            ->label('Imágenes')
                            ->helperText('Puedes añadir varias imágenes a la misma sección y reordenarlas.')
                            ->schema([
                                FileUpload::make('image_upload')
                                    ->label('Imagen subida')
                                    ->image()
                                    ->disk('public')
                                    ->directory('activities/briefings')
                                    ->visibility('public')
                                    ->fetchFileInformation(false)
                                    ->getUploadedFileUsing(
                                        static function (string $file): ?array {
                                            $url = BriefingMarkup::imageUrl($file);

                                            if ($url === null) {
                                                return null;
                                            }

                                            return [
                                                'name' => basename($file),
                                                'size' => 0,
                                                'type' => null,
                                                'url' => $url,
                                            ];
                                        }
                                    )
                                    ->maxSize(5120)
                                    ->helperText('Opcional. Máx. 5 MB.')
                                    ->columnSpanFull(),

                                Hidden::make('legacy_image'),

                                Toggle::make('remove_legacy_image')
                                    ->label('Quitar imagen antigua por URL')
                                    ->helperText('Solo para imágenes antiguas por URL.')
                                    ->visible(
                                        fn (Get $get): bool => filled(
                                            $get('legacy_image')
                                        )
                                    )
                                    ->default(false)
                                    ->columnSpanFull(),

                                Select::make('image_position')
                                    ->label('Posición')
                                    ->options([
                                        'left' => 'Izquierda',
                                        'right' => 'Derecha',
                                        'top' => 'Arriba',
                                        'bottom' => 'Abajo',
                                    ])
                                    ->default('left')
                                    ->live()
                                    ->native(false),

                                Select::make('image_alignment')
                                    ->label('Alineación')
                                    ->options([
                                        'left' => 'Izquierda',
                                        'center' => 'Centrada',
                                        'right' => 'Derecha',
                                    ])
                                    ->default('left')
                                    ->native(false)
                                    ->visible(
                                        fn (Get $get): bool =>
                                            in_array(
                                                $get('image_position'),
                                                ['top', 'bottom'],
                                                true
                                            )
                                    ),

                                Select::make('image_width')
                                    ->label('Tamaño')
                                    ->options([
                                        '33' => '33%',
                                        '40' => '40%',
                                        '50' => '50%',
                                        '66' => '66%',
                                        '100' => '100%',
                                    ])
                                    ->default('40')
                                    ->native(false),

                                TextInput::make('image_caption')
                                    ->label('Pie de imagen')
                                    ->placeholder('Opcional')
                                    ->maxLength(255)
                                    ->columnSpanFull(),
                            ])
                            ->columns(3)
                            ->reorderableWithButtons()
                            ->collapsible()
                            ->itemLabel(fn (array $state): ?string => filled($state['image_caption'] ?? null)
                                ? (string) $state['image_caption']
                                : 'Imagen')
                            ->default([])
                            ->addActionLabel('Añadir imagen')
                            ->columnSpanFull(),
                    ])

                    ->itemLabel(
                        fn (array $state): ?string =>
                            $state['title'] ?? null
                    )

                    ->reorderableWithButtons()
                    ->collapsible()
                    ->default([])
                    ->addActionLabel('Añadir sección')
                    ->columnSpanFull(),
            ])

            ->action(function (array $data): void {
                $sections = collect($data['sections'] ?? [])
                    ->map(function (array $section): array {
                        $images = collect($section['images'] ?? [])
                            ->map(fn (array $image): ?array => BriefingSectionImages::fromEditor($image))
                            ->filter()
                            ->values()
                            ->all();

                        $firstImage = $images[0] ?? null;

                        return [
                            'title' => trim((string) ($section['title'] ?? '')),
                            'content' => trim((string) ($section['content'] ?? '')),
                            'images' => $images,

                            // Compatibilidad con cualquier consumidor antiguo de una sola imagen.
                            'image' => $firstImage['image'] ?? null,
                            'image_position' => $firstImage['image_position'] ?? 'left',
                            'image_alignment' => $firstImage['image_alignment'] ?? 'left',
                            'image_width' => $firstImage['image_width'] ?? '40',
                            'image_caption' => $firstImage['image_caption'] ?? null,
                        ];
                    })
                    ->filter(
                        fn (array $section): bool =>
                            $section['title'] !== ''
                            || $section['content'] !== ''
                            || $section['images'] !== []
                    )
                    ->values()
                    ->all();

                $this->record->forceFill([
                    'description' => [
                        'sections' => $sections,
                    ],
                ])->save();

                $this->record->refresh();

                Notification::make()
                    ->title('Descripción actualizada')
                    ->success()
                    ->send();
            }),
            Action::make('editOrbat')
                ->label('Editar ORBAT')
                ->visible(fn (): bool => $this->record->activityType?->usesOrbat() ?? true)
                ->extraAttributes([
                    'class' =>
                        'operation-header-action--secondary',
                ])
                ->modalHeading('Editor de ORBAT')
                ->modalSubmitActionLabel('Guardar ORBAT')
                ->modalWidth('7xl')
                ->fillForm(function (): array {
                    $data = SlotQuickSelection::prepareOrbat(
                        $this->record->orbat ?? ['groups' => []]
                    );
                    $data['confirm_multiple_required_slot'] = false;

                    return $data;
                })
                ->form([
                    Toggle::make('confirm_multiple_required_slot')
                        ->label(fn (): string => OrbatGlobalCommand::secondSlotQuestion($this->record->activityType))
                        ->helperText(fn (): string => 'Este tipo de actividad exige al menos un slot "'
                            . OrbatGlobalCommand::requiredSlotName($this->record->activityType)
                            . '". Activa esta confirmación únicamente si necesitas colocar más de uno.')
                        ->visible(fn (Get $get): bool => OrbatGlobalCommand::countEditorGroups(
                            $get('groups') ?? [],
                            $this->record->activityType,
                        ) > 1)
                        ->default(false)
                        ->columnSpanFull(),

                    Placeholder::make('orbat_slot_count_button')
                        ->label('')
                        ->content(new HtmlString(
                            '<button type="button" class="orbat-counts-trigger" data-orbat-counts-open>'
                            . 'Ver resumen de slots</button>'
                        ))
                        ->columnSpanFull(),

                    Repeater::make('groups')
                        ->label('Grupos')
                        ->columns(12)
                        ->extraAttributes([
                            'class' => 'orbat-group-cards',
                        ])
                        ->schema([
                            TextInput::make('name')
                                ->label('Nombre')
                                ->required()
                                ->maxLength(255)
                                ->extraAttributes(['class' => 'orbat-count-group-name'])
                                ->columnSpan(10),

                            Toggle::make('visible')
                                ->label('Visible')
                                ->inline(false)
                                ->live()
                                ->afterStateUpdated(function ($state, Get $get, Set $set): void {
                                    $slots = collect($get('slots') ?? [])
                                        ->map(function (array $slot) use ($state): array {
                                            $slot['visible'] = (bool) $state;

                                            return $slot;
                                        })
                                        ->values()
                                        ->all();

                                    $set('slots', $slots);
                                })
                                ->default(true)
                                ->columnSpan(2),

                            /*
                            |--------------------------------------------------------------------------
                            | Facción
                            |--------------------------------------------------------------------------
                            |
                            | Los nombres de facción suelen ser demasiado largos para un Select dentro
                            | de la tarjeta del grupo. Mostramos un resumen compacto y abrimos un modal
                            | ancho para buscar/filtrar la facción con comodidad.
                            |
                            */

                            Actions::make([
                                Action::make('chooseFaction')
                                    ->label(
                                        function (Get $get): HtmlString {
                                            $factionId = (int) ($get('faction_id') ?? 0);

                                            if ($factionId <= 0) {
                                                return new HtmlString(
                                                    '<span class="orbat-faction-clickable-copy orbat-faction-clickable-copy--empty">Sin facción seleccionada</span>'
                                                );
                                            }

                                            $label = $this->orbatFactionOptions()[$factionId]
                                                ?? e('Facción #' . $factionId);

                                            return new HtmlString(
                                                '<span class="orbat-faction-clickable-copy">' . $label . '</span>'
                                            );
                                        }
                                    )
                                    ->tooltip('Cambiar facción')
                                    ->color('gray')
                                    ->button()
                                    ->extraAttributes([
                                        'class' => 'orbat-faction-clickable',
                                    ])
                                    ->modalHeading('Escoger facción')
                                    ->modalDescription(
                                        'Busca directamente o filtra por país y ejército. Los nombres largos se muestran completos dentro de este popup.'
                                    )
                                    ->modalWidth('5xl')
                                    ->modalSubmitActionLabel('Usar facción')
                                    ->fillForm(
                                        fn (mixed $schemaState): array => [
                                            'selected_faction_id' => is_array($schemaState)
                                                ? ($schemaState['faction_id'] ?? null)
                                                : null,
                                            'faction_picker_country_id' => null,
                                            'faction_picker_army_id' => null,
                                        ]
                                    )
                                    ->schema([
                                        Grid::make(2)
                                            ->schema([
                                                Select::make('faction_picker_country_id')
                                                    ->label('País')
                                                    ->options(
                                                        fn (): array => Country::query()
                                                            ->orderBy('name')
                                                            ->pluck('name', 'id')
                                                            ->all()
                                                    )
                                                    ->searchable()
                                                    ->preload()
                                                    ->placeholder('Todos los países')
                                                    ->live()
                                                    ->afterStateUpdated(
                                                        function ($state, Get $get, Set $set): void {
                                                            $armyId = $get('faction_picker_army_id');

                                                            if (blank($state) || blank($armyId)) {
                                                                return;
                                                            }

                                                            $armyBelongsToCountry = Army::query()
                                                                ->whereKey($armyId)
                                                                ->where('country_id', $state)
                                                                ->exists();

                                                            if (! $armyBelongsToCountry) {
                                                                $set('faction_picker_army_id', null);
                                                            }
                                                        }
                                                    ),

                                                Select::make('faction_picker_army_id')
                                                    ->label('Ejército')
                                                    ->options(
                                                        function (Get $get): array {
                                                            $query = Army::query()
                                                                ->orderBy('name');

                                                            if (filled($get('faction_picker_country_id'))) {
                                                                $query->where(
                                                                    'country_id',
                                                                    $get('faction_picker_country_id')
                                                                );
                                                            }

                                                            return $query
                                                                ->pluck('name', 'id')
                                                                ->all();
                                                        }
                                                    )
                                                    ->searchable()
                                                    ->preload()
                                                    ->placeholder('Todos los ejércitos')
                                                    ->live(),
                                            ]),

                                        Select::make('selected_faction_id')
                                            ->label('Facción')
                                            ->options(
                                                function (Get $get): array {
                                                    $countryId = $get('faction_picker_country_id');
                                                    $armyId = $get('faction_picker_army_id');
                                                    $selectedId = $get('selected_faction_id');

                                                    if (blank($countryId) && blank($armyId)) {
                                                        return $this->orbatFactionOptions();
                                                    }

                                                    $query = Faction::query()
                                                        ->with([
                                                            'side',
                                                            'army.country',
                                                        ]);

                                                    $query->where(
                                                        function ($query) use (
                                                            $countryId,
                                                            $armyId,
                                                            $selectedId
                                                        ): void {
                                                            $query->where(
                                                                function ($query) use (
                                                                    $countryId,
                                                                    $armyId
                                                                ): void {
                                                                    if (filled($countryId)) {
                                                                        $query->whereHas(
                                                                            'army',
                                                                            fn ($armyQuery) => $armyQuery->where(
                                                                                'country_id',
                                                                                $countryId
                                                                            )
                                                                        );
                                                                    }

                                                                    if (filled($armyId)) {
                                                                        $query->where('army_id', $armyId);
                                                                    }
                                                                }
                                                            );

                                                            if (filled($selectedId)) {
                                                                $query->orWhere('factions.id', $selectedId);
                                                            }
                                                        }
                                                    );

                                                    return $query
                                                        ->orderBy('name')
                                                        ->get()
                                                        ->mapWithKeys(
                                                            fn (Faction $faction): array => [
                                                                $faction->id => FactionOptionLabel::make($faction),
                                                            ]
                                                        )
                                                        ->all();
                                                }
                                            )
                                            ->allowHtml()
                                            ->wrapOptionLabels()
                                            ->searchable()
                                            ->preload()
                                            ->required()
                                            ->extraAttributes([
                                                'class' => 'orbat-faction-picker-select',
                                            ]),
                                    ])
                                    ->action(
                                        function (array $data, Set $schemaSet): void {
                                            $factionId = isset($data['selected_faction_id'])
                                                ? (int) $data['selected_faction_id']
                                                : 0;

                                            if ($factionId <= 0) {
                                                return;
                                            }

                                            $schemaSet('faction_id', $factionId);
                                        }
                                    ),
                            ])
                                ->label('Facción')
                                ->fullWidth()
                                ->extraAttributes([
                                    'class' => 'orbat-faction-clickable-actions',
                                ])
                                ->columnStart(1)
                                ->columnSpan(12),

                            Hidden::make('faction_id')
                                ->required(),

                            Repeater::make('slots')
                                ->label('Slots')
                                ->columns(1)
                                ->grid(1)
                                ->extraAttributes([
                                    'class' => 'orbat-slot-cards',
                                ])
                                ->schema([
                                    Hidden::make('slot_key')
                                        ->default(fn (): string => (string) Str::ulid()),

                                    Hidden::make('slot_type_id')->live(),

                                    Hidden::make('slot_quick_name_id'),

                                    Hidden::make('slot_choice')
                                        ->required(),

                                    Grid::make(12)
                                        ->schema([
                                            Placeholder::make('slot_choice_preview')
                                                ->label('Tipo de slot')
                                                ->content(
                                                    function (Get $get): HtmlString {
                                                        $manualName = trim(
                                                            (string) ($get('name') ?? '')
                                                        );

                                                        $choice = is_string(
                                                            $get('slot_choice')
                                                        )
                                                            ? $get('slot_choice')
                                                            : null;

                                                        $resolved = SlotQuickSelection::resolveChoice(
                                                            $choice
                                                        );

                                                        $selectedName = trim(
                                                            (string) ($resolved['name'] ?? '')
                                                        );

                                                        $slotType = SlotQuickSelection::selectedLabel(
                                                            $choice
                                                        );

                                                        $slotTypeImage = SlotQuickSelection::selectedImage(
                                                            $choice
                                                        );

                                                        $primary = $selectedName !== ''
                                                            ? $selectedName
                                                            : ($manualName !== ''
                                                                ? $manualName
                                                                : 'Sin seleccionar');

                                                        $slotTypeMarkup = $slotType
                                                            ? '<span style="display:inline-flex;align-items:center;gap:.35rem;">'
                                                                . (filled($slotTypeImage)
                                                                    ? '<img src="' . e(Storage::disk('public')->url($slotTypeImage)) . '" alt="" style="width:1em;height:1em;object-fit:contain;flex:none;">'
                                                                    : '')
                                                                . '<span>' . e($slotType) . '</span>'
                                                                . '</span>'
                                                            : e('Escoge tipo y nombre base');

                                                        return new HtmlString(
                                                            '<div class="orbat-slot-choice-display">'
                                                            . '<strong>' . e($primary) . '</strong>'
                                                            . '<small>' . $slotTypeMarkup . '</small>'
                                                            . '</div>'
                                                        );
                                                    }
                                                )
                                                ->extraAttributes(fn (Get $get): array => [
                                                    'class' => 'orbat-slot-choice-field',
                                                    'data-orbat-slot-type' => SlotQuickSelection::selectedLabel(
                                                        $get('slot_choice')
                                                    ) ?? 'Sin tipo',
                                                ])
                                                ->columnSpan([
                                                    'default' => 12,
                                                    'sm' => 4,
                                                ]),

                                            TextInput::make('name')
                                                ->label('Nombre del slot')
                                                ->required()
                                                ->maxLength(255)
                                                ->live(onBlur: true)
                                                ->columnSpan([
                                                    'default' => 10,
                                                    'sm' => 7,
                                                ]),

                                            Actions::make([
                                                Action::make('chooseSlot')
                                                    ->label('')
                                                    ->icon('heroicon-o-squares-2x2')
                                                    ->tooltip('Escoger tipo de slot y nombre base')
                                                    ->color('primary')
                                                    ->iconButton()
                                                    ->extraAttributes([
                                                        'class' => 'orbat-slot-picker-icon',
                                                    ])
                                                    ->modalHeading('Escoger slot')
                                                    ->modalDescription(
                                                        'Selecciona un nombre rápido. El nombre se copiará al slot y podrás editarlo después si lo necesitas.'
                                                    )
                                                    ->modalWidth('7xl')
                                                    ->modalSubmitAction(false)
                                                    ->fillForm(
                                                        fn (mixed $schemaState): array =>
                                                            SlotQuickSelection::pickerFormData(
                                                                is_array($schemaState)
                                                                    && is_string($schemaState['slot_choice'] ?? null)
                                                                        ? $schemaState['slot_choice']
                                                                        : null
                                                            )
                                                    )
                                                    ->schema(
                                                        fn (): array => self::slotPickerSchema()
                                                    )
                                                    ->action(
                                                        function (
                                                            array $data,
                                                            Set $schemaSet
                                                        ): void {
                                                            $choice = is_string(
                                                                $data['selected_slot_choice'] ?? null
                                                            )
                                                                ? $data['selected_slot_choice']
                                                                : null;

                                                            $resolved = SlotQuickSelection::resolveChoice(
                                                                $choice
                                                            );

                                                            $schemaSet('slot_choice', $choice);
                                                            $schemaSet(
                                                                'slot_type_id',
                                                                $resolved['slot_type_id']
                                                            );
                                                            $schemaSet(
                                                                'slot_quick_name_id',
                                                                $resolved['slot_quick_name_id']
                                                            );

                                                            if (filled($resolved['name'])) {
                                                                $schemaSet(
                                                                    'name',
                                                                    $resolved['name']
                                                                );
                                                            }
                                                        }
                                                    ),
                                            ])
                                                ->label(' ')
                                                ->verticalAlignment(VerticalAlignment::End)
                                                ->alignEnd()
                                                ->extraAttributes([
                                                    'class' => 'orbat-slot-picker-actions',
                                                ])
                                                ->columnSpan([
                                                    'default' => 2,
                                                    'sm' => 1,
                                                ]),
                                        ])
                                        ->extraAttributes([
                                            'class' => 'orbat-slot-row-fields',
                                        ])
                                        ->columnSpanFull(),
                                ])
                                ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                                ->reorderableWithButtons()
                                ->collapsible()
                                ->compact()
                                ->cloneable()
                                ->cloneAction(fn (Action $action): Action => $action
                                    ->tooltip('Copiar slot')
                                    ->modalHeading('Copiar slot')
                                    ->modalDescription('¿Cuántas copias quieres crear?')
                                    ->modalSubmitActionLabel('Copiar')
                                    ->schema([
                                        TextInput::make('copies')
                                            ->label('Número de copias')
                                            ->numeric()
                                            ->integer()
                                            ->minValue(1)
                                            ->maxValue(6)
                                            ->default(1)
                                            ->required(),
                                    ])
                                    ->action(function (
                                        array $arguments,
                                        array $data,
                                        Repeater $component
                                    ): void {
                                        $items = $component->getRawState() ?? [];
                                        $sourceKey = $arguments['item'] ?? null;

                                        if (! isset($items[$sourceKey]) || ! is_array($items[$sourceKey])) {
                                            return;
                                        }

                                        $copies = max(1, min(6, (int) ($data['copies'] ?? 1)));
                                        $source = $items[$sourceKey];
                                        $result = [];

                                        foreach ($items as $key => $item) {
                                            $result[$key] = $item;

                                            if ((string) $key !== (string) $sourceKey) {
                                                continue;
                                            }

                                            for ($index = 0; $index < $copies; $index++) {
                                                // Cada slot y cada fila del repetidor deben tener
                                                // identificadores independientes del original.
                                                $copy = $source;
                                                $copy['slot_key'] = (string) Str::ulid();
                                                $result[(string) Str::uuid()] = $copy;
                                            }
                                        }

                                        $component->rawState($result);
                                        $component->collapsed(false, shouldMakeComponentCollapsible: false);
                                        $component->callAfterStateUpdated();

                                        if ($component->shouldPartiallyRenderAfterActionsCalled()) {
                                            $component->partiallyRender();
                                        }
                                    }))
                                ->default([])
                                ->addActionLabel('Añadir slot')
                                ->columnSpanFull(),
                        ])
                        ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                        ->reorderableWithButtons()
                        // Filament puede recibir claves numéricas antes de guardar
                        // el modal. Su reorder por defecto intercala enteros como
                        // filas; eso provoca un TypeError al volver a renderizar.
                        ->reorderAction(fn (Action $action): Action => $action
                            ->action(function (array $arguments, Repeater $component): void {
                                $items = RadioNetworkOrder::reorderRepeaterItems(
                                    $component->getRawState(),
                                    $arguments['items'] ?? [],
                                );

                                $component->rawState($items);
                                $component->callAfterStateUpdated();

                                if ($component->shouldPartiallyRenderAfterActionsCalled()) {
                                    $component->partiallyRender();
                                }
                            }))
                        ->cloneable()
                        ->collapsible()
                        ->default([])
                        ->addActionLabel('Añadir grupo')
                        ->columnSpanFull(),
                ])
                ->action(function (array $data, Action $action): void {
                    $usedSlotKeys = [];

                    $groups = collect($data['groups'] ?? [])
                        ->map(function (array $group) use (&$usedSlotKeys): array {
                            $slots = collect($group['slots'] ?? [])
                                ->map(function (array $slot) use (&$usedSlotKeys): array {
                                    $slotKey = $slot['slot_key'] ?? null;

                                    if (blank($slotKey) || in_array($slotKey, $usedSlotKeys, true)) {
                                        do {
                                            $slotKey = (string) Str::ulid();
                                        } while (in_array($slotKey, $usedSlotKeys, true));
                                    }

                                    $usedSlotKeys[] = $slotKey;

                                    $resolved = SlotQuickSelection::resolveChoice(
                                        isset($slot['slot_choice']) && is_string($slot['slot_choice'])
                                            ? $slot['slot_choice']
                                            : null
                                    );

                                    $slotTypeId = $resolved['slot_type_id']
                                        ?? (isset($slot['slot_type_id']) ? (int) $slot['slot_type_id'] : null);

                                    $quickNameId = $resolved['slot_quick_name_id']
                                        ?? (isset($slot['slot_quick_name_id']) ? (int) $slot['slot_quick_name_id'] : null);

                                    return [
                                        'slot_key' => $slotKey,
                                        'name' => $slot['name'] ?? ($resolved['name'] ?? ''),
                                        'slot_type_id' => $slotTypeId,
                                        'slot_quick_name_id' => $quickNameId,
                                        'visible' => (bool) ($slot['visible'] ?? true),
                                    ];
                                })
                                ->values()
                                ->all();

                            return [
                                'name' => $group['name'] ?? '',
                                'faction_id' => isset($group['faction_id']) ? (int) $group['faction_id'] : null,
                                'visible' => (bool) ($group['visible'] ?? false),
                                'slots' => $slots,
                            ];
                        })
                        ->values()
                        ->all();

                    $orbat = ['groups' => $groups];
                    $activityType = $this->record->activityType;
                    $requiredSlotCount = OrbatGlobalCommand::count($orbat, $activityType);

                    if (OrbatGlobalCommand::hasRequirement($activityType) && $requiredSlotCount < 1) {
                        Notification::make()
                            ->title('No se ha guardado el ORBAT')
                            ->body(OrbatGlobalCommand::validationMessage($activityType) . ' Tus cambios siguen en el editor.')
                            ->danger()->persistent()->send();
                        $action->halt();
                    }

                    if (
                        OrbatGlobalCommand::hasRequirement($activityType)
                        && $requiredSlotCount > 1
                        && ! (bool) ($data['confirm_multiple_required_slot'] ?? false)
                    ) {
                        Notification::make()
                            ->title('No se ha guardado el ORBAT')
                            ->body(OrbatGlobalCommand::secondSlotQuestion($activityType)
                                . ' Activa esta confirmación para guardar más de uno.')
                            ->danger()->persistent()->send();
                        $action->halt();
                    }

                    $this->record->forceFill([
                        'orbat' => $orbat,
                    ])->save();
                }),

            Action::make('editRadio')
                ->label('Editar radios')
                ->visible(fn (): bool => $this->record->activityType?->usesRadio() ?? true)
                ->extraAttributes([
                    'class' =>
                        'operation-header-action--secondary',
                ])
                ->modalHeading('Editor de radios')
                ->modalSubmitActionLabel('Guardar radios')
                ->modalWidth('7xl')
                ->fillForm(function (): array {
                    $radio = $this->record->radio ?? [];

                    $networks = RadioNetworkOrder::ordered($radio['networks'] ?? []);

                    if (
                        blank($networks)
                        && filled($radio['content'] ?? null)
                    ) {
                        $networks = [
                            [
                                'name' => 'Radio',

                                'radio_model_id' => null,

                                'radio_model_name' => null,

                                'configuration' => [
                                    'channel' => null,
                                    'block' => null,
                                    'frequency' => null,
                                ],

                                'notes' =>
                                    $radio['content'],

                                'visible' => true,
                                'order' => 1,
                            ],
                        ];
                    }

                    return [
                        'networks' => $networks,
                    ];
                })
                ->form([
                    Actions::make([
                        Action::make('loadOrbatRadioNetworks')
                            ->label('Sincronizar con ORBAT')
                            ->icon('heroicon-o-arrow-path')
                            ->action(function (Get $get, Set $set): void {
                                $groupNames = collect(
                                    $this->record->orbat['groups'] ?? []
                                )
                                    ->map(
                                        fn (array $group): string =>
                                            trim((string) ($group['name'] ?? ''))
                                    )
                                    ->filter()
                                    ->unique(
                                        fn (string $name): string =>
                                            mb_strtolower($name)
                                    )
                                    ->values();

                                if ($groupNames->isEmpty()) {
                                    Notification::make()
                                        ->title('El ORBAT no tiene grupos para sincronizar.')
                                        ->warning()
                                        ->send();

                                    return;
                                }

                                if ($groupNames->count() > 99) {
                                    Notification::make()
                                        ->title('No se pueden sincronizar más de 99 grupos.')
                                        ->body('El bloque de radio está limitado al rango 1–99.')
                                        ->warning()
                                        ->send();

                                    return;
                                }

                                $currentNetworks = collect(
                                    RadioNetworkOrder::ordered($get('networks') ?? [])
                                )->values();

                                $currentModelIds = $currentNetworks
                                    ->pluck('radio_model_id')
                                    ->filter()
                                    ->map(fn ($id): int => (int) $id)
                                    ->unique()
                                    ->values();

                                $currentModels = RadioModel::query()
                                    ->whereIn('id', $currentModelIds)
                                    ->get()
                                    ->keyBy('id');

                                $preferredRadioModel = $currentNetworks
                                    ->map(
                                        fn (array $network) =>
                                            $currentModels->get(
                                                (int) ($network['radio_model_id'] ?? 0)
                                            )
                                    )
                                    ->first(
                                        fn (?RadioModel $model): bool =>
                                            (bool) ($model?->channel)
                                            && (bool) ($model?->block)
                                    );

                                $preferredRadioModel ??= RadioModel::query()
                                    ->where('channel', true)
                                    ->where('block', true)
                                    ->orderBy('name')
                                    ->first();

                                if (! $preferredRadioModel) {
                                    Notification::make()
                                        ->title('No hay un modelo de radio con Canal y Bloque habilitados.')
                                        ->body('Configura primero un modelo compatible para poder sincronizar el ORBAT.')
                                        ->warning()
                                        ->send();

                                    return;
                                }

                                $usedNetworkIndexes = [];

                                $syncedNetworks = $groupNames
                                    ->map(function (string $groupName, int $index) use (
                                        $currentNetworks,
                                        $currentModels,
                                        $preferredRadioModel,
                                        &$usedNetworkIndexes,
                                    ): array {
                                        $normalizedGroupName = mb_strtolower($groupName);

                                        $matchingIndex = $currentNetworks
                                            ->keys()
                                            ->first(function (int $networkIndex) use (
                                                $currentNetworks,
                                                $normalizedGroupName,
                                                $usedNetworkIndexes,
                                            ): bool {
                                                if (in_array($networkIndex, $usedNetworkIndexes, true)) {
                                                    return false;
                                                }

                                                return mb_strtolower(
                                                    trim((string) (
                                                        $currentNetworks[$networkIndex]['name'] ?? ''
                                                    ))
                                                ) === $normalizedGroupName;
                                            });

                                        $network = $matchingIndex !== null
                                            ? $currentNetworks[$matchingIndex]
                                            : static::blankRadioNetwork($groupName);

                                        if ($matchingIndex !== null) {
                                            $usedNetworkIndexes[] = $matchingIndex;
                                        }

                                        $currentModel = $currentModels->get(
                                            (int) ($network['radio_model_id'] ?? 0)
                                        );

                                        if (
                                            ! $currentModel
                                            || ! $currentModel->channel
                                            || ! $currentModel->block
                                        ) {
                                            $network['radio_model_id'] = $preferredRadioModel->id;
                                            $network['radio_model_name'] = $preferredRadioModel->name;
                                        }

                                        $network['name'] = $groupName;
                                        $network['configuration'] = array_merge(
                                            $network['configuration'] ?? [],
                                            [
                                                'channel' => 1,
                                                'block' => $index + 1,
                                            ],
                                        );
                                        $network['visible'] = (bool) ($network['visible'] ?? true);

                                        return $network;
                                    });

                                $customNetworks = $currentNetworks
                                    ->reject(
                                        fn (array $network, int $networkIndex): bool =>
                                            in_array($networkIndex, $usedNetworkIndexes, true)
                                    );

                                $set(
                                    'networks',
                                    $syncedNetworks
                                        ->concat($customNetworks)
                                        ->values()
                                        ->all()
                                );

                                Notification::make()
                                    ->title($groupNames->count() . ' radios sincronizadas con el ORBAT.')
                                    ->success()
                                    ->send();
                            }),

                        
                        Action::make('bulkAssignRadioModel')
                            ->label('Asignar modelo a varias')
                            ->icon('heroicon-o-check-circle')
                            ->modalHeading('Asignar modelo de radio')
                            ->modalDescription('Selecciona un modelo y las mallas a las que quieres aplicarlo.')
                            ->modalSubmitActionLabel('Aplicar modelo')
                            ->modalWidth('2xl')
                            ->fillForm(fn (): array => [
                                'radio_model_id' => null,
                                'network_indexes' => [],
                            ])
                            ->schema(function (Get $get): array {
                                $networks = collect($get('networks') ?? [])->values();

                                $options = $networks
                                    ->mapWithKeys(function (array $network, int $index): array {
                                        $name = trim((string) ($network['name'] ?? ''));
                                        $modelName = trim((string) ($network['radio_model_name'] ?? ''));

                                        if ($name === '') {
                                            $name = 'Malla ' . ($index + 1);
                                        }

                                        $label = $modelName !== ''
                                            ? $name . ' — ' . $modelName
                                            : $name;

                                        return [(string) $index => $label];
                                    })
                                    ->all();

                                return [
                                    Select::make('radio_model_id')
                                        ->label('Modelo de radio')
                                        ->options(fn (): array => RadioModel::query()
                                            ->orderBy('name')
                                            ->pluck('name', 'id')
                                            ->all())
                                        ->searchable()
                                        ->preload()
                                        ->required(),

                                    CheckboxList::make('network_indexes')
                                        ->label('Mallas')
                                        ->options($options)
                                        ->bulkToggleable()
                                        ->selectAllAction(
                                            fn (Action $action): Action => $action->label('Seleccionar todas')
                                        )
                                        ->deselectAllAction(
                                            fn (Action $action): Action => $action->label('Deseleccionar todas')
                                        )
                                        ->columns(1)
                                        ->required(),
                                ];
                            })
                            ->action(function (array $data, Get $get, Set $set): void {
                                $radioModelId = isset($data['radio_model_id'])
                                    ? (int) $data['radio_model_id']
                                    : 0;

                                $selectedIndexes = collect($data['network_indexes'] ?? [])
                                    ->map(fn ($index): int => (int) $index)
                                    ->unique()
                                    ->values();

                                if ($radioModelId <= 0 || $selectedIndexes->isEmpty()) {
                                    Notification::make()
                                        ->title('Selecciona un modelo y al menos una malla.')
                                        ->warning()
                                        ->send();

                                    return;
                                }

                                $radioModel = RadioModel::query()->find($radioModelId);

                                if (! $radioModel) {
                                    Notification::make()
                                        ->title('El modelo de radio seleccionado ya no existe.')
                                        ->warning()
                                        ->send();

                                    return;
                                }

                                $networks = collect($get('networks') ?? [])
                                    ->values()
                                    ->map(function (array $network, int $index) use (
                                        $selectedIndexes,
                                        $radioModel,
                                    ): array {
                                        if (! $selectedIndexes->contains($index)) {
                                            return $network;
                                        }

                                        $configuration = $network['configuration'] ?? [];

                                        $network['radio_model_id'] = (int) $radioModel->id;
                                        $network['radio_model_name'] = $radioModel->name;
                                        $network['configuration'] = [
                                            'channel' => $radioModel->channel
                                                ? ($configuration['channel'] ?? null)
                                                : null,
                                            'block' => $radioModel->block
                                                ? ($configuration['block'] ?? null)
                                                : null,
                                            'frequency' => $radioModel->frequency
                                                ? ($configuration['frequency'] ?? null)
                                                : null,
                                        ];

                                        return $network;
                                    })
                                    ->all();

                                $set('networks', $networks);

                                Notification::make()
                                    ->title($selectedIndexes->count() . ' mallas actualizadas.')
                                    ->success()
                                    ->send();
                            }),

                        Action::make('addVehiclesRadioNetwork')
                            ->label('Vehículos')
                            ->action(fn (Get $get, Set $set) => $set(
                                'networks',
                                collect($get('networks') ?? [])
                                    ->push(static::blankRadioNetwork('Vehículos'))
                                    ->values()
                                    ->all()
                            )),

                        Action::make('addGlobalRadioNetwork')
                            ->label('Global')
                            ->action(fn (Get $get, Set $set) => $set(
                                'networks',
                                collect($get('networks') ?? [])
                                    ->push(static::blankRadioNetwork('Global'))
                                    ->values()
                                    ->all()
                            )),
                        Action::make('addAirRadioNetwork')
                            ->label('Aire')
                            ->action(fn (Get $get, Set $set) => $set(
                                'networks',
                                collect($get('networks') ?? [])
                                    ->push(static::blankRadioNetwork('Aire'))
                                    ->values()
                                    ->all()
                            )),    
                    ]),

                    Repeater::make('networks')
                        ->label('Mallas de radio')
                        ->helperText('Usa las flechas para cambiar el orden. Ese orden se guarda y se respeta en la web.')
                        ->schema([
                            TextInput::make('name')
                                ->label('Nombre')
                                ->required()
                                ->maxLength(255)
                                ->columnSpan([
                                    'default' => 12,
                                    'md' => 4,
                                ]),

                            Select::make('radio_model_id')
                                ->label('Modelo de radio')
                                ->options(fn (): array => RadioModel::query()
                                    ->orderBy('name')
                                    ->pluck('name', 'id')
                                    ->all())
                                ->searchable()
                                ->preload()
                                ->live()
                                ->afterStateUpdated(function ($state, Set $set): void {
                                    $radioModel = RadioModel::query()->find($state);

                                    $set('radio_model_name', $radioModel?->name);
                                    $set('configuration.channel', null);
                                    $set('configuration.block', null);
                                    $set('configuration.frequency', null);
                                })
                                ->required()
                                ->columnSpan([
                                    'default' => 12,
                                    'md' => 4,
                                ]),

                            Hidden::make('radio_model_name'),

                            TextInput::make('configuration.channel')
                                ->label('Canal')
                                ->numeric()
                                ->integer()
                                ->minValue(1)
                                ->maxValue(99)
                                ->extraAttributes([
                                    'class' => 'radio-number-field',
                                ])
                                ->columnSpan([
                                    'default' => 6,
                                    'md' => 1,
                                ])
                                ->visible(
                                    fn (Get $get): bool =>
                                        static::radioModelSupports(
                                            $get('radio_model_id'),
                                            'channel'
                                        )
                                ),

                            TextInput::make('configuration.block')
                                ->label('Bloque')
                                ->numeric()
                                ->integer()
                                ->minValue(1)
                                ->maxValue(99)
                                ->extraAttributes([
                                    'class' => 'radio-number-field',
                                ])
                                ->columnSpan([
                                    'default' => 6,
                                    'md' => 1,
                                ])
                                ->visible(
                                    fn (Get $get): bool =>
                                        static::radioModelSupports(
                                            $get('radio_model_id'),
                                            'block'
                                        )
                                ),

                            TextInput::make('configuration.frequency')
                                ->label('Frecuencia')
                                ->numeric()
                                ->step('0.001')
                                ->suffix('MHz')
                                ->columnSpan([
                                    'default' => 12,
                                    'md' => 2,
                                ])
                                ->visible(
                                    fn (Get $get): bool =>
                                        static::radioModelSupports(
                                            $get('radio_model_id'),
                                            'frequency'
                                        )
                                ),

                            Textarea::make('notes')
                                ->label('Notas')
                                ->rows(1)
                                ->columnSpan([
                                    'default' => 12,
                                    'md' => 10,
                                ]),

                            Toggle::make('visible')
                                ->label('Visible')
                                ->inline(false)
                                ->default(true)
                                ->columnSpan([
                                    'default' => 12,
                                    'md' => 2,
                                ]),
                        ])
                        ->columns(12)
                        ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                        ->reorderableWithButtons()
                        // Filament puede recibir claves numéricas antes de guardar
                        // el modal. Su reorder por defecto intercala enteros como
                        // filas; eso provoca un TypeError al volver a renderizar.
                        ->reorderAction(fn (Action $action): Action => $action
                            ->action(function (array $arguments, Repeater $component): void {
                                $items = RadioNetworkOrder::reorderRepeaterItems(
                                    $component->getRawState(),
                                    $arguments['items'] ?? [],
                                );

                                $component->rawState($items);
                                $component->callAfterStateUpdated();

                                if ($component->shouldPartiallyRenderAfterActionsCalled()) {
                                    $component->partiallyRender();
                                }
                            }))
                        ->collapsible()
                        ->cloneable()
                        ->default([])
                        ->addActionLabel('Añadir malla')
                        ->columnSpanFull(),
                ])
                ->action(function (array $data): void {
                    $submittedNetworks = collect(
                        $data['networks'] ?? []
                    );

                    $radioModels = RadioModel::query()
                        ->whereIn(
                            'id',
                            $submittedNetworks
                                ->pluck('radio_model_id')
                                ->filter()
                                ->map(fn ($id): int => (int) $id)
                                ->unique()
                                ->values()
                        )
                        ->get()
                        ->keyBy('id');

                    $networks = RadioNetworkOrder::forStorage(
                        $submittedNetworks
                        ->map(function (
                            array $network
                        ) use ($radioModels): array {
                            $radioModel = isset($network['radio_model_id'])
                                ? $radioModels->get((int) $network['radio_model_id'])
                                : null;

                            return [
                                'name' =>
                                    $network['name']
                                    ?? '',

                                'radio_model_id' =>
                                    isset(
                                        $network[
                                            'radio_model_id'
                                        ]
                                    )
                                        ? (int) $network[
                                            'radio_model_id'
                                        ]
                                        : null,

                                'radio_model_name' =>
                                    $radioModel?->name
                                    ?? $network[
                                        'radio_model_name'
                                    ]
                                    ?? null,

                                'configuration' => [
                                    'channel' =>
                                        filled(
                                            $network[
                                                'configuration'
                                            ]['channel']
                                            ?? null
                                        )
                                            ? (int) $network[
                                                'configuration'
                                            ]['channel']
                                            : null,

                                    'block' =>
                                        filled(
                                            $network[
                                                'configuration'
                                            ]['block']
                                            ?? null
                                        )
                                            ? (int) $network[
                                                'configuration'
                                            ]['block']
                                            : null,

                                    'frequency' =>
                                        filled(
                                            $network[
                                                'configuration'
                                            ]['frequency']
                                            ?? null
                                        )
                                            ? (float) $network[
                                                'configuration'
                                            ]['frequency']
                                            : null,
                                ],

                                'notes' =>
                                    $network['notes']
                                    ?? null,

                                'visible' =>
                                    (bool) (
                                        $network['visible']
                                        ?? true
                                    ),
                            ];
                        })
                        ->values()
                        ->all()
                    );

                    $this->record->forceFill([
                        'radio' => [
                            'networks' => $networks,
                        ],
                    ])->save();

                    $this->record->refresh();

                    Notification::make()
                        ->title('Radios actualizadas')
                        ->success()
                        ->send();
                }),  

            Action::make('editAddons')
                ->label('Editar addons')
                ->visible(fn (): bool => ($this->record->activityType?->usesAddons() ?? true)
                    && ! ($this->record->platform?->isReforger() ?? false))
                ->extraAttributes([
                    'class' =>
                        'operation-header-action--secondary',
                ])
                ->modalHeading('Editor de addons')
                ->modalDescription(function (): ?string {
                    if (! $this->record->campaign?->persistent) { return null; }
                    $source = \App\Services\MissionControl\CampaignLaunchConfiguration::source($this->record);
                    return $source->is($this->record)
                        ? 'Esta es la actividad fuente de la campaña.'
                        : 'Edita «'.$source->name.'» para cambiar los addons de lanzamiento. Esta actividad conserva su selección histórica.';
                })
                ->modalSubmitActionLabel('Guardar addons')
                ->modalWidth('3xl')
                ->fillForm(fn (): array => [
                    'addon_ids' => ActivityAddons::activeIds($this->record->fresh()),
                    'addon_preset_id' => null,
                    'addons_text' => '',
                ])
                ->form([
                    Placeholder::make('remembered_addons')
                        ->hiddenLabel()
                        ->content(fn (): HtmlString => ActivityAddonMemory::notice($this->record->fresh()))
                        ->visible(fn (): bool => ActivityAddonMemory::remembered($this->record->fresh()) !== [])
                        ->columnSpanFull(),

                    Actions::make([
                        Action::make('forgetRememberedAddons')
                            ->label('Olvidar addons')
                            ->color('danger')
                            ->visible(fn (): bool => ActivityAddonMemory::remembered($this->record->fresh()) !== [])
                            ->requiresConfirmation()
                            ->modalHeading('Olvidar addons de esta actividad')
                            ->modalDescription('Se quitarán todos los addons recordados de esta actividad, incluso los ya reactivados. No volverán a seleccionarse automáticamente.')
                            ->action(function (Get $get, Set $set): void {
                                $forgotten = DB::transaction(function (): array {
                                    $activity = $this->record->newQuery()->lockForUpdate()->findOrFail($this->record->id);
                                    $ids = ActivityAddonMemory::remembered($activity);
                                    if ($ids !== []) {
                                        $activity->forceFill(['addons' => ActivityAddonMemory::forgetData($activity)])->save();
                                    }
                                    return $ids;
                                });
                                $this->record->refresh();
                                $set('addon_ids', array_values(array_diff(
                                    ActivityAddonMemory::normalize((array) $get('addon_ids')), $forgotten
                                )));
                                Notification::make()->title('Addons olvidados')->success()->send();
                            }),
                    ])->columnSpanFull(),

                    Select::make('addon_preset_id')
                        ->label('Preset de addons')
                        ->options(fn (): array => AddonPreset::query()
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->searchable()
                        ->preload()
                        ->dehydrated(false),

                    Textarea::make('addons_text')
                        ->label('Listado de addons')
                        ->helperText('Pega un nombre de addon por línea para añadirlo a la selección.')
                        ->rows(3)
                        ->dehydrated(false)
                        ->columnSpanFull(),

                    Actions::make([
                        Action::make('applyAddonPreset')
                            ->label('Aplicar preset')
                            ->action(function (Get $get, Set $set): void {
                                $presetId = $get('addon_preset_id');

                                if (blank($presetId)) {
                                    return;
                                }

                                $preset = AddonPreset::query()->find($presetId);

                                $presetAddonIds = $preset
                                    ? $preset->addons()
                                        ->where('active', true)
                                        ->pluck('addons.id')
                                        ->map(fn (int $id): string => (string) $id)
                                        ->all()
                                    : [];

                                $set('addon_ids', collect($get('addon_ids') ?? [])
                                    ->merge($presetAddonIds)
                                    ->unique()
                                    ->values()
                                    ->all());
                            }),

                        Action::make('selectMandatoryAddons')
                            ->label('Seleccionar obligatorios')
                            ->action(function (Get $get, Set $set): void {
                                $mandatoryAddonIds = Addon::query()
                                    ->where('active', true)
                                    ->where('mandatory', true)
                                    ->pluck('id')
                                    ->map(fn (int $id): string => (string) $id)
                                    ->all();

                                $set('addon_ids', collect($get('addon_ids') ?? [])
                                    ->merge($mandatoryAddonIds)
                                    ->unique()
                                    ->values()
                                    ->all());
                            }),

                        Action::make('importAddonsHtml')
                            ->label('Importar texto')
                            ->action(function (Get $get, Set $set): void {
                                $addonNames = static::extractAddonNamesFromText($get('addons_text'));

                                if (blank($addonNames)) {
                                    Notification::make()
                                        ->title('No se han encontrado addons en el listado.')
                                        ->warning()
                                        ->send();

                                    return;
                                }

                                $addonIds = Addon::query()
                                    ->where('active', true)
                                    ->whereIn('name', $addonNames)
                                    ->pluck('id')
                                    ->all();

                                // De momento no creamos automáticamente addons que no existan.
                                // Si más adelante queremos recuperarlo, esta era la lógica:
                                // $addonIds = collect($addonNames)
                                //     ->map(fn (string $name): int => Addon::query()
                                //         ->firstOrCreate(['name' => $name], [
                                //             'description' => null,
                                //             'mandatory' => false,
                                //         ])
                                //         ->id)
                                //     ->all();

                                $set('addon_ids', collect($get('addon_ids') ?? [])
                                    ->merge($addonIds)
                                    ->map(fn ($addonId): string => (string) $addonId)
                                    ->unique()
                                    ->values()
                                    ->all());

                                Notification::make()
                                    ->title(count($addonIds) . ' addons importados.')
                                    ->success()
                                    ->send();
                            }),

                        Action::make('exportAddonsText')
                            ->label('Exportar addons')
                            ->action(function (Get $get, Set $set): void {
                                $ids = collect($get('addon_ids') ?? [])
                                    ->map(fn ($id): int => (int) $id)->filter()->unique()->values()->all();
                                $text = Addon::query()->where('active', true)->whereIn('id', $ids)
                                    ->orderBy('name')->pluck('name')->implode("\n");

                                if ($text === '') {
                                    Notification::make()->title('No hay addons seleccionados.')->warning()->send();
                                    return;
                                }

                                $set('addons_text', $text);
                                $encoded = \Illuminate\Support\Js::from($text)->toHtml();
                                $this->js(<<<JS
                                    (async () => {
                                        try {
                                            await navigator.clipboard.writeText($encoded);
                                            new FilamentNotification().title('Listado de addons copiado.').success().send();
                                        } catch (error) {
                                            new FilamentNotification().title('No se pudo copiar automáticamente.').body('Copia el texto del campo Listado de addons.').warning().send();
                                        }
                                    })()
                                    JS);
                            }),

                        Action::make('downloadAddonsHtml')
                            ->label('Descargar preset para otros clanes')
                            ->action(function (Get $get) {
                                $addonIds = collect($get('addon_ids') ?? [])
                                    ->map(fn ($addonId): int => (int) $addonId)
                                    ->filter()
                                    ->values()
                                    ->all();

                                $filename = Str::slug($this->record->name ?: 'operacion') . '-addons.html';

                                return response()->streamDownload(
                                    fn () => print static::buildAddonsHtml($addonIds),
                                    $filename,
                                    ['Content-Type' => 'text/html; charset=UTF-8']
                                );
                            }),

                        
                    ]),

                    CheckboxList::make('addon_ids')
                        ->label('Addons')
                        ->options(fn (): array => Addon::query()
                            ->where('active', true)
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->descriptions(fn (): array => Addon::query()
                            ->where('active', true)
                            ->orderBy('name')
                            ->get()
                            ->mapWithKeys(fn (Addon $addon): array => [
                                $addon->id => trim(($addon->mandatory ? 'Obligatorio. ' : 'Opcional. ') ),
                            ])
                            ->all())
                        ->bulkToggleable()
                        ->searchable()
                        ->columns(2)
                        ->columnSpanFull(),
                ])
                ->action(function (array $data): void {
                    DB::transaction(function () use ($data): void {
                        $activity = $this->record->newQuery()->lockForUpdate()->findOrFail($this->record->id);
                        $activity->forceFill([
                            'addons' => ActivityAddonMemory::selectionData($activity, (array) ($data['addon_ids'] ?? [])),
                        ])->save();
                    });
                    $this->record->refresh();
                    Notification::make()->title('Addons guardados')->success()->send();

                }),



            Action::make('duplicateOperation')
                ->label('Duplicar')
                ->visible(
                    fn (): bool => ActivityTypeAccess::can(
                        auth()->user(),
                        'activities',
                        'create',
                        $this->record->activity_type_id,
                    )
                )
                ->extraAttributes([
                    'class' =>
                        'operation-header-action--primary',
                ])
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('Duplicar actividad')
                ->modalDescription('Se creará una copia de la actividad actual sin duplicar sus eventos.')
                ->action(function (): void {
                    abort_unless(
                        ActivityTypeAccess::can(
                            auth()->user(),
                            'activities',
                            'create',
                            $this->record->activity_type_id,
                        ),
                        403
                    );

                    $duplicate = $this->record->replicate();
                    if (! PersistentCampaignPbo::campaignKey($this->record->campaign_id)) {
                        // Outside persistent campaigns, each activity retains an individual PBO.
                        $duplicate->pbo_key = null;
                        $duplicate->pbo_path = null;
                        $duplicate->pbo = null;
                        $duplicate->pbo_size_bytes = null;
                        $duplicate->pbo_uploaded_by = null;
                        $duplicate->pbo_uploaded_at = null;
                    }

                    $duplicate->name = trim($this->record->name . ' (copia)');
                    $duplicate->orbat = static::regenerateOrbatSlotKeys($this->record->orbat ?? []);
                    $duplicate->save();
                    // Assign individual identity after receiving the duplicate's database ID.
                    if (! PersistentCampaignPbo::campaignKey($duplicate->campaign_id)) {
                        $duplicate->forceFill(['pbo_key' => 'activity:' . $duplicate->id])->save();
                    }

                    $enemyFactions = $this->record
                        ->enemyFactions()
                        ->orderBy('name')
                        ->get([
                            'factions.id',
                            'factions.name',
                        ]);

                    $enemyFactionIds = $enemyFactions
                        ->pluck('id')
                        ->all();

                    $duplicate
                        ->enemyFactions()
                        ->sync($enemyFactionIds);


                    /*
                    |--------------------------------------------------------------------------
                    | Auditoría de la duplicación
                    |--------------------------------------------------------------------------
                    |
                    | El modelo Activity ya registra su creación mediante Auditable.
                    | Aquí registramos específicamente:
                    |
                    | - de qué actividad procede;
                    | - las facciones enemigas copiadas;
                    | - la modificación de activity_enemy_faction.
                    |
                    */

                    app(AuditLogger::class)
                        ->change(
                            subject: $duplicate,

                            event: 'activity_duplicated',

                            old: [],

                            new: [
                                'source_activity_id' =>
                                    $this->record->getKey(),

                                'source_activity_name' =>
                                    $this->record->name,

                                'enemy_factions' =>
                                    $enemyFactions
                                        ->map(
                                            fn (Faction $faction): array => [
                                                'id' => $faction->id,
                                                'name' => $faction->name,
                                            ]
                                        )
                                        ->values()
                                        ->all(),
                            ],

                            properties: [
                                'action' => 'duplicate',

                                'source_activity_id' =>
                                    $this->record->getKey(),

                                'relation' =>
                                    'enemyFactions',

                                'table' =>
                                    'activity_enemy_faction',
                            ],
                        );

                    Notification::make()
                        ->title('Actividad duplicada.')
                        ->success()
                        ->send();

                    $this->redirect(ActivityResource::getUrl('edit', ['record' => $duplicate]));
                }),
        ];
    }

    protected static function regenerateOrbatSlotKeys(array $orbat): array
    {
        $orbat['groups'] = collect($orbat['groups'] ?? [])
            ->map(function (array $group): array {
                $group['slots'] = collect($group['slots'] ?? [])
                    ->map(function (array $slot): array {
                        $slot['slot_key'] = (string) Str::ulid();

                        return $slot;
                    })
                    ->values()
                    ->all();

                return $group;
            })
            ->values()
            ->all();

        return $orbat;
    }

    protected static function buildAddonsHtml(array $addonIds): string
    {
        return ActivityAddonsHtml::fromIds($addonIds);
    }

    protected static function extractAddonNamesFromText(?string $text): array
    {
        if (blank($text)) {
            return [];
        }

        return collect(preg_split('/\R/', $text))
            ->map(fn (string $name): string => trim($name))
            ->filter()
            ->unique(fn (string $name): string => mb_strtolower($name))
            ->values()
            ->all();
    }

    protected static function radioModelSupports(
        mixed $radioModelId,
        string $capability
    ): bool {
        if (
            blank($radioModelId)
            || ! in_array($capability, ['channel', 'block', 'frequency'], true)
        ) {
            return false;
        }

        $radioModelId = (int) $radioModelId;

        if (! array_key_exists($radioModelId, static::$radioModelCapabilitiesCache)) {
            $radioModel = RadioModel::query()
                ->select(['id', 'channel', 'block', 'frequency'])
                ->find($radioModelId);

            static::$radioModelCapabilitiesCache[$radioModelId] = [
                'channel' => (bool) ($radioModel?->channel),
                'block' => (bool) ($radioModel?->block),
                'frequency' => (bool) ($radioModel?->frequency),
            ];
        }

        return static::$radioModelCapabilitiesCache[$radioModelId][$capability];
    }

    protected static function blankRadioNetwork(string $name): array
    {
        return [
            'name' => $name,
            'radio_model_id' => null,
            'radio_model_name' => null,
            'configuration' => [
                'channel' => null,
                'block' => null,
                'frequency' => null,
            ],
            'notes' => null,
            'visible' => true,
        ];
    }
    private static function slotTypeOptionLabel(
        SlotType $slotType
    ): string {

        $name =
            e($slotType->name);

        $description =
            trim(
                strip_tags(
                    (string) $slotType->description
                )
            );

        $description =
            filled($description)
                ? e(
                    \Illuminate\Support\Str::limit(
                        $description,
                        105
                    )
                )
                : 'Sin descripción.';

        return <<<HTML
            <div class="slot-type-select-option">
                <div class="slot-type-select-option__name">
                    {$name}
                </div>

                <div class="slot-type-select-option__description">
                    {$description}
                </div>
            </div>
        HTML;
    }
}
