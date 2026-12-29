<?php

namespace App\Filament\Resources\Activities\Schemas;

use App\Models\GameMap;
use App\Models\Platform;
use App\Models\ActivityType;
use App\Support\ActivityPbo;
use App\Rules\PboFilenameRule;
use App\Models\Activity;
use Filament\Forms\Components\Placeholder;
use Illuminate\Support\HtmlString;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use App\Support\ActivityTypeAccess;
use App\Support\ActivityEditorSelection;
use App\Support\ActivityTypeConfiguration;
use App\Support\FactionOptionLabel;
use App\Models\Metopa;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Actions;
use Filament\Notifications\Notification;
use App\Services\ActivityPboExportService;
use App\Services\PersistentCampaignPbo;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Country;
use App\Models\Faction;
use App\Models\Army;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;

class ActivityForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([

                TextInput::make('name')
                    ->label('Nombre')
                    ->required(),

                Select::make('activity_type_id')
                    ->label('Tipo de actividad')
                    ->options(
                        function ($record): array {
                            $action = $record ? 'update' : 'create';
                            $allowedTypeIds =
                                ActivityTypeAccess::allowedTypeIds(
                                    auth()->user(),
                                    'activities',
                                    $action,
                                );

                            return ActivityType::query()
                                ->whereIn('id', $allowedTypeIds)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all();
                        }
                    )
                    ->searchable()
                    ->preload()
                    ->live()
                    ->afterStateUpdated(
                        function ($state, Set $set): void {
                            $type = ActivityTypeConfiguration::find($state);

                            if (! $type) {
                                return;
                            }

                            if (! $type->supportsRespawn()) {
                                $set('respawn', false);
                            }

                            if (! $type->supportsJip()) {
                                $set('jip', false);
                            }

                            if (! $type->usesEnemyFactions()) {
                                $set('enemyFactions', []);
                            }

                            if (! $type->awardsMetopa()) {
                                $set('metopa_id', null);
                            }
                        }
                    )
                    ->required(),

                Select::make('activity_status_id')
                    ->label('Estado')
                    ->relationship('activityStatus', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),

                Select::make('campaign_id')
                    ->label('Campaña')
                    ->relationship('campaign', 'name')
                    ->searchable()
                    ->preload()
                    ->visible(fn (Get $get): bool => ActivityTypeConfiguration::find($get('activity_type_id'))?->usesCampaign() ?? false)
                    ->nullable()
                    ->live()
                    ->afterStateUpdated(function ($state, Set $set, ?Activity $record): void {
                        $source = PersistentCampaignPbo::source($state ? (int) $state : null, $record?->id);
                        $set('pbo_resolution', null);
                        $set('pbo_resolution_risk', false);
                        // Do not discard an independently uploaded PBO when both files exist.
                        if ($record && PersistentCampaignPbo::hasLinkConflict($record, $state ? (int) $state : null)) {
                            $set('pbo_path', $record->pbo_path);
                        } elseif ($source) {
                            $set('pbo_path', $source->pbo_path);
                        } elseif ($record && str_starts_with((string) $record->pbo_key, 'campaign:')) {
                            $set('pbo_path', null);
                        }
                    }),

                Select::make('platform_id')
                    ->label('Plataforma')
                    ->relationship('platform', 'name')
                    ->searchable()
                    ->preload()
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('map_id', null))
                    ->required(),

                Select::make('days')
                ->label('Días')
                ->relationship('days', 'name')
                ->multiple()
                ->searchable()
                ->preload()
                ->helperText(
                    'Déjalo vacío si puede jugarse cualquier día.'
                )
                ->visible(fn (Get $get): bool => ActivityTypeConfiguration::find($get('activity_type_id'))?->usesDays() ?? false),
                
                FileUpload::make('image')
                    ->label('Imagen')
                    ->disk('public')
                    ->directory('activities')
                    ->visibility('public')
                    ->image()
                    ->visible(fn (Get $get): bool => ActivityTypeConfiguration::find($get('activity_type_id'))?->usesImage() ?? false),
                

                Section::make('Opciones')
                    ->inlineLabel(false)
                    ->columns(3)
                    ->visible(
                        function (Get $get): bool {
                            $type = ActivityTypeConfiguration::find(
                                $get('activity_type_id')
                            );

                            return $type !== null
                                && (
                                    ActivityPbo::appliesTo($get('activity_type_id'), $get('platform_id'))
                                    || $type->supportsRespawn()
                                    || $type->supportsJip()
                                );
                        }
                    )
                    ->schema([
                        Toggle::make('odin_enabled')
                            ->inline(false)
                            ->label('ODIN')
                            ->default(false)
                            ->live()
                            ->visible(fn (Get $get): bool => ActivityPbo::appliesTo($get('activity_type_id'), $get('platform_id'))),
                        Toggle::make('respawn')
                            ->inline(false)
                            ->label('Respawn')
                            ->visible(
                                fn (Get $get): bool =>
                                    ActivityTypeConfiguration::find($get('activity_type_id'))?->supportsRespawn()
                                    ?? false
                            ),
                        Toggle::make('jip')
                            ->inline(false)
                            ->label('JIP')
                            ->visible(
                                fn (Get $get): bool =>
                                    ActivityTypeConfiguration::find($get('activity_type_id'))?->supportsJip()
                                    ?? false
                            ),
                    ]),
                // Toggle::make('respawn')
                //     ->label('Respawn')
                //     ->required(),
                // Toggle::make('jip')
                //     ->label('JIP')
                //     ->required(),

                Select::make('map_id')
                    ->label('Mapa')
                    ->options(fn (Get $get): array => GameMap::query()
                        ->where('platform_id', $get('platform_id'))
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->preload()
                    ->disabled(fn (Get $get): bool => blank($get('platform_id')))
                    ->visible(fn (Get $get): bool => ActivityTypeConfiguration::find($get('activity_type_id'))?->usesMap() ?? false)
                    ->nullable(),

                Select::make('period_id')
                    ->label('Periodo')
                    ->relationship('period', 'name')
                    ->searchable()
                    ->preload()
                    ->visible(fn (Get $get): bool => ActivityTypeConfiguration::find($get('activity_type_id'))?->usesPeriod() ?? false)
                    ->nullable(),

                Hidden::make('enemy_faction_country_filter')
                    ->dehydrated(false),

                Hidden::make('enemy_faction_army_filter')
                    ->dehydrated(false),

                Select::make('enemyFactions')
                    ->label('Facciones enemigas')

                    /*
                    |--------------------------------------------------------------------------
                    | Relación que realmente se guarda
                    |--------------------------------------------------------------------------
                    */

                    ->relationship(
                        'enemyFactions',
                        'name'
                    )

                    /*
                    |--------------------------------------------------------------------------
                    | Opciones filtradas
                    |--------------------------------------------------------------------------
                    */

                    ->options(
                        function (Get $get): array {

                            $countryId =
                                $get(
                                    'enemy_faction_country_filter'
                                );

                            $armyId =
                                $get(
                                    'enemy_faction_army_filter'
                                );

                            $selectedIds =
                                collect(
                                    $get('enemyFactions')
                                    ?? []
                                )
                                    ->filter()
                                    ->map(
                                        fn ($id): int =>
                                            (int) $id
                                    )
                                    ->values()
                                    ->all();

                            $query =
                                Faction::query();


                            /*
                            |--------------------------------------------------------------------------
                            | Aplicar filtros
                            |--------------------------------------------------------------------------
                            */

                            if (
                                filled($countryId)
                                || filled($armyId)
                            ) {
                                $query->where(
                                    function ($query) use (
                                        $countryId,
                                        $armyId,
                                        $selectedIds
                                    ): void {

                                        $query->where(
                                            function ($query) use (
                                                $countryId,
                                                $armyId
                                            ): void {

                                                /*
                                                * País:
                                                *
                                                * Faction
                                                *    ↓
                                                * Army
                                                *    ↓
                                                * Country
                                                */

                                                if (filled($countryId)) {
                                                    $query->whereHas(
                                                        'army',
                                                        fn ($armyQuery) =>
                                                            $armyQuery->where(
                                                                'country_id',
                                                                $countryId
                                                            )
                                                    );
                                                }


                                                /*
                                                * Ejército.
                                                */

                                                if (filled($armyId)) {
                                                    $query->where(
                                                        'army_id',
                                                        $armyId
                                                    );
                                                }
                                            }
                                        );


                                        /*
                                        * Conservamos las facciones
                                        * que ya estaban seleccionadas,
                                        * aunque cambies el filtro.
                                        */

                                        if ($selectedIds !== []) {
                                            $query->orWhereIn(
                                                'factions.id',
                                                $selectedIds
                                            );
                                        }
                                    }
                                );
                            }

                            return $query
                                ->with([
                                    'side',
                                    'army.country',
                                ])
                                ->orderBy('name')
                                ->get()
                                ->mapWithKeys(
                                    fn (Faction $faction): array => [
                                        $faction->id =>
                                            FactionOptionLabel::make(
                                                $faction
                                            ),
                                    ]
                                )
                                ->all();
                        }
                    )
                    ->allowHtml()

                    /*
                    |--------------------------------------------------------------------------
                    | Botón de filtro
                    |--------------------------------------------------------------------------
                    */

                    ->suffixAction(
                        Action::make(
                            'filterEnemyFactions'
                        )
                            ->label(
                                'Filtrar facciones'
                            )
                            ->icon(
                                'heroicon-o-funnel'
                            )
                            ->iconButton()
                            ->tooltip(
                                'Filtrar por país o ejército'
                            )
                            ->color(
                                function (
                                    Get $schemaGet
                                ): string {
                                    return (
                                        filled(
                                            $schemaGet(
                                                'enemy_faction_country_filter'
                                            )
                                        )
                                        || filled(
                                            $schemaGet(
                                                'enemy_faction_army_filter'
                                            )
                                        )                                  
                                    )
                                        ? 'primary'
                                        : 'gray';
                                }
                            )

                            /*
                            |--------------------------------------------------------------------------
                            | Valores actuales al abrir
                            |--------------------------------------------------------------------------
                            */

                            ->fillForm(
                                function (
                                    Get $schemaGet
                                ): array {
                                    return [
                                        'country_id' =>
                                            $schemaGet(
                                                'enemy_faction_country_filter'
                                            ),

                                        'army_id' =>
                                            $schemaGet(
                                                'enemy_faction_army_filter'
                                            ),
                                    ];
                                }
                            )

                            /*
                            |--------------------------------------------------------------------------
                            | Formulario del embudo
                            |--------------------------------------------------------------------------
                            */

                            ->schema([

                                Select::make(
                                    'country_id'
                                )
                                    ->label('País')
                                    ->options(
                                        fn (): array =>
                                            Country::query()
                                                ->orderBy('name')
                                                ->pluck(
                                                    'name',
                                                    'id'
                                                )
                                                ->all()
                                    )
                                    ->searchable()
                                    ->preload()
                                    ->placeholder(
                                        'Todos los países'
                                    )
                                    ->live()
                                    ->afterStateUpdated(
                                        fn (Set $set) =>
                                            $set('army_id', null)
                                    ),

                                Select::make(
                                    'army_id'
                                )
                                    ->label('Ejército')
                                    ->options(
                                        function (Get $get): array {
                                            $query =
                                                Army::query()
                                                    ->orderBy('name');

                                            if (
                                                filled(
                                                    $get('country_id')
                                                )
                                            ) {
                                                $query->where(
                                                    'country_id',
                                                    $get('country_id')
                                                );
                                            }

                                            return $query
                                                ->pluck(
                                                    'name',
                                                    'id'
                                                )
                                                ->all();
                                        }
                                    )
                                    ->searchable()
                                    ->preload()
                                    ->placeholder(
                                        'Todos los ejércitos'
                                    ),
                            ])

                            ->modalHeading(
                                'Filtrar facciones'
                            )
                            ->modalDescription(
                                'Puedes filtrar por país, por ejército o por ambos.'
                            )
                            ->modalSubmitActionLabel(
                                'Aplicar filtros'
                            )
                            ->modalWidth('md')

                            /*
                            |--------------------------------------------------------------------------
                            | Aplicar
                            |--------------------------------------------------------------------------
                            */

                            ->action(
                                function (
                                    array $data,
                                    Set $schemaSet
                                ): void {

                                    $schemaSet(
                                        'enemy_faction_country_filter',
                                        $data['country_id']
                                        ?? null
                                    );

                                    $schemaSet(
                                        'enemy_faction_army_filter',
                                        $data['army_id']
                                        ?? null
                                    );
                                }
                            )
                    )

                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->visible(
                        fn (Get $get): bool =>
                            ActivityTypeConfiguration::find($get('activity_type_id'))?->usesEnemyFactions()
                            ?? false
                    )
                    ->nullable(),

                Select::make('metopa_id')
                    ->label('Metopa del curso')
                    ->options(
                        fn (): array => Metopa::query()
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all()
                    )
                    ->searchable()
                    ->preload()
                    ->visible(
                        fn (Get $get): bool =>
                            ActivityTypeConfiguration::find($get('activity_type_id'))?->awardsMetopa()
                            ?? false
                    )
                    ->helperText('Se propondrá automáticamente al finalizar un evento de esta actividad.')
                    ->nullable(),

                Select::make('editor_choice')
                    ->label('Editor')
                    ->options(
                        fn (): array =>
                            ActivityEditorSelection::options()
                    )
                    ->searchable()
                    ->preload()
                    ->nullable()
                    ->visible(fn (Get $get): bool => ActivityTypeConfiguration::find($get('activity_type_id'))?->usesEditor() ?? false)
                    ->helperText(
                        'Puedes seleccionar un miembro SQA o un aliado. ' .
                        'Si el editor es un aliado, sus eventos serán multiclán.'
                    ),

                Select::make('day_or_night')
                    ->label('Día o noche')
                    ->options([
                        'day' => 'Día',
                        'night' => 'Noche',
                        'both' => 'Ambos',
                    ])
                    ->visible(fn (Get $get): bool => ActivityTypeConfiguration::find($get('activity_type_id'))?->usesDayOrNight() ?? false),
                Section::make('PBO de la misión')
                    ->description('Archivo de misión (opcional).')
                    ->visible(fn (Get $get): bool => ActivityPbo::appliesTo($get('activity_type_id'), $get('platform_id')))
                    ->columnSpanFull()
                    ->schema([
                        FileUpload::make('pbo_path')
                            ->hidden(fn (Get $get): bool => (bool) PersistentCampaignPbo::campaignKey($get('campaign_id')))
                            ->label('Subir o sustituir PBO')
                            ->disk('local')
                            ->directory('activity-pbos')
                            ->visibility('private')
                            ->storeFileNamesIn('pbo')
                            ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file): string => ActivityPbo::storageFilename($file))
                            ->saveUploadedFileUsing(static function (\Filament\Forms\Components\BaseFileUpload $component, TemporaryUploadedFile $file, \Livewire\Component $livewire): ?string {
                                $path = $component->saveUploadedFile($file);
                                if (is_string($path) && ActivityPbo::isOwnStoredPath($path) && $component->getDisk()->exists($path)) {
                                    // Bind to the page only on this trusted server-side storage callback.
                                    (function () use ($path, $file): void {
                                        $this->rememberStoredPbo($path, $file->getFilename());
                                    })->call($livewire);
                                    app(\App\Services\FileAuditService::class)->uploaded(
                                        $file->getClientOriginalName(), $component->getDiskName(), $path,
                                        $component->getRecord()?->exists ? $component->getRecord() : null, $component->getName(),
                                    );
                                }
                                return $path;
                            })
                            ->preventFilePathTampering(true, function (string $file, Get $get, ?Activity $record, \Livewire\Component $livewire): bool {
                                if ($livewire->isPendingPboPath($file)) { return true; }
                                $campaignId = (int) $get('campaign_id');
                                $source = PersistentCampaignPbo::source($campaignId, $record?->id);
                                return $source !== null && $source->pbo_path === $file
                                    && ActivityPbo::isOwnStoredPath($file)
                                    && \Illuminate\Support\Facades\Storage::disk('local')->exists($file);
                            })
                            ->previewable(false)
                            ->downloadable()
                            ->maxSize(ActivityPbo::MAX_SIZE_KB)
                            ->rule(new PboFilenameRule())
                            ->live()
                            ->afterStateUpdated(function (mixed $state, \Livewire\Component $livewire, ?Activity $record): void {
                                // FileUpload may expose a single file or its keyed raw state.
                                $files = is_array($state) ? array_values($state) : [$state];
                                foreach ($files as $file) {
                                    if ($file instanceof TemporaryUploadedFile) {
                                        $livewire->checkPboReplacement($file->getClientOriginalName());
                                        return;
                                    }
                                }
                                if ($record?->pbo_path && blank(array_filter($files))) {
                                    $livewire->notifyPboRemoved();
                                }
                            }),
                        Radio::make('pbo_resolution')
                            ->label('Hay dos PBO: ¿cuál quieres conservar?')
                            ->helperText('Es obligatorio elegir antes de guardar. Ninguno se sustituirá automáticamente. El archivo descartado se conserva en almacenamiento privado por seguridad.')
                            ->visible(fn (Get $get, ?Activity $record): bool => PersistentCampaignPbo::hasLinkConflict($record, $get('campaign_id') ? (int) $get('campaign_id') : null))
                            ->required(fn (Get $get, ?Activity $record): bool => PersistentCampaignPbo::hasLinkConflict($record, $get('campaign_id') ? (int) $get('campaign_id') : null))
                            ->options(function (Get $get, ?Activity $record): array {
                                $campaign = \App\Models\Campaign::find((int) $get('campaign_id'));
                                if (! $record || ! $campaign) { return []; }
                                return [
                                    'campaign' => 'Conservar el PBO de la campaña · ' . PersistentCampaignPbo::fileLabel($campaign),
                                    'activity' => 'Adoptar el PBO de la actividad · ' . PersistentCampaignPbo::fileLabel($record),
                                ];
                            })
                            ->live(),
                        Checkbox::make('pbo_resolution_risk')
                            ->label('Entiendo que cambiar el nombre del PBO compartido puede iniciar ALiVE desde cero; he comprobado el progreso y deseo continuar.')
                            ->default(false)
                            ->visible(function (Get $get, ?Activity $record): bool {
                                if (! PersistentCampaignPbo::hasLinkConflict($record, $get('campaign_id') ? (int) $get('campaign_id') : null)
                                    || $get('pbo_resolution') !== 'activity') { return false; }
                                $campaign = \App\Models\Campaign::find((int) $get('campaign_id'));
                                return $campaign && basename((string) $campaign->pbo_path) !== basename((string) $record->pbo_path);
                            })
                            ->required(fn (Get $get, ?Activity $record): bool => $get('pbo_resolution') === 'activity'
                                && PersistentCampaignPbo::hasLinkConflict($record, $get('campaign_id') ? (int) $get('campaign_id') : null)
                                && basename((string) \App\Models\Campaign::find((int) $get('campaign_id'))?->pbo_path)
                                    !== basename((string) $record?->pbo_path)),
                        Placeholder::make('persistent_campaign_pbo')
                            ->label('PBO compartido de la campaña persistente')
                            ->visible(fn (Get $get): bool => (bool) PersistentCampaignPbo::campaignKey($get('campaign_id')))
                            ->content(function (Get $get): HtmlString {
                                $campaign = \App\Models\Campaign::query()->find((int) $get('campaign_id'));
                                if (! $campaign || ! $campaign->persistent) { return new HtmlString(''); }
                                $filename = $campaign->pbo ? e((string) $campaign->pbo) : 'Sin PBO guardado';
                                $url = e(\App\Filament\Resources\Campaigns\CampaignResource::getUrl('edit', ['record' => $campaign]));
                                return new HtmlString('<div class="rounded-lg border border-gray-700 p-4">'
                                    . '<strong>PBO instalado:</strong> ' . $filename
                                    . '<div class="mt-2"><a class="text-primary-600 underline" href="' . $url . '">Ir a la campaña para editar el PBO</a></div>'
                                    . '<p class="text-sm text-gray-500">Todas las actividades de esta campaña persistente utilizan este archivo. La subida y eliminación se realizan exclusivamente en la campaña y requieren guardar.</p></div>');
                            }),
                        Placeholder::make('pbo_information')
                            ->visible(fn (Get $get): bool => ! PersistentCampaignPbo::campaignKey($get('campaign_id')))
                            ->label('PBO guardado actualmente')
                            ->content(function (?Activity $record): HtmlString {
                                if (! $record?->pbo_path) {
                                    return new HtmlString('<span class="text-gray-500">Todavía no se ha guardado ningún archivo PBO.</span>');
                                }

                                $name = e((string) ($record->pbo ?: basename($record->pbo_path)));
                                $date = $record->pbo_uploaded_at?->format('d/m/Y H:i') ?? 'No disponible';
                                $uploader = e((string) ($record->pboUploadedBy?->nick ?? 'No disponible'));
                                $bytes = $record->pbo_size_bytes;
                                $size = $bytes !== null ? number_format($bytes / 1000000, 1, ',', '.') . ' MB (' . number_format($bytes, 0, ',', '.') . ' bytes)' : 'No disponible';

                                $export = $record->pboExport;
                                $syncStatus = match ($export?->status) {
                                    'synced' => 'Transferido a Windows',
                                    'pending' => 'Pendiente de transferencia',
                                    'error' => 'Transferencia pendiente de reintento',
                                    'replaced' => 'Sustituido por otra actividad',
                                    default => 'Sin exportar',
                                };

                                $shared = PersistentCampaignPbo::campaignKey($record->campaign_id)
                                    ? Activity::withTrashed()->where('campaign_id', $record->campaign_id)
                                        ->whereKeyNot($record->id)->whereNotNull('pbo_path')->get()
                                    : collect();
                                $others = $shared->map(fn ($a) => e((string) $a->name))->implode(', ');
                                $sharing = $others !== '' ? '<div><strong>Lo usan también:</strong> ' . $others . '</div>' : '';
                                $addonsInfo = $shared->contains(fn ($a) => ($a->addons ?? []) !== ($record->addons ?? []))
                                    ? '<div class="text-amber-600">Las actividades tienen addons diferentes. El servidor usa la última actividad de la campaña.</div>' : '';
                                return new HtmlString('<div class="rounded-lg border border-gray-700 p-4 text-sm">' 
                                    . '<div><strong>Archivo:</strong> <span class="break-all">' . $name . '</span></div>'
                                    . '<div><strong>Fecha de subida:</strong> ' . e($date) . '</div>'
                                    . '<div><strong>Subido por:</strong> ' . $uploader . '</div>'
                                    . '<div><strong>Tamaño:</strong> ' . e($size) . '</div>'
                                    . '<div><strong>Windows:</strong> ' . e($syncStatus) . '</div>'
                                    . $sharing . $addonsInfo
                                    . '</div>');
                            }),
                        Actions::make([
                            Action::make('copyAddonsToCampaign')
                                ->label('Copiar estos addons al resto de la campaña')
                                ->color('warning')
                                ->requiresConfirmation()
                                ->modalHeading('Actualizar addons de la campaña')
                                ->modalDescription(fn (?Activity $record): string => $record
                                    ? 'Se sobrescribirá el histórico de addons de las demás actividades. No es necesario para lanzar: el servidor usa solo la última actividad. El PBO no cambiará.' : '')
                                ->visible(fn (?Activity $record): bool => $record && $record->pbo_path
                                    && (bool) PersistentCampaignPbo::campaignKey($record->campaign_id)
                                    && Activity::query()->where('campaign_id', $record->campaign_id)
                                        ->whereKeyNot($record->id)->exists())
                                ->action(function (?Activity $record): void {
                                    if (! $record) { return; }
                                    $others = Activity::query()->where('campaign_id', $record->campaign_id)
                                        ->whereKeyNot($record->id)->get();
                                    foreach ($others as $other) {
                                        if (! ActivityTypeAccess::can(auth()->user(), 'activities', 'update', $other->activity_type_id)) {
                                            Notification::make()->title('Sin permisos para modificar ' . $other->name)->danger()->send();
                                            return;
                                        }
                                    }
                                    foreach ($others as $other) {
                                        if (($other->addons ?? []) !== ($record->addons ?? [])) {
                                            $other->forceFill(['addons' => $record->addons])->save();
                                        }
                                    }
                                    Notification::make()->title('Addons de la campaña actualizados')->success()->send();
                                })
                        ])->visible(fn (?Activity $record): bool => filled($record?->pbo_path)
                            && ActivityPbo::isOwnStoredPath((string) $record->pbo_path)),
                    ]),

                TextInput::make('addon_package_url')
                    ->label('Paquete de addons')
                    ->url()
                    ->maxLength(1000)
                    ->placeholder('https://...')
                    ->helperText('En Reforger se publica un único enlace al paquete de addons.')
                    ->visible(function (Get $get): bool {
                        $type = ActivityTypeConfiguration::find($get('activity_type_id'));
                        $platform = Platform::query()->find($get('platform_id'));

                        return (bool) ($type?->usesAddons() && $platform?->isReforger());
                    }),
     

                Section::make('Grabaciones ODIN')
                    ->schema([
                        Html::make(fn ($record) => app(\App\Services\Odin\OdinRecordingLinks::class)->listing($record)),
                    ])
                    ->visible(fn ($record): bool => $record !== null && app(\App\Services\Odin\OdinRecordingLinks::class)->forActivity((int) $record->id)->isNotEmpty())
                    ->columnSpanFull(),

                Section::make('Descripción')
                    ->schema([
                        Html::make(fn ($record) => $record?->getDescriptionSummaryHtml()),
                    ])
                    ->visible(fn (Get $get): bool => ActivityTypeConfiguration::find($get('activity_type_id'))?->usesBriefing() ?? false)
                    ->columnSpanFull(),

                Section::make('ORBAT')
                    ->schema([
                        Html::make(fn ($record) => $record?->getOrbatSummaryHtml()),
                    ])
                    ->visible(fn (Get $get): bool => ActivityTypeConfiguration::find($get('activity_type_id'))?->usesOrbat() ?? false)
                    ->columnSpanFull(),

                Section::make('Radio')
                    ->schema([
                        Html::make(fn ($record) => $record?->getRadioSummaryHtml()),
                    ])
                    ->visible(fn (Get $get): bool => ActivityTypeConfiguration::find($get('activity_type_id'))?->usesRadio() ?? false)
                    ->columnSpanFull(),

                Section::make('Addons')
                    ->schema([
                        Html::make(function (?Activity $record): HtmlString {
                            if (! $record?->campaign?->persistent) { return new HtmlString(''); }
                            $source = \App\Services\MissionControl\CampaignLaunchConfiguration::source($record);
                            if ($source->is($record)) {
                                return new HtmlString('<p>Esta actividad es la fuente de addons de la campaña para el servidor.</p>');
                            }
                            $label = e($source->name);
                            if (ActivityTypeAccess::can(auth()->user(), 'activities', 'view', $source->activity_type_id)
                                && ActivityTypeAccess::can(auth()->user(), 'activities', 'update', $source->activity_type_id)) {
                                $url = \App\Filament\Resources\Activities\ActivityResource::getUrl('edit', ['record' => $source], panel: 'admin');
                                $label = '<a class="underline" href="'.e($url).'">'.$label.'</a>';
                            }
                            return new HtmlString('<p>Selección histórica. Fuente de lanzamiento de la campaña: '.$label.'.</p>');
                        }),
                        Html::make(fn ($record) => $record ? \App\Support\ActivityAddonMemory::notice($record->fresh()) : new HtmlString('')),
                        Html::make(fn ($record) => $record?->getAddonsSummaryHtml()),
                    ])
                    ->visible(function (Get $get): bool {
                        $type = ActivityTypeConfiguration::find($get('activity_type_id'));
                        $platform = Platform::query()->find($get('platform_id'));

                        return (bool) ($type?->usesAddons() && ! $platform?->isReforger());
                    })
                    ->columnSpanFull(),
                

                


                
                //TextInput::make('created_by')
                 //   ->numeric(),
                //TextInput::make('updated_by')
                //    ->numeric(),


            ]);
    }
    private static function factionOptionLabel(
        Faction $faction
    ): string {
        $country =
            $faction->army?->country?->name
            ?? 'Sin país';

        $side =
            $faction->side?->name
            ?? 'Sin bando';

        $army =
            $faction->army?->name
            ?? 'Sin ejército';

        return sprintf(
            '%s · %s · %s · %s',
            $faction->name,
            $country,
            $side,
            $army,
        );
    }
}
