<?php

namespace App\Filament\Resources\Pages\Schemas;

use App\Filament\Forms\BbcodeTextarea;
use Filament\Forms\Components\CheckboxList;
use App\Support\PublicNavigation;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class PageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('title')
                    ->label('Título')
                    ->required()
                    ->maxLength(255),

                TextInput::make('slug')
                    ->label('Slug')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->maxLength(255)
                    ->helperText('Identificador único que se utilizará en la URL.'),

                Select::make('template')
                    ->label('Tipo de página')
                    ->options([
                        'content' => 'Contenido normal',
                        'treasury' => 'Tesorería',
                    ])
                    ->default('content')
                    ->required()
                    ->helperText('Tesorería mantiene el texto introductorio editable y añade automáticamente el resumen económico y los gastos públicos.'),

                Toggle::make('is_published')
                    ->label('Publicada')
                    ->default(false),

                CheckboxList::make('visible_to')
                    ->label('Quién puede ver esta página')
                    ->options(fn (): array => PublicNavigation::audienceOptions())
                    ->default(fn (): array => array_keys(PublicNavigation::audienceOptions()))
                    ->afterStateHydrated(function (CheckboxList $component, mixed $state): void {
                        if ($state === null) {
                            $component->state(array_keys(PublicNavigation::audienceOptions()));
                        }
                    })
                    ->bulkToggleable()
                    ->columns(3)
                    ->helperText('Solo los estados seleccionados podrán acceder a la página.')
                    ->dehydrateStateUsing(fn (?array $state): array => array_values(array_intersect(
                        $state ?? [], array_keys(PublicNavigation::audienceOptions())
                    )))
                    ->columnSpanFull(),

                BbcodeTextarea::make('content')
                    ->label('Contenido')
                    ->required()
                    ->columnSpanFull(),
            ]);
    }
}
