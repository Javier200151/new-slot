<?php

namespace App\Filament\Resources\ChangelogEntries\Schemas;

use App\Filament\Forms\BbcodeTextarea;
use Filament\Forms\Components\DatePicker;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use App\Support\ChangelogBbcodeImport;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ChangelogEntryForm
{
    /**
     * Las filas iniciales solo se aplican al crear una entrada nueva.
     * Los cambios guardados de un changelog existente no se modifican.
     *
     * @return array<int, array{area: string, type: string, description: string, url: string}>
     */
    public static function defaultChanges(): array
    {
        $changes = [];

        foreach (['frontend', 'filament'] as $area) {
            foreach (['new', 'improvement', 'fix'] as $type) {
                $changes[] = [
                    'area' => $area,
                    'type' => $type,
                    'description' => '',
                    'url' => '',
                ];
            }
        }

        return $changes;
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Publicación')
                ->columns(4)
                ->schema([
                    TextInput::make('version')
                        ->label('Versión')
                        ->placeholder('v0.8.4 / Hotfix 33-4')
                        ->maxLength(80),
                    DatePicker::make('release_date')
                        ->label('Fecha')
                        ->required()
                        ->default(now()),
                    Toggle::make('is_published')
                        ->label('Publicada')
                        ->default(false),
                    DateTimePicker::make('published_at')
                        ->label('Publicar desde')
                        ->seconds(false),
                ]),

            Actions::make([
                Action::make('importChangelogBbcode')
                    ->label('Importar changelog BBCode')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->modalHeading('Importar changelog')
                    ->modalDescription('Sustituye los bloques de Frontend y Filament del formulario. No publica ni guarda automáticamente.')
                    ->schema([
                        FileUpload::make('file')
                            ->label('Archivo BBCode (.txt o .bbcode)')
                            ->storeFiles(false)
                            ->maxSize(128)
                            ->required(),
                    ])
                    ->action(function (array $data, Get $get, Set $set, Action $action): void {
                        try {
                            $file = $data['file'] ?? null;
                            if (! $file instanceof TemporaryUploadedFile
                                || ! in_array(strtolower(pathinfo($file->getClientOriginalName(), PATHINFO_EXTENSION)), ['txt', 'bbcode'], true)) {
                                throw new \InvalidArgumentException('Selecciona un archivo .txt o .bbcode.');
                            }
                            $parsed = ChangelogBbcodeImport::parse($file->get());
                            $version = trim((string) $get('version'));
                            if ($version !== '' && $version !== $parsed['version']) {
                                throw new \InvalidArgumentException('La versión del archivo no coincide con la del formulario.');
                            }
                            $changes = ChangelogBbcodeImport::replace($get('changes') ?? [], $parsed['changes']);
                        } catch (\InvalidArgumentException $exception) {
                            Notification::make()->title('No se ha importado el changelog')->body($exception->getMessage())->danger()->send();
                            $action->halt();
                            return;
                        }
                        $set('version', $parsed['version']);
                        $set('changes', $changes);
                        Notification::make()->title('Changelog importado')->body('Revisa los cambios y guarda el formulario.')->success()->send();
                    }),
            ])->columnSpanFull(),

            Repeater::make('changes')
                ->label('Cambios')
                ->schema([
                    Select::make('area')
                        ->label('Área')
                        ->options([
                            'frontend' => 'Frontend',
                            'filament' => 'Filament',
                            'system' => 'Sistema',
                        ])
                        ->required(),
                    Select::make('type')
                        ->label('Tipo')
                        ->options([
                            'new' => 'Nueva función',
                            'improvement' => 'Mejora',
                            'fix' => 'Fix',
                        ])
                        ->required(),
                    BbcodeTextarea::make('description')
                        ->label('Descripción')
                        ->rows(4)
                        ->required()
                        ->maxLength(6000)
                        ->columnSpanFull(),
                    TextInput::make('url')
                        ->label('Enlace opcional')
                        ->url()
                        ->maxLength(500)
                        ->columnSpanFull(),
                ])
                ->columns(2)
                ->default(self::defaultChanges())
                ->reorderable()
                ->collapsible()
                ->itemLabel(function (array $state): ?string {
                    $area = [
                        'frontend' => 'Frontend',
                        'filament' => 'Filament',
                        'system' => 'Sistema',
                    ][$state['area'] ?? ''] ?? null;
                    $type = [
                        'new' => 'Nueva función',
                        'improvement' => 'Mejora',
                        'fix' => 'Fix',
                    ][$state['type'] ?? ''] ?? null;

                    return collect([$area, $type])->filter()->implode(' · ') ?: 'Cambio';
                })
                ->columnSpanFull(),
        ]);
    }
}
