<?php

namespace App\Filament\Resources\Activities\Tables;

use App\Models\ActivityType;
use App\Support\ActivityTypeAccess;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Filament\Support\Colors\Color;
use App\Support\FactionOptionLabel;
use App\Models\ActivityDay;
use Illuminate\Database\Eloquent\Builder;

class ActivitiesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('activityType.name')
                    ->label('Tipo')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('activityStatus.name')
                    ->label('Estado')
                    ->badge()
                    ->color(
                        function ($record): array|string {
                            $configuredColor =
                                $record->activityStatus?->color;

                            if (filled($configuredColor)) {
                                return Color::hex(
                                    $configuredColor
                                );
                            }

                            return match (
                                $record->activityStatus?->name
                            ) {
                                'ACTIVO' => 'success',
                                'ARCHIVADO' => 'warning',
                                'FINALIZADO' => 'info',
                                'BORRADOR' => 'gray',
                                default => 'gray',
                            };
                        }
                    )
                    ->searchable()
                    ->sortable(),

                TextColumn::make('campaign.name')
                    ->label('Campaña')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('platform.name')
                    ->label('Plataforma')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable(),

                //ImageColumn::make('image')
                //    ->label('Imagen'),

                TextColumn::make('map.name')
                    ->label('Mapa')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('enemy_factions_visual')
                    ->label('Facciones enemigas')
                    ->state(
                        fn ($record): string =>
                            $record->enemyFactions
                                ->map(
                                    fn ($faction): string =>
                                        FactionOptionLabel::make(
                                            $faction
                                                ->loadMissing([
                                                    'side',
                                                    'army.country',
                                                ])
                                        )
                                )
                                ->implode(
                                    '<div style="height:6px"></div>'
                                )
                    )
                    ->html()
                    ->searchable(
                        query: fn (Builder $query, string $search): Builder =>
                            $query->whereHas(
                                'enemyFactions',
                                fn (Builder $factionQuery): Builder =>
                                    $factionQuery->where(
                                        'name',
                                        'like',
                                        "%{$search}%"
                                    )
                            )
                    ),

                TextColumn::make('period.name')
                    ->label('Periodo')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('days.name')
                ->label('Días')
                ->badge()
                ->separator(',')
                ->placeholder('Cualquier día'),

                TextColumn::make('editor_display_name')
                    ->label('Editor')
                    ->state(
                        fn ($record): ?string =>
                            $record->editor_display_name
                    ),

                IconColumn::make('ocap')
                    ->label('OCAP')
                    ->boolean(),

                IconColumn::make('odin_enabled')
                    ->label('ODIN')
                    ->boolean(),

                IconColumn::make('respawn')
                    ->label('Respawn')
                    ->boolean(),

                IconColumn::make('jip')
                    ->label('JIP')
                    ->boolean(),

                TextColumn::make('day_or_night')
                    ->label('Día/noche')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'day' => 'Día',
                        'night' => 'Noche',
                        'both' => 'Ambos',
                        'ambos' => 'Ambos',
                        default => 'Sin indicar',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'day' => 'warning',
                        'night' => 'info',
                        'both', 'ambos' => 'gray',
                        default => 'gray',
                    }),

                TextColumn::make('orbat')
                    ->label('ORBAT')
                    ->state(function ($record): string {
                        $groups = $record->orbat['groups'] ?? [];
                        $slots = collect($groups)->sum(fn (array $group): int => count($group['slots'] ?? []));

                        return count($groups) . ' grupos / ' . $slots . ' slots';
                    })
                    ->badge()
                    ->color('gray'),

                TextColumn::make('pbo')
                    ->label('PBO')
                    ->searchable(),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deleted_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('createdBy.nick')
                    ->label('Creado por')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('updatedBy.nick')
                    ->label('Actualizado por')
                    ->searchable()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('activity_type_id')
                    ->label('Tipo')
                    ->multiple()
                    ->options(
                        fn (): array => ActivityType::query()
                            ->whereIn(
                                'id',
                                ActivityTypeAccess::allowedTypeIds(
                                    auth()->user(),
                                    'activities',
                                    'view',
                                )
                            )
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all()
                    ),

                SelectFilter::make('activity_status_id')
                    ->label('Estado')
                    ->multiple()
                    ->relationship('activityStatus', 'name'),

                SelectFilter::make('platform_id')
                    ->label('Plataforma')
                    ->multiple()
                    ->relationship('platform', 'name'),

                SelectFilter::make('map_id')
                    ->label('Mapa')
                    ->multiple()
                    ->relationship('map', 'name'),

                SelectFilter::make('period_id')
                    ->label('Periodo')
                    ->multiple()
                    ->relationship('period', 'name'),

                SelectFilter::make('days')
                ->label('Días')
                ->multiple()
                ->options(
                    fn (): array => ActivityDay::query()
                        ->orderBy('id')
                        ->pluck('name', 'id')
                        ->all()
                )
                ->searchable()
                ->preload()
                ->query(function (
                    Builder $query,
                    array $data,
                ): Builder {
                    $dayIds = array_values(
                        array_filter(
                            $data['values'] ?? []
                        )
                    );

                    if ($dayIds === []) {
                        return $query;
                    }

                    return $query->where(
                        function (Builder $query) use ($dayIds): void {
                            $query
                                ->whereHas(
                                    'days',
                                    fn (Builder $daysQuery) =>
                                        $daysQuery->whereIn(
                                            'activity_days.id',
                                            $dayIds
                                        )
                                )
                                ->orWhereDoesntHave('days');
                        }
                    );
                }),

                SelectFilter::make('editor_id')
                    ->label('Editor')
                    ->multiple()
                    ->relationship('editor', 'nick')
                    ->searchable(),

                //TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ]);
    }
}
