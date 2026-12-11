<?php

use App\Http\Controllers\AccessRequestController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\CardController;
use App\Http\Controllers\CardLoginController;
use App\Http\Controllers\CronController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\Platform;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Public\BookingController as PublicBooking;
use App\Http\Controllers\Public\BookingReminderController;
use App\Http\Controllers\Public\CalendarController as PublicCalendar;
use App\Http\Controllers\StripController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

Route::pattern('user', '[0-9]+');
Route::pattern('customer', '[0-9]+');
// Disparador externo de recordatorios (GitHub Actions…): token en cabecera, sin CSRF.
Route::post('/cron/run', [CronController::class, 'run'])->middleware('throttle:10,1')->name('cron.run');

Route::pattern('booking', '[0-9]+');
Route::pattern('closure', '[0-9]+');
Route::pattern('service', '[0-9]+');
Route::pattern('staff', '[0-9]+');
Route::pattern('accessRequest', '[0-9]+');
Route::pattern('pass', '[a-f0-9]{32}');
Route::pattern('barbershop', '[a-z0-9_-]{3,60}');

Route::view('/', 'welcome')->name('home');
Route::post('/solicitar', [AccessRequestController::class, 'store'])->middleware('throttle:5,10')->name('access-request.store');
Route::view('/privacidad', 'privacy')->name('privacy');

/*
|--------------------------------------------------------------------------
| Zona pública (clientes)
|--------------------------------------------------------------------------
*/
Route::middleware('throttle:public')->group(function () {
    // Destino del QR físico de captación.
    Route::get('/b/{barbershop}', [OnboardingController::class, 'show'])->name('onboarding.show');
    Route::get('/b/{barbershop}/manifest.webmanifest', [OnboardingController::class, 'manifest'])->name('onboarding.manifest');

    // Tarjeta web (PWA) y recursos.
    Route::get('/c/{pass}', [CardController::class, 'show'])->name('card.show');
    Route::get('/c/{pass}/manifest.webmanifest', [CardController::class, 'manifest'])->name('card.manifest');
    Route::get('/c/{pass}/vincular', [CardController::class, 'claim'])->middleware('signed')->name('card.claim');
    Route::get('/c/{pass}/apple.pkpass', [WalletController::class, 'apple'])->name('card.apple');
    // Fuera de /c/ para que el service worker de la tarjeta no intercepte la redirección a Google.
    Route::get('/wallet/google/{pass}', [WalletController::class, 'google'])->name('card.google');
    Route::get('/strip/{pass}.png', StripController::class)->name('strip');
    Route::get('/brand/{barbershop}/icon-{size}.png', [BrandController::class, 'icon'])->whereNumber('size')->name('brand.icon');
    Route::get('/brand/{barbershop}/logo.png', [BrandController::class, 'logo'])->name('brand.logo');

});

/*
|--------------------------------------------------------------------------
| Reservas de citas (404 si la plataforma no las ha activado para la barbería)
|--------------------------------------------------------------------------
*/
$bookingToken = '[A-Za-z0-9]{40}';
Route::middleware(['throttle:public', 'booking'])->group(function () use ($bookingToken) {
    Route::get('/b/{barbershop}/reservar', [PublicBooking::class, 'create'])->name('booking.create');
    Route::get('/b/{barbershop}/reservar/huecos', [PublicBooking::class, 'slots'])->name('booking.slots');
    Route::get('/b/{barbershop}/reservar/mes', [PublicBooking::class, 'month'])->name('booking.month');
    Route::get('/cita/{bookingToken}', [PublicBooking::class, 'show'])->where('bookingToken', $bookingToken)->name('booking.show');
    Route::get('/cita/{bookingToken}/cambiar', [PublicBooking::class, 'edit'])->where('bookingToken', $bookingToken)->name('booking.edit');
    Route::get('/cita/{bookingToken}/huecos', [PublicBooking::class, 'rescheduleSlots'])->where('bookingToken', $bookingToken)->name('booking.edit.slots');
    Route::get('/cita/{bookingToken}/recordatorios', [BookingReminderController::class, 'show'])->where('bookingToken', $bookingToken)->middleware('signed')->name('booking.unsubscribe');
    Route::get('/cita/{bookingToken}/cita.ics', [PublicCalendar::class, 'booking'])->where('bookingToken', $bookingToken)->name('booking.ics');
    Route::get('/cita/{bookingToken}/mes', [PublicBooking::class, 'rescheduleMonth'])->where('bookingToken', $bookingToken)->name('booking.edit.month');
});

Route::middleware(['booking', 'throttle:booking'])->group(function () use ($bookingToken) {
    Route::post('/b/{barbershop}/reservar', [PublicBooking::class, 'store'])->name('booking.store');
    Route::post('/cita/{bookingToken}/recordatorios', [BookingReminderController::class, 'unsubscribe'])->where('bookingToken', $bookingToken)->middleware('signed')->name('booking.unsubscribe.store');
    Route::post('/cita/{bookingToken}/cambiar', [PublicBooking::class, 'update'])->where('bookingToken', $bookingToken)->name('booking.update');
});
Route::post('/cita/{bookingToken}/cancelar', [PublicBooking::class, 'cancel'])->where('bookingToken', $bookingToken)
    ->middleware(['booking', 'throttle:booking-cancel'])->name('booking.cancel');

Route::post('/b/{barbershop}', [OnboardingController::class, 'store'])->middleware('throttle:onboarding')->name('onboarding.store');
Route::post('/b/{barbershop}/entrar', [CardLoginController::class, 'store'])->middleware('throttle:card-login')->name('card.login');
Route::post('/c/{pass}/contrasena', [CardLoginController::class, 'setPassword'])->middleware('throttle:10,1')->name('card.password');
Route::post('/c/{pass}/correo', [CardLoginController::class, 'setEmail'])->middleware('throttle:5,1')->name('card.email');
Route::get('/c/{pass}/token', [CardController::class, 'token'])->middleware('throttle:card-token')->name('card.token');

/*
|--------------------------------------------------------------------------
| Panel de administración (personal de la barbería)
|--------------------------------------------------------------------------
*/
// Tras el login: la empresa va a su panel y cada barbería al suyo.
Route::get('/dashboard', function () {
    $user = auth()->user();

    return redirect($user->isPlatformAdmin() && ! $user->barbershop_id ? '/empresa' : '/admin');
})->middleware('auth')->name('dashboard');

/*
|--------------------------------------------------------------------------
| Enlace de acceso (invitación) para dueños y barberos
|--------------------------------------------------------------------------
*/
Route::middleware(['signed', 'throttle:20,1'])->group(function () {
    Route::get('/invitacion/{user}', [InvitationController::class, 'show'])->whereNumber('user')->name('invitation.show');
    Route::post('/invitacion/{user}', [InvitationController::class, 'store'])->whereNumber('user')->name('invitation.store');
});

/*
|--------------------------------------------------------------------------
| Panel de empresa (administradores de la plataforma)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'platform'])->prefix('empresa')->name('platform.')->group(function () {
    Route::get('/', Platform\DashboardController::class)->name('dashboard');
    Route::get('/barberias/nueva', [Platform\BarbershopController::class, 'create'])->name('shops.create');
    Route::post('/barberias', [Platform\BarbershopController::class, 'store'])->name('shops.store');
    Route::get('/barberias/{barbershop}', [Platform\BarbershopController::class, 'show'])->name('shops.show');
    Route::put('/barberias/{barbershop}', [Platform\BarbershopController::class, 'update'])->name('shops.update');
    Route::delete('/barberias/{barbershop}', [Platform\BarbershopController::class, 'destroy'])->middleware('recent.password')->name('shops.destroy');
    Route::post('/barberias/{barbershop}/reservas', [Platform\BarbershopController::class, 'toggleBooking'])->name('shops.booking');
    Route::post('/barberias/{barbershop}/actualizar-wallet', [Platform\BarbershopController::class, 'refreshWallet'])->name('shops.wallet-refresh');
    Route::post('/barberias/{barbershop}/suspension', [Platform\BarbershopController::class, 'toggleSuspension'])->name('shops.suspension');
    Route::post('/barberias/{barbershop}/duenos', [Platform\BarbershopController::class, 'addOwner'])->name('shops.owners.store');
    Route::post('/barberias/{barbershop}/duenos/{user}/enlace', [Platform\BarbershopController::class, 'reinvite'])->whereNumber('user')->name('shops.reinvite');

    Route::post('/solicitudes/{accessRequest}/atendida', [Platform\AccessRequestController::class, 'handle'])->name('requests.handle');
    Route::delete('/solicitudes/{accessRequest}', [Platform\AccessRequestController::class, 'destroy'])->name('requests.destroy');

    Route::get('/wallet', [Platform\WalletController::class, 'edit'])->name('wallet.edit');
    Route::post('/wallet/apple', [Platform\WalletController::class, 'updateApple'])->middleware('throttle:10,1')->name('wallet.apple');
    Route::post('/wallet/google', [Platform\WalletController::class, 'updateGoogle'])->middleware('throttle:10,1')->name('wallet.google');
    Route::post('/wallet/{provider}/verificar', [Platform\WalletController::class, 'verify'])->whereIn('provider', ['apple', 'google'])->middleware('throttle:10,1')->name('wallet.verify');
    Route::delete('/wallet/{provider}', [Platform\WalletController::class, 'destroy'])->whereIn('provider', ['apple', 'google'])->name('wallet.destroy');
    Route::post('/wallet/resincronizar', [Platform\WalletController::class, 'resync'])->middleware('throttle:3,1')->name('wallet.resync');

    Route::get('/correo', [Platform\MailController::class, 'edit'])->name('mail.edit');
    Route::put('/correo', [Platform\MailController::class, 'update'])->middleware('throttle:10,1')->name('mail.update');
    Route::post('/correo/cron-token', [Platform\MailController::class, 'regenerateCronToken'])->middleware('throttle:5,1')->name('mail.cron-token');
    Route::post('/correo/prueba', [Platform\MailController::class, 'test'])->middleware('throttle:5,1')->name('mail.test');
});

// Service worker de la app del barbero: público y sin datos (solo pantalla sin conexión).
Route::get('/admin/sw.js', [Admin\StaffAppController::class, 'serviceWorker'])->name('admin.sw');
// Manifest de la app del barbero: público (Chrome y el servidor de WebAPK lo descargan sin sesión).
// Solo lleva nombre e icono de la barbería, que ya son públicos.
Route::get('/admin/app/{barbershop}/manifest.webmanifest', [Admin\StaffAppController::class, 'manifest'])->name('admin.app.manifest');

Route::middleware(['auth', 'staff'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', Admin\DashboardController::class)->name('dashboard');

    Route::get('/escaner', [Admin\ScannerController::class, 'show'])->name('scanner');
    Route::post('/escaner', [Admin\ScannerController::class, 'scan'])->middleware('throttle:stamping')->name('scan');

    Route::get('/clientes', [Admin\CustomerController::class, 'index'])->name('customers.index');
    Route::get('/clientes/{customer}', [Admin\CustomerController::class, 'show'])->whereNumber('customer')->name('customers.show');
    Route::delete('/clientes/{customer}', [Admin\CustomerController::class, 'destroy'])->whereNumber('customer')->middleware(['staff:owner', 'recent.password'])->name('customers.destroy');

    Route::middleware('throttle:stamping')->group(function () {
        Route::post('/tarjetas/{pass}/sumar', [Admin\PassActionController::class, 'add'])->name('passes.add');
        Route::post('/tarjetas/{pass}/restar', [Admin\PassActionController::class, 'remove'])->name('passes.remove');
        Route::post('/tarjetas/{pass}/canjear', [Admin\PassActionController::class, 'redeem'])->name('passes.redeem');
    });

    // Agenda de citas (dueño y barberos; cada barbero solo ve y toca las suyas).
    Route::middleware('booking')->prefix('agenda')->name('agenda.')->group(function () {
        Route::get('/', [Admin\Booking\AgendaController::class, 'index'])->name('index');
        Route::get('/huecos', [Admin\Booking\AgendaController::class, 'slots'])->name('slots');
        Route::post('/', [Admin\Booking\AgendaController::class, 'store'])->middleware('throttle:stamping')->name('store');
        Route::post('/{booking}/cancelar', [Admin\Booking\AgendaController::class, 'cancel'])->whereNumber('booking')->name('cancel');
        Route::post('/{booking}/completar', [Admin\Booking\AgendaController::class, 'complete'])->whereNumber('booking')->name('complete');
        Route::post('/{booking}/ausente', [Admin\Booking\AgendaController::class, 'noShow'])->whereNumber('booking')->name('noshow');
        Route::post('/{booking}/mover', [Admin\Booking\AgendaController::class, 'move'])->whereNumber('booking')->name('move');
        Route::post('/{booking}/sellar', [Admin\Booking\AgendaController::class, 'stamp'])->whereNumber('booking')->middleware('throttle:stamping')->name('stamp');
    });

    // Configuración de reservas: solo el dueño.
    Route::middleware(['staff:owner', 'booking'])->prefix('reservas')->name('booking.')->group(function () {
        Route::get('/', [Admin\Booking\SettingsController::class, 'edit'])->name('settings');
        Route::put('/', [Admin\Booking\SettingsController::class, 'update'])->name('settings.update');
        Route::post('/cierres', [Admin\Booking\SettingsController::class, 'storeClosure'])->name('closures.store');
        Route::delete('/cierres/{closure}', [Admin\Booking\SettingsController::class, 'destroyClosure'])->whereNumber('closure')->name('closures.destroy');

        Route::get('/servicios', [Admin\Booking\ServiceController::class, 'index'])->name('services.index');
        Route::post('/servicios', [Admin\Booking\ServiceController::class, 'store'])->name('services.store');
        Route::put('/servicios/{service}', [Admin\Booking\ServiceController::class, 'update'])->whereNumber('service')->name('services.update');
        Route::delete('/servicios/{service}', [Admin\Booking\ServiceController::class, 'destroy'])->whereNumber('service')->name('services.destroy');

        Route::get('/equipo', [Admin\Booking\StaffBookingController::class, 'index'])->name('staff.index');
        Route::get('/equipo/{user}', [Admin\Booking\StaffBookingController::class, 'edit'])->whereNumber('user')->name('staff.edit');
        Route::put('/equipo/{user}', [Admin\Booking\StaffBookingController::class, 'update'])->whereNumber('user')->name('staff.update');
        Route::put('/equipo/{user}/horario', [Admin\Booking\StaffBookingController::class, 'updateSchedule'])->whereNumber('user')->name('staff.schedule');
        Route::post('/equipo/{user}/ausencias', [Admin\Booking\StaffBookingController::class, 'storeTimeOff'])->whereNumber('user')->name('staff.timeoff.store');
        Route::delete('/equipo/{user}/ausencias/{timeOff}', [Admin\Booking\StaffBookingController::class, 'destroyTimeOff'])->whereNumber(['user', 'timeOff'])->name('staff.timeoff.destroy');
    });

    Route::middleware('staff:owner')->group(function () {
        Route::get('/diseno', [Admin\BrandingController::class, 'edit'])->name('branding.edit');
        Route::put('/diseno', [Admin\BrandingController::class, 'update'])->name('branding.update');
        Route::post('/diseno/actualizar-wallet', [Admin\BrandingController::class, 'refreshWallet'])->name('branding.wallet-refresh');

        Route::get('/promos', [Admin\PromoController::class, 'create'])->name('promos.create');
        Route::post('/promos', [Admin\PromoController::class, 'store'])->middleware('throttle:10,1')->name('promos.store');

        Route::get('/equipo', [Admin\StaffController::class, 'index'])->name('staff.index');
        Route::post('/equipo', [Admin\StaffController::class, 'store'])->middleware('throttle:20,10')->name('staff.store');
        Route::patch('/equipo/{user}/rol', [Admin\StaffController::class, 'updateRole'])->whereNumber('user')->middleware('recent.password')->name('staff.role');
        Route::delete('/equipo/{user}', [Admin\StaffController::class, 'destroy'])->whereNumber('user')->middleware('recent.password')->name('staff.destroy');
        Route::post('/equipo/{user}/enlace', [Admin\StaffController::class, 'reinvite'])->whereNumber('user')->name('staff.reinvite');
    });
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::post('/profile/cerrar-sesiones', [ProfileController::class, 'logoutOtherDevices'])->middleware('throttle:6,1')->name('profile.logout-others');
});

require __DIR__.'/auth.php';
