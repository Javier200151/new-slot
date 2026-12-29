<?php

namespace App\Filament\Resources\Addons\Schemas;

use App\Filament\Forms\BbcodeTextarea;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use App\Models\Addon;
use App\Support\AddonDependencyGraph;
use Illuminate\Database\Eloquent\Builder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class AddonForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre')
                    ->required()
                    ->maxLength(255),

                TextInput::make('download_url')
                    ->label('Enlace del addon')
                    ->placeholder('https://steamcommunity.com/sharedfiles/filedetails/?id=...')
                    ->url()
                    ->rule('url:http,https')
                    ->maxLength(2048),

                BbcodeTextarea::make('description')
                    ->label('Descripción')
                    ->columnSpanFull(),

                Select::make('dependencies')
                    ->label('Dependencias')
                    ->multiple()
                    ->relationship('dependencies', 'name', modifyQueryUsing: fn (Builder $query, ?Addon $record) => $query
                        ->when($record?->exists, fn (Builder $q) => $q->where('addons.id', '!=', $record->id)))
                    ->saveRelationshipsUsing(function (Addon $record, $state): void {
                        $before = $record->dependencies()->orderBy('addons.id')->pluck('addons.id')->map(fn ($id) => (int) $id)->all();
                        $record->dependencies()->sync((array) $state);
                        $after = $record->dependencies()->orderBy('addons.id')->pluck('addons.id')->map(fn ($id) => (int) $id)->all();
                        if ($before !== $after) {
                            app(\App\Services\AuditLogger::class)->change($record, 'addon_dependencies_changed',
                                ['dependency_ids' => $before], ['dependency_ids' => $after]);
                        }
                    })
                    ->searchable()
                    ->preload()
                    ->helperText('Addons que deben cargarse junto a este addon.')
                    ->rule(fn (?Addon $record) => function (string $attribute, mixed $value, \Closure $fail) use ($record): void {
                        if ($record?->exists && AddonDependencyGraph::wouldCycle((int) $record->id, (array) $value)) {
                            $fail('Las dependencias no pueden formar un ciclo.');
                        }
                    })
                    ->columnSpanFull(),

                TagsInput::make('external_dependencies')
                    ->label('Dependencias externas')
                    ->helperText('DLC, aplicaciones o requisitos que no están en el catálogo.')
                    ->columnSpanFull(),

                Toggle::make('mandatory')
                    ->label('Obligatorio')
                    ->default(false)
                    ->required(),

                Toggle::make('active')
                    ->label('Activo')
                    ->helperText('Al desactivar, se suspende en las actividades sin borrar su selección histórica. Al reactivar, se recupera salvo que el editor lo haya olvidado.')
                    ->default(true)
                    ->required(),
            ]);
    }
}
