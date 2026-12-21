<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ServidoresJuego;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Assets\Js;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;
//use Pxlrbt\FilamentActivityLog\FilamentActivityLogPlugin;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName('Administración de Squad Alpha') //Nombre que sale en la parte de arriba de administración
            ->login()
            ->registration(\App\Filament\Pages\Auth\Register::class)
            ->globalSearch(false)
            ->sidebarFullyCollapsibleOnDesktop()
            ->colors([
                'primary' => Color::Amber,
            ])
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn (): HtmlString => ServidoresJuego::canAccess()
                    ? new HtmlString(view('filament.components.game-servers-topbar-link')->render())
                    : new HtmlString(''),
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                function (): HtmlString {
                    $styles = [];

                    foreach ([
                        'filament-custom.css',
                        'personal-dashboard.css',
                        'filament-game-servers.css',
                        'filament-odin.css',
                    ] as $filename) {
                        $path = public_path('css/' . $filename);

                        if (! is_file($path)) {
                            continue;
                        }

                        // La URL cambia solo cuando cambia el contenido del fichero.
                        // El navegador puede cachear el CSS en lugar de recibirlo inline
                        // en cada respuesta de Filament.
                        $version = substr(hash_file('sha256', $path), 0, 16);
                        $url = e(asset('css/' . $filename) . '?v=' . $version);
                        $styles[] = '<link rel="stylesheet" href="' . $url . '">';
                    }

                    $pboStyle = public_path('css/filament-pbo-save-prompt.css');
                    if (is_file($pboStyle)) {
                        $version = substr(hash_file('sha256', $pboStyle), 0, 16);
                        $styles[] = '<link rel="stylesheet" href="' . e(asset('css/filament-pbo-save-prompt.css') . '?v=' . $version) . '">';
                    }

                    $demoJs = public_path('js/filament-game-servers-control.js');
                    if (is_file($demoJs)) {
                        $version = substr(hash_file('sha256', $demoJs), 0, 16);
                        $styles[] = '<script defer src="' . e(asset('js/filament-game-servers-control.js') . '?v=' . $version) . '"></script>';
                    }

                    return new HtmlString(implode("\n", $styles));
                },
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                function (): HtmlString {
                    $scripts = [];
                    foreach (['filament-orbat-layout.js', 'filament-pbo-save-prompt.js'] as $filename) {
                        $asset = public_path('js/' . $filename);
                        if (! is_file($asset)) {
                            continue;
                        }

                        $version = substr(hash_file('sha256', $asset), 0, 16);
                        $scripts[] = '<script src="' . e(asset('js/' . $filename) . '?v=' . $version) . '"></script>';
                    }

                    return new HtmlString(implode("\n", $scripts));
                },
            )
            ->assets([
                Js::make(
                    'filament-bbcode-editor',
                    asset('js/filament-bbcode-editor.js')
                        . '?v='
                        . filemtime(public_path('js/filament-bbcode-editor.js'))
                )->defer(),
            ])
            ->navigationGroups([
                NavigationGroup::make('Actividades'),
                NavigationGroup::make('Eventos'),
                NavigationGroup::make('Streams'),
                NavigationGroup::make('Comunidad'),
                NavigationGroup::make('Usuarios'),
                NavigationGroup::make('Procedimientos'),
                NavigationGroup::make('Reclutamiento'),
                NavigationGroup::make('ODIN y estadísticas'),
                NavigationGroup::make('Sistema'),
            ])
            ->navigationItems([
                NavigationItem::make('Volver a la web')
                    ->url(fn (): string => route('home'))
                    ->icon('heroicon-o-arrow-left')
                    ->sort(-100),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverClusters(in: app_path('Filament/Clusters'), for: 'App\Filament\Clusters')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                //FilamentInfoWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
