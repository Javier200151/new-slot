<?php

namespace App\Filament\Resources\Campaigns\Schemas;

use App\Filament\Forms\BbcodeTextarea;
use App\Models\User;
use App\Support\ActivityPbo;
use App\Rules\PboFilenameRule;
use App\Models\Campaign;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Section;
use Illuminate\Support\HtmlString;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class CampaignForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre')
                    ->required()
                    ->maxLength(255),

                Toggle::make('persistent')
                    ->label('Persistente')
                    ->default(true),

                Section::make('PBO de la campaña persistente')
                    ->description('Un solo PBO para todas las actividades de la campaña. Subir o quitar no guarda automáticamente: confirma con Guardar.')
                    ->visible(fn (Get $get): bool => (bool) $get('persistent'))
                    ->columnSpanFull()
                    ->schema([
                        FileUpload::make('pbo_path')
                            ->label('Subir o sustituir PBO de la campaña')
                            ->disk('local')->directory('activity-pbos')->visibility('private')
                            ->storeFileNamesIn('pbo')
                            ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file): string => ActivityPbo::storageFilename($file))
                            ->saveUploadedFileUsing(static function (\Filament\Forms\Components\BaseFileUpload $component, TemporaryUploadedFile $file, \Livewire\Component $livewire): ?string {
                                $path = $component->saveUploadedFile($file);
                                if (is_string($path) && ActivityPbo::isOwnStoredPath($path) && $component->getDisk()->exists($path)) {
                                    (function () use ($path, $file): void {
                                        $this->rememberStoredPbo($path, $file->getFilename());
                                    })->call($livewire);
                                    app(\App\Services\FileAuditService::class)->uploaded(
                                        $file->getClientOriginalName(), $component->getDiskName(), $path,
                                        $component->getRecord()?->exists ? $component->getRecord() : null, $component->getName()
                                    );
                                }
                                return $path;
                            })
                            ->preventFilePathTampering(true, function (string $file, ?Campaign $record, \Livewire\Component $livewire): bool {
                                return ($record && $record->pbo_path === $file && ActivityPbo::isOwnStoredPath($file))
                                    || $livewire->isPendingPboPath($file);
                            })
                            ->previewable(false)->downloadable()->maxSize(ActivityPbo::MAX_SIZE_KB)
                            ->rule(new PboFilenameRule())->live()
                            ->afterStateUpdated(function (mixed $state, \Livewire\Component $livewire, ?Campaign $record): void {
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
                        Placeholder::make('shared_pbo_warning')
                            ->label('Conservación del progreso ALiVE')
                            ->content(new HtmlString('Al actualizar una campaña existente debes conservar <strong>exactamente el mismo nombre de PBO</strong>. Nunca se reemplaza una campaña sin confirmar y guardar los cambios.')),
                    ]),

                Select::make('editor_id')
                    ->label('Editor/a de campaña')
                    ->helperText('Puede completar y editar los AAR de todos los operativos de esta campaña.')
                    ->options(
                        fn (): array => User::query()
                            ->orderBy('nick')
                            ->pluck('nick', 'id')
                            ->all()
                    )
                    ->searchable()
                    ->preload()
                    ->nullable(),

                BbcodeTextarea::make('description')
                    ->label('Descripción')
                    ->required()
                    ->columnSpanFull(),
            ]);
    }
}
