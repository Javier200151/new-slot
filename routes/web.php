<?php

use App\Http\Controllers\MetopaController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\PublicContactController;
use App\Http\Controllers\CommunityController;
use App\Http\Controllers\ChangelogController;
use App\Http\Controllers\CommunityDiaryController;
use App\Http\Controllers\CommunityForumController;
use App\Http\Controllers\CommunityPollController;
use App\Http\Controllers\CommunityProcessController;
use App\Http\Controllers\CommunitySubscriptionController;
use App\Http\Controllers\CommunityRouletteController;
use App\Http\Controllers\CommunityRaffleController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\LinkedAccountController;
use App\Http\Controllers\PublicCampaignController;
use App\Http\Controllers\CampaignAarController;
use App\Http\Controllers\PublicEventController;
use App\Http\Controllers\PublicLoginController;
use App\Http\Controllers\PublicMapController;
use App\Http\Controllers\PublicRegisterController;
use App\Http\Controllers\PublicActivityController;
use App\Http\Controllers\PublicInfrastructureController;
use App\Models\User;
use App\Services\SignatureBannerGenerator;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PublicUserController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PublicStreamerController;
use App\Http\Controllers\StreamerBroadcastController;
use App\Http\Controllers\CommunityClipController;
use App\Http\Controllers\CommunityClipInteractionController;
use App\Http\Controllers\ClipYearController;
use App\Http\Controllers\StreamerVodController;
use App\Http\Controllers\MemberProcedureEmailPreviewController;
use App\Http\Controllers\BriefingImageController;
use App\Http\Controllers\BbcodePreviewController;

/*
|--------------------------------------------------------------------------
| Página principal
|--------------------------------------------------------------------------
*/

Route::get('/', [HomeController::class, 'index'])->name('home');

// Private RPT downloads: streamed by Laravel; never exposed through a public API.
Route::middleware(['web', 'auth', 'throttle:10,1'])
    ->get('/admin/servidores-juego/logs/{server}/{source}/{file}',
        \App\Http\Controllers\MissionControlLogDownloadController::class)
    ->where([
        'server' => '(?:operativos|academia|academia_vietnam|academia_ww2)',
        'source' => '[A-Za-z0-9_-]{1,64}',
        'file' => '[A-Za-z0-9_.-]{1,120}\\.rpt',
    ])
    ->name('admin.game-servers.logs.download');


// Sorteos de la comunidad: acceso solo para inscritos y gestores.
// La autorización se vuelve a comprobar dentro del controlador para las URL directas.
Route::middleware('auth')->group(function (): void {
    Route::get('/media/sorteos/{filename}', \App\Http\Controllers\CommunityRaffleImageController::class)
        ->where('filename', '[A-Za-z0-9._-]+')->name('raffles.image');
    Route::get('/sorteos', [CommunityRaffleController::class, 'index'])->name('raffles.index');
    Route::get('/sorteos/{raffle}', [CommunityRaffleController::class, 'show'])
        ->whereNumber('raffle')->name('raffles.show');
    Route::get('/sorteos/{raffle}/estado', [CommunityRaffleController::class, 'state'])
        ->whereNumber('raffle')->middleware('throttle:60,1')->name('raffles.state');
});
Route::middleware(['auth', 'throttle:30,1'])->group(function (): void {
    Route::post('/sorteos/{raffle}/participantes', [CommunityRaffleController::class, 'participants'])
        ->whereNumber('raffle')->name('raffles.participants');
    Route::post('/sorteos/{raffle}/girar', [CommunityRaffleController::class, 'spin'])
        ->whereNumber('raffle')->name('raffles.spin');
    Route::post('/sorteos/{raffle}/repetir/{draw}', [CommunityRaffleController::class, 'reroll'])
        ->whereNumber('raffle')->whereNumber('draw')->name('raffles.reroll');
    Route::post('/sorteos/{raffle}/cambiar-premio/{draw}', [CommunityRaffleController::class, 'changePrize'])
        ->whereNumber('raffle')->whereNumber('draw')->name('raffles.change-prize');
    Route::post('/sorteos/{raffle}/cerrar', [CommunityRaffleController::class, 'close'])
        ->whereNumber('raffle')->name('raffles.close');
});

Route::get('/actualidad', [HomeController::class, 'announcements'])->name('news.index');


Route::get('/media/briefings/{filename}', [BriefingImageController::class, 'show'])
    ->where('filename', '[A-Za-z0-9._-]+')
    ->name('briefing-media.show');

// Contadores del desplegable Novedades en SquadALPHA (solo sesión iniciada).
Route::get('/accesos/novedades', \App\Http\Controllers\QuickAccessNewsController::class)
    ->middleware(['auth', 'throttle:30,1'])
    ->name('quick-access.news');

Route::post('/contacto', [PublicContactController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('public.contact.store');

/*
|--------------------------------------------------------------------------
| Registro público
|--------------------------------------------------------------------------
*/

Route::get('/register', function () {
    return redirect()->route('home', [
        'modal' => 'register',
    ]);
})->name('public.register');

Route::post(
    '/register',
    [PublicRegisterController::class, 'store'],
)->middleware('throttle:10,1')->name('public.register.store');

/*
|--------------------------------------------------------------------------
| Inicio de sesión
|--------------------------------------------------------------------------
*/

Route::get('/login', function () {
    return redirect()->route('home', [
        'modal' => 'login',
    ]);
})->name('login');

Route::post(
    '/login',
    [PublicLoginController::class, 'login'],
)->name('public.login');

Route::post(
    '/logout',
    [PublicLoginController::class, 'logout'],
)->name('logout');


/*
|--------------------------------------------------------------------------
| Recuperación de contraseña
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function (): void {

    Route::get('/forgot-password', function () {
        return redirect()->route('home', [
            'modal' => 'forgot-password',
        ]);
    })->name('password.request');

    Route::post(
        '/forgot-password',
        [PasswordResetController::class, 'sendLink'],
    )
        ->middleware('throttle:5,1')
        ->name('password.email');

    Route::get(
        '/reset-password/{token}',
        [PasswordResetController::class, 'show'],
    )->name('password.reset');

    Route::post(
        '/reset-password',
        [PasswordResetController::class, 'reset'],
    )
        ->middleware('throttle:5,1')
        ->name('password.update');
});

/*
|--------------------------------------------------------------------------
| Perfil y verificación de correo
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function (): void {
    Route::get(
        '/perfil',
        [ProfileController::class, 'show'],
    )->name('profile.show');

    Route::patch(
        '/perfil',
        [ProfileController::class, 'update'],
    )->name('profile.update');


    Route::get(
        '/perfil/cuentas/discord',
        [LinkedAccountController::class, 'redirectDiscord'],
    )->middleware('throttle:10,1')->name('profile.accounts.discord.redirect');

    Route::get(
        '/perfil/cuentas/discord/callback',
        [LinkedAccountController::class, 'discordCallback'],
    )->middleware('throttle:10,1')->name('profile.accounts.discord.callback');

    Route::delete(
        '/perfil/cuentas/discord',
        [LinkedAccountController::class, 'unlinkDiscord'],
    )->name('profile.accounts.discord.unlink');

    Route::get(
        '/perfil/cuentas/steam',
        [LinkedAccountController::class, 'redirectSteam'],
    )->middleware('throttle:10,1')->name('profile.accounts.steam.redirect');

    Route::get(
        '/perfil/cuentas/steam/callback',
        [LinkedAccountController::class, 'steamCallback'],
    )->middleware('throttle:10,1')->name('profile.accounts.steam.callback');

    Route::delete(
        '/perfil/cuentas/steam',
        [LinkedAccountController::class, 'unlinkSteam'],
    )->name('profile.accounts.steam.unlink');

    Route::put(
        '/perfil/password',
        [ProfileController::class, 'updatePassword'],
    )->name('profile.password.update');

    Route::delete(
        '/perfil/image',
        [ProfileController::class, 'deleteImage'],
    )->name('profile.image.delete');

    Route::get('/email/verify', function () {
        return redirect()
            ->route('profile.show')
            ->with(
                'warning',
                'Debes verificar tu correo electrónico.',
            );
    })->name('verification.notice');

    Route::get(
        '/email/verify/{id}/{hash}',
        function (EmailVerificationRequest $request) {
            $request->fulfill();

            return redirect()
                ->route('profile.show')
                ->with('status', 'email-verified');
        },
    )
        ->middleware('signed')
        ->name('verification.verify');

    Route::post(
        '/email/verification-notification',
        [ProfileController::class, 'sendVerification'],
    )
        ->middleware('throttle:6,1')
        ->name('verification.send');
});

Route::middleware('auth')->group(function (): void {

    Route::post(
        '/notificaciones/leer-todas',
        [NotificationController::class, 'readAll'],
    )->name('notifications.read-all');

    Route::get(
        '/notificaciones/poll',
        [NotificationController::class, 'poll'],
    )->name('notifications.poll');

    Route::get(
        '/notificaciones/{notification}/abrir',
        [NotificationController::class, 'open'],
    )->name('notifications.open');

});


Route::middleware('auth')->group(function (): void {
    Route::get(
        '/area/procedimientos/correos/previsualizacion/{type}',
        [MemberProcedureEmailPreviewController::class, 'show'],
    )->whereIn('type', ['welcome', 'reactivation'])
        ->name('member-procedure-email-preview.show');

    Route::post(
        '/area/procedimientos/correos/previsualizacion/{type}',
        [MemberProcedureEmailPreviewController::class, 'update'],
    )->whereIn('type', ['welcome', 'reactivation'])
        ->name('member-procedure-email-preview.update');
});

/*
|--------------------------------------------------------------------------
| Metopas públicas
|--------------------------------------------------------------------------
*/

Route::get('/metopas', [MetopaController::class, 'index'])
    ->name('metopas.index');

Route::get('/metopas/{metopa}', [MetopaController::class, 'show'])
    ->name('metopas.show');

/*
|--------------------------------------------------------------------------
| Eventos públicos
|--------------------------------------------------------------------------
*/

Route::get('/eventos', [PublicEventController::class, 'index'])
    ->name('events.index');

Route::get('/eventos/novedades', [PublicEventController::class, 'news'])
    ->middleware('auth')->name('events.news');

Route::get('/eventos/{event}/ruleta-estado', [PublicEventController::class, 'rouletteLockState'])
    ->name('events.roulette-lock-state');

Route::get('/eventos/{event}/orbat/numeraciones.pdf',
    [\App\Http\Controllers\EventOrbatMarkingController::class, 'download'])
    ->name('events.orbat.markings.pdf');

Route::get('/eventos/{event}/orbat/fragmento', [PublicEventController::class, 'orbatFragment'])
    ->name('events.orbat.fragment');

Route::get('/eventos/{event}', [PublicEventController::class, 'show'])
    ->name('events.show');

/*
|--------------------------------------------------------------------------
| Actividades públicas
|--------------------------------------------------------------------------
*/

Route::get(
    '/actividades',
    [PublicActivityController::class, 'index']
)->name('activities.index');

Route::get('/actividades/{activity}/addons.html', \App\Http\Controllers\PublicActivityAddonsHtmlController::class)
    ->name('activities.addons.download');

Route::get(
    '/actividades/{activity}',
    [PublicActivityController::class, 'show']
)->name('activities.show');

/*
|--------------------------------------------------------------------------
| Compatibilidad con URLs históricas de Operativos
|--------------------------------------------------------------------------
*/

Route::get('/operativos', function () {
    return redirect()->route(
        'activities.index',
        request()->query(),
        301,
    );
})->name('operations.index');

Route::get('/operativos/{operation}', function (string $operation) {
    return redirect()->route(
        'activities.show',
        ['activity' => $operation],
        301,
    );
})->name('operations.show');

/*
|--------------------------------------------------------------------------
| Compatibilidad con URLs históricas de Filament
|--------------------------------------------------------------------------
*/

Route::redirect('/admin/operations', '/admin/activities', 301);
Route::redirect('/admin/operations/create', '/admin/activities/create', 301);
Route::get('/admin/operations/{record}/edit', fn (string $record) =>
    redirect("/admin/activities/{$record}/edit", 301)
);

Route::redirect(
    '/admin/configuration/operation-types',
    '/admin/configuration/activity-types',
    301,
);
Route::redirect(
    '/admin/configuration/operation-types/create',
    '/admin/configuration/activity-types/create',
    301,
);
Route::get(
    '/admin/configuration/operation-types/{record}/edit',
    fn (string $record) => redirect(
        "/admin/configuration/activity-types/{$record}/edit",
        301,
    ),
);

Route::redirect(
    '/admin/configuration/operation-statuses',
    '/admin/configuration/activity-statuses',
    301,
);
Route::redirect(
    '/admin/configuration/operation-statuses/create',
    '/admin/configuration/activity-statuses/create',
    301,
);
Route::get(
    '/admin/configuration/operation-statuses/{record}/edit',
    fn (string $record) => redirect(
        "/admin/configuration/activity-statuses/{$record}/edit",
        301,
    ),
);

Route::redirect(
    '/admin/configuration/operation-days',
    '/admin/configuration/activity-days',
    301,
);
Route::redirect(
    '/admin/configuration/operation-days/create',
    '/admin/configuration/activity-days/create',
    301,
);
Route::get(
    '/admin/configuration/operation-days/{record}/edit',
    fn (string $record) => redirect(
        "/admin/configuration/activity-days/{$record}/edit",
        301,
    ),
);

/*
|--------------------------------------------------------------------------
| Acciones de eventos para usuarios verificados
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth',
    'verified',
])->group(function (): void {

    Route::patch(
        '/eventos/{event}/slots/{slotKey}/ally-nickname',
        [\App\Http\Controllers\AllySlotNicknameController::class, 'update']
    )->name('events.slots.ally-nickname');

    Route::post(
        '/eventos/{event}/reservas',
        [PublicEventController::class, 'reserve']
    )->name('events.reservations.store');

    Route::delete(
        '/eventos/{event}/reservas',
        [PublicEventController::class, 'unreserve']
    )->name('events.reservations.destroy');

    Route::post(
        '/eventos/{event}/slots/{slotKey}',
        [PublicEventController::class, 'registerSlot']
    )->name('events.slots.register');

    Route::delete(
        '/eventos/{event}/slots/{slotKey}',
        [PublicEventController::class, 'unregisterSlot']
    )->name('events.slots.unregister');

    Route::put(
        '/eventos/{event}/orbat/numeraciones',
        [\App\Http\Controllers\EventOrbatMarkingController::class, 'update']
    )->name('events.orbat.markings.update');

    Route::patch(
        '/eventos/{event}/slots/{slotKey}/manage',
        [PublicEventController::class, 'manageSlot']
    )->name('events.slots.manage');

    Route::post(
        '/eventos/{event}/comentarios',
        [PublicEventController::class, 'storeComment']
    )->name('events.comments.store');

    Route::patch(
        '/eventos/{event}/comentarios/{eventComment}',
        [PublicEventController::class, 'updateComment']
    )->name('events.comments.update');

    Route::delete(
        '/eventos/{event}/comentarios/{eventComment}',
        [PublicEventController::class, 'destroyComment']
    )->name('events.comments.destroy');

        /*
    |--------------------------------------------------------------------------
    | Multimedia del evento
    |--------------------------------------------------------------------------
    */

    Route::post(
        '/eventos/{event}/multimedia',
        [PublicEventController::class, 'storeMedia']
    )->name('events.media.store');

    Route::delete(
        '/eventos/{event}/multimedia/{eventMedia}',
        [PublicEventController::class, 'destroyMedia']
    )->name('events.media.destroy');
});

Route::get('/mapas/{map}', [PublicMapController::class, 'show'])
    ->name('maps.show');

Route::get('/campanas', [PublicCampaignController::class, 'index'])
    ->name('campaigns.index');

Route::get('/campanas/{campaign}', [PublicCampaignController::class, 'show'])
    ->name('campaigns.show');

Route::get('/campanas/{campaign}/aar', [CampaignAarController::class, 'index'])
    ->name('campaigns.aars.index');

Route::get('/campanas/{campaign}/aar/{event}', [CampaignAarController::class, 'show'])
    ->name('campaigns.aars.show');

Route::middleware('auth')->group(function (): void {
    Route::put(
        '/campanas/{campaign}/aar/{event}',
        [CampaignAarController::class, 'update'],
    )->name('campaigns.aars.update');

    Route::patch(
        '/campanas/{campaign}/aar/{event}/visibilidad',
        [CampaignAarController::class, 'updateVisibility'],
    )->name('campaigns.aars.visibility');
});

/*
|--------------------------------------------------------------------------
| Firmas públicas
|--------------------------------------------------------------------------
*/

Route::get('/firmas/{nick}.html', function ($nick) {
    $user = User::where('nick', $nick)
        ->with([
            'promo',
            'metopas',
            'status',
        ])
        ->firstOrFail();

    // Si el banner de este miembro se perdió o está dañado, se vuelve a crear.
    // RECLUTA usa un banner común; ALIADO muestra el logo de su comunidad.
    if (! in_array(strtoupper(trim((string) $user->status?->name)), ['USUARIO', 'RECLUTA', 'ALIADO'], true)) {
        app(SignatureBannerGenerator::class)->repairIfMissing($user);
    }

    return view('firmas.show', compact('user'));
})
    ->where('nick', '[^/]+')
    ->name('firmas.show');
/*
|--------------------------------------------------------------------------
| Centro de estadísticas
|--------------------------------------------------------------------------
*/

Route::get('/estadisticas', [\App\Http\Controllers\PublicStatisticsController::class, 'index'])
    ->middleware('throttle:60,1')
    ->name('statistics.index');

/*
|--------------------------------------------------------------------------
| Usuarios públicos
|--------------------------------------------------------------------------
*/

Route::get(
    '/usuarios',
    [PublicUserController::class, 'index']
)->name('users.index');

Route::get(
    '/usuarios/{user:nick}',
    [PublicUserController::class, 'show']
)->name('users.show');

/*
|--------------------------------------------------------------------------
| Directos
|--------------------------------------------------------------------------
*/

Route::get(
    '/directos',
    [PublicStreamerController::class, 'index']
)->name('streams.index');

Route::get(
    '/directos/estado',
    [PublicStreamerController::class, 'status']
)->name('streams.status');

Route::middleware([
    'auth',
    'verified',
])->group(function (): void {

    Route::get('/directos/mi-aviso-automatico', [PublicStreamerController::class, 'myUnpublishedLive'])
        ->middleware('throttle:20,1')
        ->name('streams.mine.unpublished');

    Route::put(
        '/directos/mi-emision',
        [StreamerBroadcastController::class, 'update']
    )->name('streams.mine.update');

    Route::delete(
        '/directos/mi-emision/{event}',
        [StreamerBroadcastController::class, 'destroy']
    )->name('streams.mine.destroy');
});

Route::get('/clips', [CommunityClipController::class, 'index'])->name('clips.index');
Route::get('/clips/{clip}', [CommunityClipController::class, 'show'])->whereNumber('clip')->name('clips.show');
Route::get('/clips/{clip}/comentarios', [CommunityClipInteractionController::class, 'comments'])->whereNumber('clip')->middleware('throttle:60,1')->name('clips.comments.index');
Route::get('/clip-awards', [ClipYearController::class, 'index'])->name('clips.year');
// Mantener los enlaces antiguos, incluidos los que consultan una edicion por ?year=.
Route::get('/clip-del-ano', fn (\Illuminate\Http\Request $request) => redirect()->route('clips.year', $request->query(), 301));
Route::middleware('auth')->group(function (): void {
    Route::post('/clip-awards/candidatos', [ClipYearController::class, 'nominate'])->middleware('throttle:10,1')->name('clips.year.nominate');
    Route::put('/clip-awards/candidatos/{nomination}', [ClipYearController::class, 'update'])->middleware('throttle:20,1')->name('clips.year.update');
    Route::delete('/clip-awards/candidatos/{nomination}', [ClipYearController::class, 'destroy'])->middleware('throttle:10,1')->name('clips.year.destroy');
    Route::post('/clip-awards/valorar/{nomination}', [ClipYearController::class, 'vote'])->middleware('throttle:20,1')->name('clips.year.vote');
});
Route::middleware('auth')->group(function (): void {
    Route::post('/clips/{clip}/me-gusta', [CommunityClipInteractionController::class, 'like'])->middleware('throttle:60,1')->name('clips.likes.toggle');
    Route::post('/clips/{clip}/comentarios', [CommunityClipInteractionController::class, 'storeComment'])->middleware('throttle:12,1')->name('clips.comments.store');
    Route::delete('/clips/{clip}/comentarios/{comment}', [CommunityClipInteractionController::class, 'destroyComment'])->middleware('throttle:20,1')->name('clips.comments.destroy');
    // Todos los miembros ACTIVO pueden compartir clips, con o sin correo verificado.
    Route::get('/clips/buscar', [CommunityClipController::class, 'lookup'])->middleware('throttle:30,1')->name('clips.lookup');
    Route::post('/clips', [CommunityClipController::class, 'store'])->middleware('throttle:community-clips-publish')->name('clips.store');
    Route::delete('/clips/{clip}', [CommunityClipController::class, 'destroy'])->name('clips.destroy');
});
Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/directos/buscar-eventos-vod', [StreamerVodController::class, 'lookupEvents'])->middleware('throttle:30,1')->name('streams.vods.events');
    Route::post('/directos/mis-vods', [StreamerVodController::class, 'store'])->middleware('throttle:6,1')->name('streams.vods.store');
    Route::delete('/directos/mis-vods/{stream}', [StreamerVodController::class, 'destroy'])->name('streams.vods.destroy');
});

/*
|--------------------------------------------------------------------------
| Comunidad y Área privada
|--------------------------------------------------------------------------
*/

Route::get(
    '/comunidad/organigrama',
    [CommunityController::class, 'organization']
)->name('community.organization');

Route::middleware('auth')->group(function (): void {
    // Render the draft without saving or publishing a forum message.
    Route::post('/area/bbcode/vista-previa', BbcodePreviewController::class)
        ->middleware('throttle:30,1')
        ->name('bbcode.preview');

    // 075: todas las páginas del foro y Diario usan /foro/…
    Route::get(
        '/foro',
        [CommunityForumController::class, 'forum']
    )->name('community.forum.home');

    Route::get(
        '/foro/nuevos-mensajes',
        [CommunityForumController::class, 'unread']
    )->name('community.forum.unread');

    Route::post('/foro/nuevos-mensajes/marcar-leidos', [CommunityForumController::class, 'markAllRead'])
        ->middleware('throttle:10,1')
        ->name('community.forum.mark-all-read');

    Route::get(
        '/foro/changelog',
        [ChangelogController::class, 'index']
    )->name('community.changelog.index');

    Route::get('/foro/changelog/{changelog}', [ChangelogController::class, 'show'])
        ->whereNumber('changelog')
        ->name('community.changelog.show');

    Route::get(
        '/foro/diario',
        [CommunityDiaryController::class, 'index']
    )
        ->name('community.diary.index');

    Route::post(
        '/foro/diario/iniciar',
        [CommunityDiaryController::class, 'start']
    )
        ->name('community.diary.start');

    Route::get(
        '/foro/diario/eventos/{event}/escuadra',
        [CommunityDiaryController::class, 'eventSquad']
    )
        ->whereNumber('event')
        ->name('community.diary.event-squad');

    Route::get(
        '/foro/diario/{diary}',
        [CommunityDiaryController::class, 'show']
    )
        ->whereNumber('diary')
        ->name('community.diary.show');

    Route::post(
        '/foro/diario',
        [CommunityDiaryController::class, 'store']
    )
        ->name('community.diary.store');

    Route::patch(
        '/foro/diario/entradas/{entry}',
        [CommunityDiaryController::class, 'update']
    )
        ->name('community.diary.update');

    Route::delete(
        '/foro/diario/entradas/{entry}',
        [CommunityDiaryController::class, 'destroy']
    )
        ->name('community.diary.destroy');

    Route::post(
        '/foro/diario/{diary}/entradas/{entry}/respuestas',
        [CommunityDiaryController::class, 'comment']
    )
        ->whereNumber('diary')
        ->whereNumber('entry')
        ->name('community.diary.comments.store');

    Route::patch(
        '/foro/diario/{diary}/respuestas/{comment}',
        [CommunityDiaryController::class, 'updateComment']
    )
        ->whereNumber('diary')
        ->whereNumber('comment')
        ->name('community.diary.comments.update');

    Route::delete(
        '/foro/diario/{diary}/respuestas/{comment}',
        [CommunityDiaryController::class, 'destroyComment']
    )
        ->whereNumber('diary')
        ->whereNumber('comment')
        ->name('community.diary.comments.destroy');

    Route::get(
        '/foro/{category}',
        [CommunityForumController::class, 'category']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->name('community.forum.category');

    Route::post(
        '/foro/{category}',
        [CommunityForumController::class, 'storeCategory']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->name('community.forum.category.store');

    Route::get(
        '/foro/{category}/{post}',
        [CommunityForumController::class, 'show']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post')
        ->name('community.forum.show');

    Route::patch(
        '/foro/{category}/{post}',
        [CommunityForumController::class, 'update']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post')
        ->name('community.forum.update');

    Route::delete(
        '/foro/{category}/{post}',
        [CommunityForumController::class, 'destroy']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post')
        ->name('community.forum.destroy');

    Route::patch(
        '/foro/{category}/{post}/estado',
        [CommunityForumController::class, 'toggleLock']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post')
        ->name('community.forum.lock');

    Route::patch(
        '/foro/{category}/{post}/fijado',
        [CommunityForumController::class, 'togglePin']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post')
        ->name('community.forum.pin');

    Route::post(
        '/foro/{category}/{post}/reaccion',
        [CommunityForumController::class, 'reactToPost']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post')
        ->name('community.forum.reactions.post');

    Route::post(
        '/foro/{category}/{post}/respuestas',
        [CommunityForumController::class, 'comment']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post')
        ->name('community.forum.comments.store');

    Route::patch(
        '/foro/{category}/{post}/respuestas/{comment}',
        [CommunityForumController::class, 'updateComment']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post')
        ->whereNumber('comment')
        ->name('community.forum.comments.update');

    Route::delete(
        '/foro/{category}/{post}/respuestas/{comment}',
        [CommunityForumController::class, 'destroyComment']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post')
        ->whereNumber('comment')
        ->name('community.forum.comments.destroy');

    Route::post(
        '/foro/{category}/{post}/respuestas/{comment}/reaccion',
        [CommunityForumController::class, 'reactToComment']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post')
        ->whereNumber('comment')
        ->name('community.forum.reactions.comment');

    Route::post(
        '/foro/{category}/{post}/votacion',
        [CommunityPollController::class, 'storeForPost']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post')
        ->name('community.polls.store-for-post');

    Route::patch(
        '/foro/{category}/{post}/votacion/{poll}',
        [CommunityPollController::class, 'updateForPost']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post')
        ->whereNumber('poll')
        ->name('community.polls.update-for-post');

    // La URL anterior mantiene GET 301 y formularios POST/PATCH/DELETE existentes.
    Route::get('/area/foro/{path?}', static function (\Illuminate\Http\Request $request, ?string $path = null) {
        $target = ltrim((string) $path, '/');
        if (str_starts_with($target, 'categoria/')) $target = substr($target, strlen('categoria/'));
        $url = url('/foro'.($target !== '' ? '/'.$target : ''));
        if ($request->getQueryString()) $url .= '?'.$request->getQueryString();
        return redirect()->to($url, 301);
    })->where('path', '.*');

    Route::get('/area/diario/{path?}', static function (\Illuminate\Http\Request $request, ?string $path = null) {
        $target = ltrim((string) $path, '/');
        $url = url('/foro/diario'.($target !== '' ? '/'.$target : ''));
        if ($request->getQueryString()) $url .= '?'.$request->getQueryString();
        return redirect()->to($url, 301);
    })->where('path', '.*');



    Route::post(
        '/area/diario/iniciar',
        [CommunityDiaryController::class, 'start']
    );



    Route::post(
        '/area/diario',
        [CommunityDiaryController::class, 'store']
    );

    Route::patch(
        '/area/diario/entradas/{entry}',
        [CommunityDiaryController::class, 'update']
    );

    Route::delete(
        '/area/diario/entradas/{entry}',
        [CommunityDiaryController::class, 'destroy']
    );

    Route::post(
        '/area/diario/{diary}/entradas/{entry}/respuestas',
        [CommunityDiaryController::class, 'comment']
    )
        ->whereNumber('diary')
        ->whereNumber('entry');

    Route::patch(
        '/area/diario/{diary}/respuestas/{comment}',
        [CommunityDiaryController::class, 'updateComment']
    )
        ->whereNumber('diary')
        ->whereNumber('comment');

    Route::delete(
        '/area/diario/{diary}/respuestas/{comment}',
        [CommunityDiaryController::class, 'destroyComment']
    )
        ->whereNumber('diary')
        ->whereNumber('comment');




    // Compatibilidad con enlaces antiguos. Las categorías normales usan ahora
    // directamente /area/foro/{slug}; solo Diario mantiene su ruta interna.
    Route::get(
        '/area/foro/categoria/{category}',
        static fn (string $category) => redirect()->route('community.forum.category', $category, 301)
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->name('community.forum.category.legacy');

    // Formularios que ya estuvieran abiertos con la URL antigua siguen
    // pudiendo publicar sin perder su contenido al desplegar este bloque.
    Route::post(
        '/area/foro/categoria/{category}',
        [CommunityForumController::class, 'storeCategory']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->name('community.forum.category.store.legacy');


    Route::post(
        '/area/foro/{category}',
        [CommunityForumController::class, 'storeCategory']
    )
        ->where('category', '[A-Za-z0-9-]+');


    Route::patch(
        '/area/foro/{category}/{post}',
        [CommunityForumController::class, 'update']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post');

    Route::delete(
        '/area/foro/{category}/{post}',
        [CommunityForumController::class, 'destroy']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post');

    Route::patch(
        '/area/foro/{category}/{post}/estado',
        [CommunityForumController::class, 'toggleLock']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post');

    Route::patch(
        '/area/foro/{category}/{post}/fijado',
        [CommunityForumController::class, 'togglePin']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post');

    Route::post(
        '/area/foro/{category}/{post}/reaccion',
        [CommunityForumController::class, 'reactToPost']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post');

    Route::post(
        '/area/foro/{category}/{post}/respuestas',
        [CommunityForumController::class, 'comment']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post');

    Route::patch(
        '/area/foro/{category}/{post}/respuestas/{comment}',
        [CommunityForumController::class, 'updateComment']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post')
        ->whereNumber('comment');

    Route::delete(
        '/area/foro/{category}/{post}/respuestas/{comment}',
        [CommunityForumController::class, 'destroyComment']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post')
        ->whereNumber('comment');

    Route::post(
        '/area/foro/{category}/{post}/respuestas/{comment}/reaccion',
        [CommunityForumController::class, 'reactToComment']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post')
        ->whereNumber('comment');

    Route::patch(
        '/area/personal/procesos/{process}',
        [CommunityProcessController::class, 'update']
    )
        ->whereNumber('process')
        ->name('community.processes.update');

    Route::post(
        '/area/personal/procesos/{process}/postulacion',
        [CommunityProcessController::class, 'apply']
    )
        ->whereNumber('process')
        ->name('community.processes.apply');

    Route::delete(
        '/area/personal/procesos/{process}/postulacion',
        [CommunityProcessController::class, 'withdraw']
    )
        ->whereNumber('process')
        ->name('community.processes.withdraw');

    Route::post(
        '/area/foro/{category}/{post}/votacion',
        [CommunityPollController::class, 'storeForPost']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post');

    Route::patch(
        '/area/foro/{category}/{post}/votacion/{poll}',
        [CommunityPollController::class, 'updateForPost']
    )
        ->where('category', '[A-Za-z0-9-]+')
        ->whereNumber('post')
        ->whereNumber('poll');

    Route::post(
        '/area/suscripciones/{type}/{id}',
        [CommunitySubscriptionController::class, 'toggle']
    )
        ->whereIn('type', ['hilo', 'diario'])
        ->whereNumber('id')
        ->name('community.subscriptions.toggle');

    Route::get(
        '/area/votaciones',
        [CommunityPollController::class, 'index']
    )
        ->name('community.polls.index');

    Route::post(
        '/area/votaciones/{poll}/votar',
        [CommunityPollController::class, 'vote']
    )
        ->name('community.polls.vote');


    /*
    |--------------------------------------------------------------------------
    | Ruleta de responsabilidad
    |--------------------------------------------------------------------------
    */

    Route::get(
        '/area/ruleta',
        [CommunityRouletteController::class, 'index']
    )->name('community.roulette.index');

    Route::get(
        '/area/ruleta/crear',
        [CommunityRouletteController::class, 'create']
    )->name('community.roulette.create');

    Route::post(
        '/area/ruleta',
        [CommunityRouletteController::class, 'store']
    )->name('community.roulette.store');

    Route::get(
        '/area/ruleta/salas/{room}',
        [CommunityRouletteController::class, 'show']
    )->whereNumber('room')->name('community.roulette.show');

    Route::get(
        '/area/ruleta/salas/{room}/estado',
        [CommunityRouletteController::class, 'state']
    )->whereNumber('room')->name('community.roulette.state');

    Route::patch(
        '/area/ruleta/salas/{room}',
        [CommunityRouletteController::class, 'update']
    )->whereNumber('room')->name('community.roulette.update');

    Route::post(
        '/area/ruleta/salas/{room}/candidatos',
        [CommunityRouletteController::class, 'addCandidate']
    )->whereNumber('room')->name('community.roulette.candidates.store');

    Route::delete(
        '/area/ruleta/salas/{room}/candidatos/{user}',
        [CommunityRouletteController::class, 'removeCandidate']
    )->whereNumber('room')->whereNumber('user')->name('community.roulette.candidates.destroy');

    Route::patch(
        '/area/ruleta/salas/{room}/candidatos/{user}/papeletas',
        [CommunityRouletteController::class, 'adjustCandidateTickets']
    )->whereNumber('room')->whereNumber('user')->name('community.roulette.candidates.tickets');

    Route::post(
        '/area/ruleta/salas/{room}/girar',
        [CommunityRouletteController::class, 'spin']
    )->whereNumber('room')->name('community.roulette.spin');

    Route::post(
        '/area/ruleta/salas/{room}/repetir',
        [CommunityRouletteController::class, 'repeat']
    )->whereNumber('room')->name('community.roulette.repeat');

    Route::delete(
        '/area/ruleta/salas/{room}',
        [CommunityRouletteController::class, 'destroy']
    )->whereNumber('room')->name('community.roulette.destroy');
});

/*
|--------------------------------------------------------------------------
| Estado público de infraestructura
|--------------------------------------------------------------------------
*/

Route::get(
    '/infraestructura/estado',
    [PublicInfrastructureController::class, 'status'],
)
    ->middleware('throttle:30,1')
    ->name('infrastructure.status');

Route::get('/infraestructura/credencial/{index}', [PublicInfrastructureController::class, 'credential'])
    ->whereNumber('index')
    ->middleware(['auth', 'throttle:15,1'])
    ->name('infrastructure.credential');

// Wiki self-service: disabled unless WIKI_LINK_ENABLED=true and private bridge is ready.
Route::post('/perfil/cuentas/wiki/vincular', [\App\Http\Controllers\WikiLinkController::class, 'link'])
    ->middleware(['auth', 'throttle:3,1'])->name('profile.accounts.wiki.link');
Route::get('/perfil/cuentas/wiki/estado', [\App\Http\Controllers\WikiLinkController::class, 'status'])
    ->middleware(['auth', 'throttle:10,1'])->name('profile.accounts.wiki.status');


/*
|--------------------------------------------------------------------------
| Páginas públicas
|--------------------------------------------------------------------------
|
| Esta ruta debe permanecer al final para no interferir con las rutas
| específicas de la aplicación.
|
*/

require __DIR__.'/odin.php';

Route::get('/{page:slug}', [PageController::class, 'show'])
    ->name('pages.show');

// Wiki OIDC endpoints. Feature disabled unless explicitly configured.
require __DIR__.'/wiki_oidc.php';
