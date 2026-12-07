<?php

namespace App\Filament\Resources\GameMaps\Schemas;

use App\Filament\Forms\BbcodeTextarea;
use App\Services\Odin\OdinMapAssets;
use Filament\Schemas\Components\Section;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class GameMapForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre')
                    ->required()
                    ->maxLength(255),

                Select::make('platform_id')
                    ->label('Plataforma')
                    ->relationship('platform', 'name')->live()
                    ->searchable()
                    ->preload()
                    ->nullable(),

                BbcodeTextarea::make('description')
                    ->label('Descripción')
                    ->nullable()
                    ->columnSpanFull(),

                FileUpload::make('image')
                    ->label('Imagen')
                    ->image()
                    ->disk('public')
                    ->directory('maps')
                    ->visibility('public')
                    ->nullable(),

                TextInput::make('url')
                    ->label('URL')
                    ->url()
                    ->maxLength(255)
                    ->nullable(),

                Section::make('Cartografía de Odín')
                    ->description('Identificador interno del terreno y las capas originales del visor. No modifica la imagen de presentación del mapa. Si el mapa está vacío, puedes utilizar «Asociar cartografía de Odín» en la cabecera tras guardar el mapa, o cargar tus propios archivos.')
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('odin_world_id')->label('Identificador interno de Arma 3')
                            ->helperText('Ejemplo: chernarus_2035. Usa el nombre interno del terreno, no el nombre visible.')
                            ->live(onBlur: true)->maxLength(100)->regex('/^[a-z0-9_-]+$/D')->unique(ignoreRecord: true)->nullable(),
                        self::cartographyUpload('odin_metadata_path', 'Metadatos cartográficos (mapa.json)', true),
                        self::cartographyUpload('odin_orography_path', 'Mapeo orográfico'),
                        self::cartographyUpload('odin_satellite_path', 'Mapeo satelital'),
                        self::cartographyUpload('odin_relief_path', 'Mapeo de relieve'),
                    ]),
            ]);
    }

    private static function cartographyUpload(string $field, string $label, bool $metadata = false): FileUpload
    {
        return FileUpload::make($field)->label($label)->live()
            ->disk('odin')->directory(OdinMapAssets::PREFIX.'uploads')->visibility('private')
            ->preventFilePathTampering()->previewable(false)->fetchFileInformation(false)
            ->acceptedFileTypes($metadata ? ['application/json', 'text/json', 'text/plain'] : ['image/webp'])
            ->maxSize($metadata ? 64 : 196608)
            ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file): string =>
                (string) \Illuminate\Support\Str::uuid().($metadata ? '.json' : '.webp'))
            ->rule(function () use ($metadata) {
                return function (string $attribute, mixed $value, \Closure $fail) use ($metadata): void {
                    if (! $value instanceof TemporaryUploadedFile) { return; }
                    try {
                        if ($metadata) { OdinMapAssets::metadata($value->getRealPath()); }
                        else { OdinMapAssets::validateImage($value->getRealPath()); }
                    } catch (\InvalidArgumentException $error) { $fail($error->getMessage()); }
                };
            })->nullable();
    }
}
