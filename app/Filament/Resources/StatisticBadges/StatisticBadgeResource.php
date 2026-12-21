<?php
namespace App\Filament\Resources\StatisticBadges;

use App\Filament\Resources\StatisticBadges\Pages\CreateStatisticBadge;
use App\Filament\Resources\StatisticBadges\Pages\EditStatisticBadge;
use App\Filament\Resources\StatisticBadges\Pages\ListStatisticBadges;
use App\Models\StatisticBadge;
use App\Models\Platform;
use App\Models\ActivityType;
use App\Models\Map;
use App\Models\Campaign;
use App\Models\Status;
use App\Services\PublicStatisticsService;
use App\Services\Statistics\MetricCatalog;
use BackedEnum;
use UnitEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class StatisticBadgeResource extends Resource
{
    protected static ?string $model=StatisticBadge::class;
    protected static string|UnitEnum|null $navigationGroup='ODIN y estadísticas';
    protected static ?int $navigationSort=5;
    protected static string|BackedEnum|null $navigationIcon=Heroicon::OutlinedTrophy;
    protected static ?string $navigationLabel='Insignias estadísticas';
    protected static ?string $modelLabel='Insignia';
    protected static ?string $pluralModelLabel='Insignias';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Insignia')->schema([
                TextInput::make('name')->label('Nombre')->required()->maxLength(120),
                Textarea::make('description')->label('Explicación del popup')->required()->maxLength(500)->columnSpanFull(),
                FileUpload::make('image_path')->label('Imagen personalizada')->disk('public')->directory('statistic-badges')
                    ->image()->acceptedFileTypes(['image/png','image/webp','image/jpeg'])->maxSize(2048)
                    ->visibility('public')->helperText('PNG o WebP transparente recomendado. Máximo 2 MB.')->columnSpanFull(),
                TextInput::make('symbol')->label('Símbolo alternativo')->default('★')->required()->maxLength(20),
                TextInput::make('display_order')->label('Orden')->numeric()->integer()->minValue(0)->maxValue(10000)->default(0)->required(),
            ])->columns(2),
            Section::make('Filtros del ranking de jugadores')->description('La insignia se adjudica automáticamente al primer jugador del ranking con estos filtros. En blanco = todos.')->schema([
                Select::make('filter_period')->label('Periodo')->options(array_diff_key(PublicStatisticsService::PERIODS, ['custom'=>true]))->default('all')->required(),
                Select::make('filter_platform')->label('Plataforma')->options(fn (): array => Platform::query()->orderBy('name')->pluck('name', 'id')->all())->searchable()->placeholder('Todas'),
                Select::make('filter_activity_type')->label('Tipo de actividad')->options(fn (): array => ActivityType::query()->orderBy('name')->pluck('name', 'id')->all())->searchable()->placeholder('Todos'),
                Select::make('filter_map')->label('Mapa')->options(fn (): array => Map::query()->orderBy('name')->pluck('name', 'id')->all())->searchable()->placeholder('Todos'),
                Select::make('filter_campaign')->label('Campaña')->options(fn (): array => Campaign::query()->orderBy('name')->pluck('name', 'id')->all())->searchable()->placeholder('Todas'),
                Select::make('filter_status')->label('Estado del miembro')->options(fn (): array => Status::query()->orderBy('name')->pluck('name', 'id')->all())->searchable()->placeholder('Todos'),
            ])->columns(2),
            Section::make('Criterios históricos')->schema([
                Select::make('metric')->label('Estadística de jugador (ranking por miembros)')->options(MetricCatalog::playerOptions())->searchable()->required()
                    ->helperText('Las estadísticas sin telemetría todavía no pueden adjudicar una insignia.'),
                Select::make('direction')->label('Orden')->options(['desc'=>'Gana el valor más alto','asc'=>'Gana el valor más bajo'])->default('desc')->required(),
                TextInput::make('min_events')->label('Mínimo de operativos / registros de la métrica')->numeric()->integer()->minValue(0)->maxValue(100000)->default(0)->required(),
                TextInput::make('min_samples')->label('Mínimo de muestras (AT: lanzamientos evaluables)')->numeric()->integer()->minValue(0)->maxValue(1000000)->default(0)->required(),
                Toggle::make('is_active')->label('Activa')->default(true),
                Toggle::make('show_public')->label('Visible públicamente')->default(true),
            ])->columns(2),
            Section::make('Auditoría de puntuación')->description('Consulta por jugador: actividades, pruebas ODIN y minuto aproximado, sin revelar GLOBAL públicamente.')
                ->schema([View::make('filament.resources.statistic-badges.audit')])->columnSpanFull()
                ->visible(fn ($livewire): bool => $livewire instanceof \App\Filament\Resources\StatisticBadges\Pages\EditStatisticBadge),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Insignia')->searchable()->sortable(),
            TextColumn::make('metric')->label('Criterio')->formatStateUsing(fn($state)=>MetricCatalog::PLAYER[$state][0]??$state)->wrap(),
            TextColumn::make('holder.nick')->label('Titular')->placeholder('Sin adjudicar'),
            TextColumn::make('holder_value')->label('Récord')->formatStateUsing(fn($state)=>number_format((float)$state,2,',','.'))->placeholder('—'),
            TextColumn::make('is_active')->label('Estado')->badge()->formatStateUsing(fn($s)=>$s?'Activa':'Inactiva'),
            TextColumn::make('display_order')->label('Orden')->sortable(),
        ])->defaultSort('display_order')->recordActions([EditAction::make()]);
    }

    public static function canViewAny(): bool { return auth()->user()?->hasRole('admin')??false; }
    public static function canView(Model $record): bool { return static::canViewAny(); }
    public static function canCreate(): bool { return static::canViewAny(); }
    public static function canEdit(Model $record): bool { return static::canViewAny(); }
    public static function canDelete(Model $record): bool { return false; }
    public static function canDeleteAny(): bool { return false; }

    public static function getPages(): array
    {
        return ['index'=>ListStatisticBadges::route('/'),'create'=>CreateStatisticBadge::route('/create'),'edit'=>EditStatisticBadge::route('/{record}/edit')];
    }
}
