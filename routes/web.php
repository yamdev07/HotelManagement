<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AuthorizationController;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\CashierSessionController;
use App\Http\Controllers\ChartController;
use App\Http\Controllers\CheckInController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FacilityController;
use App\Http\Controllers\FrontendController;
use App\Http\Controllers\HousekeepingController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\Platform\HotelController as PlatformHotelController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RestaurantCategoryController;
use App\Http\Controllers\RestaurantController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\RoomStatusController;
use App\Http\Controllers\TransactionController;
use App\Http\Controllers\TransactionExtraController;
use App\Http\Controllers\TransactionRoomReservationController;
use App\Http\Controllers\TypeController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/
// ==================== LANDING PAGE SAAS (page d'accueil plateforme) ====================
// Accueil : nouvelle maquette (dark). L'ancienne version claire reste sur /v1.
// Accueil : landing publique. Un utilisateur DÉJÀ connecté est envoyé vers son
// espace (issue #195) · sauf s'il est en cours d'onboarding, pour qu'il puisse
// encore voir le site / se déconnecter (issue #156).
Route::get('/', function () {
    $u = auth()->user();
    if ($u) {
        if ($u->role === 'Super' && $u->hotel_id === null) {
            return redirect()->route('platform.hotels.index');
        }
        if ($u->hotel && ! $u->hotel->needsOnboarding()) {
            return redirect('/home');
        }
    }

    return view('landing-v2');
})->name('landing');
Route::view('/v1', 'landing')->name('landing.v1');
// Démo produit (parcours complet en 6 étapes)
Route::view('/demo', 'demo')->name('demo');
// Sécurité & données (réassurance)
Route::view('/securite', 'securite')->name('securite');
// Guide d'utilisation / documentation (accessible à tous)
Route::view('/guide', 'guide')->name('guide');

Route::get('/lang/{locale}', function (string $locale) {
    if (! in_array($locale, ['fr', 'en'])) {
        abort(400);
    }
    app()->setLocale($locale);
    session(['locale' => $locale]);

    return redirect()->back();
})->name('lang.switch');

// ==================== VITRINE PUBLIQUE PAR HÔTEL (multi-pages) ====================
Route::controller(\App\Http\Controllers\PublicSiteController::class)->group(function () {
    Route::get('/h/{slug}', 'show')->name('public.hotel');
    Route::get('/h/{slug}/reserver', 'availability')->name('public.hotel.availability');
    Route::get('/h/{slug}/reserver/{room}', 'booking')->name('public.hotel.booking');
    Route::post('/h/{slug}/reserver/{room}', 'storeBooking')->name('public.hotel.booking.store');
    Route::get('/h/{slug}/reservation/{transaction}/confirmee', 'bookingConfirmed')->name('public.hotel.booking.confirmed');
    Route::post('/h/{slug}/reservation/{transaction}/payer', 'payDeposit')->name('public.hotel.payment.pay');
    Route::get('/h/{slug}/reservation/{transaction}/retour', 'paymentReturn')->name('public.hotel.payment.return');
    Route::get('/h/{slug}/chambres', 'rooms')->name('public.hotel.rooms');
    Route::get('/h/{slug}/restaurant', 'restaurant')->name('public.hotel.restaurant');
    // Menu accessible au QR code (client non connecté).
    Route::get('/h/{slug}/menu', 'menuQr')->name('public.hotel.menu');
    Route::get('/h/{slug}/services', 'services')->name('public.hotel.services');
    Route::get('/h/{slug}/contact', 'contact')->name('public.hotel.contact');
    // Dépôt d'un avis client (limité pour éviter le spam).
    Route::post('/h/{slug}/avis', 'storeReview')->name('public.hotel.review.store')
        ->middleware('throttle:6,1');
});

// Assistant IA du back-office (app de gestion), réservé au personnel connecté.
Route::middleware(['auth', 'throttle:30,1'])->group(function () {
    Route::post('/assistant/chat', [\App\Http\Controllers\AssistantController::class, 'chat'])->name('assistant.chat');
    Route::post('/assistant/transcribe', [\App\Http\Controllers\AssistantController::class, 'transcribe'])->name('assistant.transcribe');
    Route::post('/assistant/execute', [\App\Http\Controllers\AssistantController::class, 'execute'])->name('assistant.execute');
});

// Flux iCal d'une chambre (export vers Booking.com / Airbnb), accès par jeton.
Route::get('/calendar/{token}.ics', [\App\Http\Controllers\IcalController::class, 'export'])
    ->name('ical.export');

// Pré-check-in en ligne du voyageur (accès par jeton, sans compte).
Route::get('/pre-checkin/{token}', [\App\Http\Controllers\OnlineCheckinController::class, 'show'])->name('public.checkin.show');
Route::post('/pre-checkin/{token}', [\App\Http\Controllers\OnlineCheckinController::class, 'store'])->name('public.checkin.store');

// ==================== INSCRIPTION SELF-SERVICE (essai gratuit) ====================
// PAS de middleware "guest" : un utilisateur déjà connecté doit quand même pouvoir
// ouvrir le formulaire et créer un nouvel établissement (sinon il était renvoyé
// vers son tableau de bord). À la création, il est connecté au nouveau compte.
Route::get('/inscription', [\App\Http\Controllers\RegisterHotelController::class, 'create'])->name('hotel.register');
Route::post('/inscription', [\App\Http\Controllers\RegisterHotelController::class, 'store'])->name('hotel.register.store');

// ==================== ROUTES FRONTEND (Site Vitrine de l'hôtel) ====================
Route::get('/vitrine', [FrontendController::class, 'home'])->name('frontend.home');
Route::get('/chambres', [FrontendController::class, 'rooms'])->name('frontend.rooms');
Route::get('/chambre/{id}', [FrontendController::class, 'roomDetails'])->name('frontend.room.details');
Route::get('/restaurant-vitrine', [FrontendController::class, 'restaurant'])->name('frontend.restaurant');
Route::get('/menu', [FrontendController::class, 'menuQr'])->name('frontend.menu.qr');
Route::get('/services', [FrontendController::class, 'services'])->name('frontend.services');
Route::get('/contact', [FrontendController::class, 'contact'])->name('frontend.contact');
Route::post('/contact/submit', [FrontendController::class, 'contactSubmit'])->name('frontend.contact.submit');
Route::post('/restaurant/reservation', [FrontendController::class, 'restaurantReservationStore'])
    ->name('restaurant.reservation.store');
Route::post('/reservation/request', [FrontendController::class, 'reservationRequest'])->name('frontend.reservation.request');
Route::get('/reservation', [FrontendController::class, 'reservationForm'])->name('frontend.reservation');
Route::post('/reservation/submit', [FrontendController::class, 'submitReservation'])->name('frontend.reservation.submit');

// Commande restaurant depuis la vitrine (public)
Route::post('/restaurant/orders', [RestaurantController::class, 'storeOrder'])->name('restaurant.orders.store');

// Vérifier si une chambre a un client actif (public)
Route::get('/api/restaurant/check-room', [RestaurantController::class, 'checkRoomGuest'])->name('restaurant.check-room');

// Activer/désactiver un plat = action staff (auth + rôles), pas publique.
Route::post('/restaurant/menus/{id}/toggle-status', [RestaurantController::class, 'toggleStatus'])
    ->name('restaurant.menus.toggle-status')
    ->middleware(['auth', 'checkrole:Super,Admin,Servant,Cuisiner']);

Route::get('/api/available-rooms', [FrontendController::class, 'availableRooms'])->name('api.available-rooms');

// ==================== ROUTES D'AUTHENTIFICATION ====================
// Un utilisateur DÉJÀ connecté ne doit pas atteindre le formulaire de connexion
// (sinon il peut se connecter à un AUTRE compte sans se déconnecter) · issue #183.
Route::get('/login', function () {
    return auth()->check()
        ? redirect()->route(\App\Helpers\Helper::homeRouteFor(auth()->user()))
        : view('auth.login');
})->name('login.index');
// Anti-force-brute : 10 tentatives / minute / IP.
Route::post('/login', [AuthController::class, 'login'])->name('login')->middleware('throttle:10,1');
Route::get('/register', function () {
    return auth()->check()
        ? redirect()->route(\App\Helpers\Helper::homeRouteFor(auth()->user()))
        : view('auth.register');
})->name('register.index');
Route::post('/register', [AuthController::class, 'register'])->name('register');

// ==================== ROUTE LOGOUT GLOBALE ====================
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// ==================== HÔTEL SUSPENDU (abonnement) ====================
Route::view('/compte-suspendu', 'errors.hotel-suspended')
    ->middleware('auth')
    ->name('hotel.suspended');

// ==================== MODULE NON INCLUS DANS LE PLAN ====================
// Page propre affichée à un membre du personnel (serveur, cuisinier, caissier...)
// quand son rôle vise un module non payé. Accessible à tout utilisateur connecté
// (aucun checkrole/plan.module qui rebouclerait) · issue #216 / abonnement.
Route::view('/fonctionnalite-indisponible', 'errors.module-unavailable')
    ->middleware('auth')
    ->name('module.unavailable');

// ==================== ONBOARDING (personnalisation initiale) ====================
Route::middleware(['auth', 'checkrole:Super,Admin'])->group(function () {
    Route::get('/bienvenue', [\App\Http\Controllers\OnboardingController::class, 'show'])->name('onboarding.show');
    Route::post('/bienvenue', [\App\Http\Controllers\OnboardingController::class, 'store'])->name('onboarding.store');
});

// ==================== RÉGLAGES DE L'ÉTABLISSEMENT (white-label) ====================
Route::middleware(['auth', 'checkrole:Super,Admin'])->group(function () {
    Route::get('/mon-etablissement', [\App\Http\Controllers\HotelSettingsController::class, 'edit'])->name('hotel.settings.edit');
    Route::put('/mon-etablissement', [\App\Http\Controllers\HotelSettingsController::class, 'update'])->name('hotel.settings.update');
    // Clôture définitive par le propriétaire (issue #191)
    Route::delete('/mon-etablissement/supprimer', [\App\Http\Controllers\HotelSettingsController::class, 'destroyAccount'])->name('hotel.account.destroy');
});

// ==================== CODES PROMO (réductions vitrine) ====================
Route::middleware(['auth', 'checkrole:Super,Admin'])->prefix('promos')->name('promo.')->group(function () {
    Route::get('/', [\App\Http\Controllers\PromoCodeController::class, 'index'])->name('index');
    Route::post('/', [\App\Http\Controllers\PromoCodeController::class, 'store'])->name('store');
    Route::post('/{promoCode}/toggle', [\App\Http\Controllers\PromoCodeController::class, 'toggle'])->name('toggle');
    Route::delete('/{promoCode}', [\App\Http\Controllers\PromoCodeController::class, 'destroy'])->name('destroy');
});

// ==================== AVIS CLIENTS (modération) ====================
Route::middleware(['auth', 'checkrole:Super,Admin,Manager'])->prefix('avis')->name('reviews.')->group(function () {
    Route::get('/', [\App\Http\Controllers\ReviewController::class, 'index'])->name('index');
    Route::post('/{review}/approve', [\App\Http\Controllers\ReviewController::class, 'approve'])->name('approve');
    Route::post('/{review}/reject', [\App\Http\Controllers\ReviewController::class, 'reject'])->name('reject');
    Route::post('/{review}/reply', [\App\Http\Controllers\ReviewController::class, 'reply'])->name('reply');
    Route::delete('/{review}', [\App\Http\Controllers\ReviewController::class, 'destroy'])->name('destroy');
});

// ==================== DASHBOARD REVENUS (pilotage financier) ====================
// Réservé au propriétaire (Admin) et à la Direction (Manager, via le middleware).
Route::middleware(['auth', 'checkrole:Super,Admin'])->group(function () {
    Route::get('/revenus', [\App\Http\Controllers\RevenueController::class, 'index'])->name('revenue.index');
});

// ==================== SYNCHRONISATION CALENDRIERS (OTA : Booking/Airbnb) ====================
Route::middleware(['auth', 'checkrole:Super,Admin'])->prefix('canaux')->name('channels.')->group(function () {
    Route::get('/', [\App\Http\Controllers\ChannelSyncController::class, 'index'])->name('index');
    Route::post('/chambre/{room}/calendrier', [\App\Http\Controllers\ChannelSyncController::class, 'storeFeed'])->name('feed.store');
    Route::delete('/calendrier/{feed}', [\App\Http\Controllers\ChannelSyncController::class, 'destroyFeed'])->name('feed.destroy');
    Route::post('/synchroniser', [\App\Http\Controllers\ChannelSyncController::class, 'syncNow'])->name('sync');
});

// ==================== ABONNEMENT / PAIEMENT EN LIGNE (FedaPay) ====================
// Accessible même si l'abonnement a expiré (régularisation), cf. EnsureHotelActive.
Route::middleware(['auth', 'checkrole:Super,Admin'])->group(function () {
    Route::get('/abonnement', [\App\Http\Controllers\BillingController::class, 'show'])->name('billing.show');
    Route::post('/abonnement/payer', [\App\Http\Controllers\BillingController::class, 'checkout'])->name('billing.checkout');
    Route::get('/abonnement/retour', [\App\Http\Controllers\BillingController::class, 'callback'])->name('billing.callback');
    Route::post('/abonnement/annuler-changement', [\App\Http\Controllers\BillingController::class, 'cancelChange'])->name('billing.cancelChange');
});

// ==================== PERSONNEL (l'hôtelier gère son équipe) · issue #180 ====================
Route::middleware(['auth', 'checkrole:Super,Admin'])->prefix('personnel')->name('staff.')->group(function () {
    Route::get('/', [\App\Http\Controllers\StaffController::class, 'index'])->name('index');
    Route::post('/', [\App\Http\Controllers\StaffController::class, 'store'])->name('store');
    Route::put('/{user}', [\App\Http\Controllers\StaffController::class, 'update'])->name('update');
    Route::post('/{user}/reinitialiser', [\App\Http\Controllers\StaffController::class, 'resetPassword'])->name('reset');
    Route::delete('/{user}', [\App\Http\Controllers\StaffController::class, 'destroy'])->name('destroy');
});

// ==================== DASHBOARD SUPER-ADMIN PLATEFORME ====================
Route::middleware(['auth', 'checkrole:Super'])->prefix('platform')->name('platform.')->group(function () {
    Route::get('/hotels', [PlatformHotelController::class, 'index'])->name('hotels.index');
    Route::get('/hotels/create', [PlatformHotelController::class, 'create'])->name('hotels.create');
    Route::post('/hotels', [PlatformHotelController::class, 'store'])->name('hotels.store');
    Route::get('/hotels/{hotel}', [PlatformHotelController::class, 'show'])->name('hotels.show');
    Route::get('/hotels/{hotel}/edit', [PlatformHotelController::class, 'edit'])->name('hotels.edit');
    Route::put('/hotels/{hotel}', [PlatformHotelController::class, 'update'])->name('hotels.update');
    Route::patch('/hotels/{hotel}/toggle', [PlatformHotelController::class, 'toggleActive'])->name('hotels.toggle');
    Route::post('/hotels/{hotel}/renew', [PlatformHotelController::class, 'renew'])->name('hotels.renew');
    Route::delete('/hotels/{hotel}', [PlatformHotelController::class, 'destroy'])->name('hotels.destroy');
});

// ==================== ROUTE LOGOUT URGENCE ====================
Route::get('/logout-now', function () {
    try {
        $userName = auth()->check() ? auth()->user()->name : 'Utilisateur';

        \Illuminate\Support\Facades\Auth::logout();
        session()->flush();
        session()->invalidate();
        session()->regenerateToken();

        \Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget('laravel_session'));
        \Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget('XSRF-TOKEN'));

        return redirect('/login')->with('success', __('flash.logout_success_route').' '.$userName.' !');

    } catch (\Exception $e) {
        return redirect('/login')->with('error', 'Erreur de déconnexion: '.$e->getMessage());
    }
})->name('logout.now');

// ==================== FORGOT PASSWORD ====================
Route::group(['middleware' => 'guest'], function () {
    Route::get('/forgot-password', fn () => view('auth.passwords.email'))->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->name('password.email');
    Route::get('/reset-password/{token}', fn (string $token) => view('auth.reset-password', [
        'token' => $token,
        'email' => request('email'), // pré-rempli depuis le lien reçu par email (issue #151)
    ]))->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update');
});

// ==================== ROUTES D'AUTORISATION ====================
Route::prefix('authorization')->name('authorization.')->middleware('auth')->group(function () {
    Route::get('/request/{action}/{id?}', [AuthorizationController::class, 'requestForm'])->name('request.form');
    Route::post('/request', [AuthorizationController::class, 'submitRequest'])->name('request.submit');
    Route::post('/approve', [AuthorizationController::class, 'approve'])->name('approve');
    Route::get('/pending', [AuthorizationController::class, 'pendingRequests'])->name('pending')
        ->middleware('checkrole:Super,Admin');
});

// ==================== ROUTES SUPER ADMIN SEULEMENT ====================
Route::group(['middleware' => ['auth', 'checkrole:Super']], function () {
    Route::resource('user', UserController::class);

    // Routes supplémentaires pour la gestion des utilisateurs
    Route::prefix('user')->name('user.')->group(function () {
        // Réinitialisation du mot de passe
        Route::post('/{user}/reset-password', [UserController::class, 'resetPassword'])
            ->name('password.reset');

        // Activation/désactivation du compte
        Route::patch('/{user}/toggle-status', [UserController::class, 'toggleStatus'])
            ->name('toggle.status');

        // Journal d'activités de l'utilisateur
        Route::get('/{user}/activity', [UserController::class, 'activity'])
            ->name('activity');

        // Export des utilisateurs
        Route::get('/export', [UserController::class, 'export'])
            ->name('export');
    });
});

// ==================== ROUTES ADMIN + RÉCEPTIONNISTES (AVEC RESTRICTIONS) ====================
Route::group(['middleware' => ['auth', 'checkrole:Super,Admin,Receptionist,Servant,Cuisiner', 'admin.restrict', 'receptionist.restrict']], function () {

    // ==================== IMAGES ====================
    Route::post('/room/{room}/image/upload', [ImageController::class, 'store'])->name('image.store')
        ->middleware('checkrole:Super,Admin');
    Route::delete('/image/{image}', [ImageController::class, 'destroy'])->name('image.destroy')
        ->middleware('checkrole:Super,Admin');

    // ==================== ROUTE RACCOURCIE ====================
    Route::get('/createIdentity', function () {
        return redirect()->route('transaction.reservation.createIdentity');
    })->name('quick.createIdentity')
        ->middleware('checkrole:Super,Admin,Receptionist');

    // ==================== RÉSERVATIONS (ACCESSIBLE AUX RÉCEPTIONNISTES) ====================
    Route::prefix('transaction/reservation')->name('transaction.reservation.')->middleware('checkrole:Super,Admin,Receptionist')->group(function () {
        // {customer?} : quand on revient en arrière modifier le client déjà saisi,
        // on le repasse pour l'ÉDITER au lieu d'en créer un doublon (issue #189).
        Route::get('/createIdentity/{customer?}', [TransactionRoomReservationController::class, 'createIdentity'])->name('createIdentity');
        Route::get('/pickFromCustomer', [TransactionRoomReservationController::class, 'pickFromCustomer'])->name('pickFromCustomer');
        Route::post('/search-by-email', [TransactionRoomReservationController::class, 'searchByEmail'])->name('searchByEmail');
        Route::post('/storeCustomer', [TransactionRoomReservationController::class, 'storeCustomer'])->name('storeCustomer');
        Route::get('/{customer}/viewCountPerson', [TransactionRoomReservationController::class, 'viewCountPerson'])->name('viewCountPerson');
        Route::get('/{customer}/chooseRoom', [TransactionRoomReservationController::class, 'chooseRoom'])->name('chooseRoom');
        Route::get('/{customer}/{room}/{from}/{to}/confirmation', [TransactionRoomReservationController::class, 'confirmation'])->name('confirmation');
        Route::post('/{customer}/{room}/payDownPayment', [TransactionRoomReservationController::class, 'payDownPayment'])->name('payDownPayment');
        Route::get('/customer/{customer}/reservations', [TransactionRoomReservationController::class, 'showCustomerReservations'])->name('customerReservations');
        Route::get('/api/checkouts-today', [TransactionRoomReservationController::class, 'getRoomsBeingCheckedOutToday'])
            ->name('api.checkouts-today');
        Route::post('/api/check-room-availability', [TransactionRoomReservationController::class, 'checkRoomAvailabilityToday'])
            ->name('api.check-room-availability');
        Route::post('/create-waiting', [TransactionRoomReservationController::class, 'createWaitingReservation'])
            ->name('create-waiting')
            ->middleware('checkrole:Super,Admin,Receptionist');
        Route::get('/{customer}/with-checkouts', [TransactionRoomReservationController::class, 'showAvailableRoomsWithCheckouts'])
            ->name('with-checkouts');
    });

    // ==================== CLIENTS (ACCESSIBLE AUX RÉCEPTIONNISTES) ====================
    Route::resource('customer', CustomerController::class);

    // Suppression nécessite autorisation pour réceptionnistes
    Route::delete('/customer/{customer}', [CustomerController::class, 'destroy'])->name('customer.destroy')
        ->middleware('checkrole:Super,Admin');

    // ==================== TYPES DE CHAMBRES ====================
    Route::prefix('type')->name('type.')->group(function () {
        // Routes CRUD complètes pour admins
        Route::middleware('checkrole:Super,Admin')->group(function () {
            Route::get('/create', [TypeController::class, 'create'])->name('create');
            Route::post('/', [TypeController::class, 'store'])->name('store');
            Route::get('/{type}/edit', [TypeController::class, 'edit'])->name('edit');
            Route::put('/{type}', [TypeController::class, 'update'])->name('update');
            Route::delete('/{type}', [TypeController::class, 'destroy'])->name('destroy');
        });

        // Routes de lecture pour tous (admins et réceptionnistes)
        Route::get('/', [TypeController::class, 'index'])->name('index');

        // IMPORTANT: La route show DOIT être définie APRÈS les routes spécifiques
        Route::get('/{type}', [TypeController::class, 'show'])->name('show');
    });

    // ==================== CHAMBRES ====================
    Route::prefix('room')->name('room.')->group(function () {
        // Routes CRUD complètes pour admins - TOUTES AVANT LA ROUTE {room}
        Route::middleware('checkrole:Super,Admin')->group(function () {
            // La route create DOIT être la première
            Route::get('/create', [RoomController::class, 'create'])->name('create');
            Route::post('/', [RoomController::class, 'store'])->name('store');
            Route::get('/{room}/edit', [RoomController::class, 'edit'])->name('edit');
            Route::put('/{room}', [RoomController::class, 'update'])->name('update');
            Route::delete('/{room}', [RoomController::class, 'destroy'])->name('destroy');

            // === NOUVELLES ROUTES POUR MAINTENANCE ===
            Route::post('/{room}/maintenance-toggle', [RoomController::class, 'toggleMaintenance'])
                ->name('maintenance.toggle');
            Route::get('/{room}/status-history', [RoomController::class, 'statusHistory'])
                ->name('status.history');
            Route::post('/sync-statuses', [RoomController::class, 'syncStatuses'])
                ->name('sync.statuses');
            // =========================================
        });

        // Routes de lecture pour tous (admins et réceptionnistes)
        Route::get('/', [RoomController::class, 'index'])->name('index');

        Route::post('/{room}/mark-dirty', [RoomController::class, 'markAsDirty'])
            ->name('mark-dirty')
            ->middleware('checkrole:Super,Admin,Housekeeping');

        Route::post('/{room}/mark-clean', [RoomController::class, 'markAsClean'])
            ->name('mark-clean')
            ->middleware('checkrole:Super,Admin,Housekeeping');

        // IMPORTANT: La route show DOIT être définie EN DERNIER
        Route::get('/{room}', [RoomController::class, 'show'])->name('show');
    });
    // ==================== STATUTS DE CHAMBRES ====================
    // Seulement pour admins
    Route::resource('roomstatus', RoomStatusController::class)->middleware('checkrole:Super,Admin');

    // ==================== TRANSACTIONS (ACCESSIBLE AUX RÉCEPTIONNISTES) ====================
    Route::prefix('transaction')->name('transaction.')->middleware('checkrole:Super,Admin,Receptionist')->group(function () {
        // Routes CRUD complètes SANS paramètres d'abord
        Route::get('/', [TransactionController::class, 'index'])->name('index');
        Route::get('/create', [TransactionController::class, 'create'])->name('create');
        Route::post('/', [TransactionController::class, 'store'])->name('store');

        // Routes avec segments supplémentaires AVANT la route générique {transaction}
        Route::get('/export/{type}', [TransactionController::class, 'export'])->name('export')
            ->middleware('checkrole:Super,Admin');

        // Groupe pour les routes avec paramètre {transaction} et segments supplémentaires
        Route::prefix('{transaction}')->group(function () {
            // === ROUTES LATE CHECKOUT ET EARLY CHECKOUT ===
            Route::post('/late-checkout', [TransactionController::class, 'lateCheckout'])
                ->name('late-checkout')
                ->middleware('checkrole:Super,Admin,Receptionist');

            // ✅ AJOUTEZ ICI LA ROUTE EARLY CHECKOUT
            Route::post('/early-checkout', [TransactionController::class, 'earlyCheckout'])
                ->name('early-checkout')
                ->middleware('checkrole:Super,Admin,Receptionist');

            // ✅ AJOUTEZ ICI LA ROUTE POUR VÉRIFIER LA POSSIBILITÉ D'EARLY CHECKOUT
            Route::get('/check-early-checkout', [TransactionController::class, 'checkEarlyCheckoutPossibility'])
                ->name('check-early-checkout')
                ->middleware('checkrole:Super,Admin,Receptionist');

            // Routes avec segments supplémentaires
            Route::get('/edit', [TransactionController::class, 'edit'])->name('edit')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::get('/invoice', [TransactionController::class, 'invoice'])->name('invoice')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::get('/history', [TransactionController::class, 'history'])->name('history')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::get('/extend', [TransactionController::class, 'extend'])->name('extend')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::post('/extend', [TransactionController::class, 'processExtend'])->name('extend.process')
                ->middleware('checkrole:Super,Admin,Receptionist');

            // Gestion des statuts
            Route::put('/update-status', [TransactionController::class, 'updateStatus'])->name('updateStatus')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::post('/arrived', [TransactionController::class, 'markAsArrived'])->name('mark-arrived')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::post('/departed', [TransactionController::class, 'markAsDeparted'])->name('mark-departed')
                ->middleware('checkrole:Super,Admin,Receptionist');

            // API/AJAX
            Route::get('/check-payment', [TransactionController::class, 'checkPaymentStatus'])->name('check-payment')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::get('/can-complete', [TransactionController::class, 'checkIfCanComplete'])->name('can-complete')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::get('/check-availability', [TransactionController::class, 'checkAvailability'])->name('checkAvailability')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::get('/details', [TransactionController::class, 'showDetails'])->name('showDetails')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::get('/late-checkout-status', [TransactionController::class, 'lateCheckoutStatus'])->name('late-checkout-status')
                ->middleware('checkrole:Super,Admin,Receptionist');

            // RESTful routes
            Route::put('/', [TransactionController::class, 'update'])->name('update')
                ->middleware('checkrole:Super,Admin,Receptionist');

            // Remise commerciale (prix négocié) : autorisée par la Policy update
            Route::post('/discount', [TransactionController::class, 'applyDiscount'])->name('discount')
                ->middleware('checkrole:Super,Admin,Receptionist');

            // Annulation : tout le personnel de l'hôtel
            Route::delete('/cancel', [TransactionController::class, 'cancel'])->name('cancel')
                ->middleware('checkrole:Super,Admin,Receptionist,Cashier,Housekeeping,Servant,Cuisiner');

            // Suppression : admin uniquement
            Route::delete('/', [TransactionController::class, 'destroy'])->name('destroy')
                ->middleware('checkrole:Super,Admin');

            // Restauration seulement pour admins
            Route::post('/restore', [TransactionController::class, 'restore'])->name('restore')
                ->middleware('checkrole:Super,Admin');

            // IMPORTANT: La route show DOIT ÊTRE ICI, DANS LE GROUPE
            Route::get('/', [TransactionController::class, 'show'])->name('show')
                ->middleware('checkrole:Super,Admin,Receptionist');

            // ── COMPTE SÉJOUR (facture temps réel) ──
            Route::get('/compte-sejour', [TransactionController::class, 'compteSejour'])
                ->name('compte-sejour')
                ->middleware('checkrole:Super,Admin,Receptionist');

            // ── EXTRAS (minibar, lessive, services) ──
            Route::post('/extras', [TransactionExtraController::class, 'store'])
                ->name('extras.store')
                ->middleware('checkrole:Super,Admin,Receptionist');
            Route::delete('/extras/{extra}', [TransactionExtraController::class, 'destroy'])
                ->name('extras.destroy')
                ->middleware('checkrole:Super,Admin,Receptionist');
        });
    });
    // ==================== ÉQUIPEMENTS ====================
    // Seulement pour admins
    Route::resource('facility', FacilityController::class)->middleware('checkrole:Super,Admin');

    // ==================== PAIEMENTS (ACCESSIBLE AUX RÉCEPTIONNISTES) ====================
    Route::prefix('payments')->name('payments.')->group(function () {
        Route::get('/', [PaymentController::class, 'index'])->name('index');

        Route::post('/{payment}/mark-paid', [PaymentController::class, 'markAsPaid'])
            ->name('mark-paid')
            ->middleware('checkrole:Super,Admin,Receptionist');

        Route::get('/{payment}/details', [PaymentController::class, 'getDetails'])->name('details');

        // Routes avec paramètre {payment}
        Route::prefix('{payment}')->group(function () {
            Route::get('/invoice', [PaymentController::class, 'invoice'])->name('invoice');

            // Annulation nécessite autorisation
            Route::delete('/cancel', [PaymentController::class, 'cancel'])->name('cancel')
                ->middleware('checkrole:Super,Admin');

            // Restauration et export seulement pour admins
            Route::middleware('checkrole:Super,Admin')->group(function () {
                Route::post('/restore', [PaymentController::class, 'restore'])->name('restore');
                Route::post('/expire', [PaymentController::class, 'markAsExpired'])->name('expire');
            });
        });

        // Export seulement pour admins
        Route::get('/export', [PaymentController::class, 'export'])->name('export')
            ->middleware('checkrole:Super,Admin');
    });

    // ==================== PAIEMENTS POUR TRANSACTIONS ====================
    Route::prefix('transaction/{transaction}/payment')->name('transaction.payment.')->middleware('checkrole:Super,Admin,Receptionist')->group(function () {
        Route::get('/create', [PaymentController::class, 'create'])->name('create');
        Route::post('/store', [PaymentController::class, 'store'])->name('store');
        Route::get('/check-status', [PaymentController::class, 'checkTransactionStatus'])->name('check-status');
        Route::get('/force-sync', [PaymentController::class, 'forceSync'])->name('force-sync');
    });

    // ==================== ALIAS PAIEMENTS ====================
    Route::get('/payment', [PaymentController::class, 'index'])->name('payment.index')
        ->middleware('checkrole:Super,Admin,Receptionist');
    Route::get('/payment/{payment}/invoice', [PaymentController::class, 'invoice'])->name('payment.invoice')
        ->middleware('checkrole:Super,Admin,Receptionist');

    // ==================== CHARTS ====================
    Route::get('/get-dialy-guest-chart-data', [ChartController::class, 'dailyGuestPerMonth']);
    Route::get('/get-dialy-guest/{year}/{month}/{day}', [ChartController::class, 'dailyGuest'])->name('chart.dailyGuest');

});

// ==================== CAISSE ====================
// Groupe AUTONOME (issue #216) : le rôle Cashier doit pouvoir y accéder. Ces
// routes étaient imbriquées dans un groupe dont le checkrole excluait Cashier,
// donc le parent refusait le caissier AVANT d'atteindre /dashboard -> boucle de
// redirection ("site inaccessible") à la connexion. On sort le groupe et on
// ajoute Cashier au checkrole (mêmes autres middlewares qu'avant).
Route::middleware(['auth', 'checkrole:Super,Admin,Receptionist,Servant,Cuisiner,Cashier', 'admin.restrict', 'receptionist.restrict'])
    ->prefix('cashier')->name('cashier.')->group(function () {
        // Routes sans paramètres d'abord
        Route::get('/sessions', [CashierSessionController::class, 'index'])->name('sessions.index');
        Route::get('/sessions/create', [CashierSessionController::class, 'create'])->name('sessions.create');
        Route::post('/sessions', [CashierSessionController::class, 'store'])->name('sessions.store');
        Route::get('/live-stats', [CashierSessionController::class, 'liveStats'])->name('live-stats');

        // Routes avec paramètre {cashierSession}
        Route::prefix('sessions/{cashierSession}')->group(function () {
            Route::get('/', [CashierSessionController::class, 'show'])->name('sessions.show');
            Route::put('/close', [CashierSessionController::class, 'close'])->name('sessions.close');

            Route::delete('/', [CashierSessionController::class, 'destroy'])->name('sessions.destroy')
                ->middleware('checkrole:Super,Admin,Receptionist,Servant,Cuisiner');

            Route::get('/report', [CashierSessionController::class, 'report'])->name('sessions.report');
        });

        // Autres routes
        Route::get('/daily-report', [CashierSessionController::class, 'dailyReport'])->name('daily-report');
        Route::get('/dashboard', [CashierSessionController::class, 'dashboard'])
            ->name('dashboard')
            ->middleware('checkrole:Receptionist,Admin,Super,Cashier');
        Route::get('/current-session', [CashierSessionController::class, 'getCurrentSession'])->name('current-session');
        Route::get('/session-summary', [CashierSessionController::class, 'sessionSummary'])->name('session-summary');
    });

// ==================== DASHBOARD (RESTEINT) ====================
Route::prefix('dashboard')->name('dashboard.')->middleware('checkrole:Super,Admin,Manager,Housekeeping,Receptionist')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('index');
    Route::get('/data', [DashboardController::class, 'getDashboardData'])->name('data');
    Route::get('/stats', [DashboardController::class, 'updateStats'])->name('stats');
    Route::get('/debug', [DashboardController::class, 'debug'])->name('debug');
});

// ==================== ROUTES POUR TOUS LES UTILISATEURS AUTHENTIFIÉS ====================
Route::group(['middleware' => ['auth', 'checkrole:Super,Admin,Manager,Customer,Housekeeping,Receptionist,Servant,Cuisiner']], function () {

    Route::get('/home', function () {
        $user = auth()->user();
        if ($user->role === 'Customer') {
            return redirect()->route('transaction.myReservations');
        }
        if ($user->role === 'Servant' || $user->role === 'Cuisiner') {
            return redirect()->route('cashier.dashboard');
        }

        return redirect()->route('dashboard.index');
    })->name('home');

    // ==================== ACTIVITY LOG ====================
    Route::prefix('activity')->name('activity.')->group(function () {
        Route::get('/', [ActivityController::class, 'index'])->name('index');
        Route::get('/all', [ActivityController::class, 'all'])->name('all');
        Route::get('/export/{format?}', [ActivityController::class, 'export'])->name('export');
        Route::post('/cleanup', [ActivityController::class, 'cleanup'])->name('cleanup');
        Route::get('/statistics', [ActivityController::class, 'statistics'])->name('statistics');

        // Routes avec paramètre {id}
        Route::prefix('{id}')->group(function () {
            Route::get('/', [ActivityController::class, 'show'])->name('show');
            Route::get('/details', [ActivityController::class, 'getDetails'])->name('details');
        });
    });

    // ==================== NOTIFICATIONS ====================
    Route::get('/notification', [NotificationsController::class, 'index'])->name('notification.index');
    Route::get('/mark-all-as-read', [NotificationsController::class, 'markAllAsRead'])->name('notification.markAllAsRead');
    Route::get('/notification-to/{id}', [NotificationsController::class, 'routeTo'])->name('notification.routeTo');

    // ==================== PROFIL ====================
    Route::prefix('profile')->name('profile.')->group(function () {
        // Routes sans paramètres d'abord
        Route::get('/', [ProfileController::class, 'index'])->name('index');
        Route::get('/edit', [ProfileController::class, 'edit'])->name('edit');
        Route::put('/update', [ProfileController::class, 'update'])->name('update');
        Route::post('/update-info', [ProfileController::class, 'updateInfo'])->name('update.info');
        Route::post('/update-password', [ProfileController::class, 'updatePassword'])->name('update.password');
        Route::post('/update-avatar', [ProfileController::class, 'updateAvatar'])->name('update.avatar');

        // Route show en dernier
        Route::get('/{user?}', function ($user = null) {
            if ($user) {
                return app()->make(UserController::class)->show($user);
            }

            return redirect()->route('profile.index');
        })->name('profile.show');
    });

    // ==================== RAPPORTS (module premium : Pro & Business) ====================
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index')
        ->middleware('plan.module:reports');

    // ==================== RÉSERVATIONS CLIENTS ====================
    Route::get('/my-reservations', [TransactionController::class, 'myReservations'])->name('transaction.myReservations')
        ->middleware('checkrole:Customer');

    Route::get('/my-transaction/{transaction}', [TransactionController::class, 'show'])->name('transaction.show.customer')
        ->middleware('checkrole:Customer');

    // ==================== RESTAURANT (module premium : Pro & Business) ====================
    Route::prefix('restaurant')->name('restaurant.')->middleware('plan.module:restaurant')->group(function () {
        // Routes sans paramètres d'abord
        Route::get('/', [RestaurantController::class, 'index'])->name('index');
        Route::get('/orders', [RestaurantController::class, 'orders'])->name('orders');
        // Route::post('/orders', [RestaurantController::class, 'storeOrder'])->name('orders.store'); // Déplacée en public

        // Routes avec paramètre {id}
        Route::prefix('orders/{id}')->group(function () {
            Route::get('/', [RestaurantController::class, 'showOrder'])->name('orders.show');
            Route::get('/invoice', [RestaurantController::class, 'printInvoice'])->name('orders.invoice');
            Route::put('/', [RestaurantController::class, 'updateOrder'])->name('orders.update');
            Route::post('/status', [RestaurantController::class, 'updateOrder'])->name('orders.status');
            Route::put('/cancel', [RestaurantController::class, 'cancelOrder'])->name('orders.cancel');
            Route::post('/update-customer-name', [RestaurantController::class, 'updateCustomerName'])->name('orders.update-customer-name');
        });

        // API AJAX
        Route::get('/api/customers', [RestaurantController::class, 'getCustomers'])->name('api.customers');
        Route::get('/api/menus', [RestaurantController::class, 'getMenus'])->name('api.menus');

        // Gestion des menus et catégories seulement pour admins et servants
        Route::middleware('checkrole:Super,Admin,Receptionist,Servant,Cuisiner')->group(function () {
            Route::get('/create', [RestaurantController::class, 'create'])->name('create');
            Route::post('/store', [RestaurantController::class, 'store'])->name('store');
            Route::get('/menus/{id}/edit', [RestaurantController::class, 'edit'])->name('menus.edit');
            Route::put('/menus/{id}', [RestaurantController::class, 'update'])->name('menus.update');
            Route::delete('/menus/{id}', [RestaurantController::class, 'destroy'])->name('menus.destroy');

            // Catégories (Singulier comme demandé)
            Route::get('/categorie', [RestaurantCategoryController::class, 'index'])->name('categories.index');
            Route::post('/categorie', [RestaurantCategoryController::class, 'store'])->name('categories.store');
            Route::put('/categorie/{id}', [RestaurantCategoryController::class, 'update'])->name('categories.update');
            Route::delete('/categorie/{id}', [RestaurantCategoryController::class, 'destroy'])->name('categories.destroy');
        });

        // Suivi des ventes, Super, Admin
        Route::middleware('checkrole:Super,Admin')->group(function () {
            Route::get('/sales', [RestaurantController::class, 'sales'])->name('sales');
        });
    });
});

// ==================== DISPONIBILITÉ DES CHAMBRES ====================
Route::group(['middleware' => ['auth', 'checkrole:Super,Admin,Customer,Housekeeping,Receptionist,Servant,Cuisiner']], function () {
    Route::prefix('availability')->name('availability.')->group(function () {
        // Routes sans paramètres d'abord
        Route::get('/dashboard', [AvailabilityController::class, 'dashboard'])->name('dashboard');
        Route::get('/search', [AvailabilityController::class, 'search'])->name('search');
        Route::get('/calendar', [AvailabilityController::class, 'calendar'])->name('calendar');
        Route::get('/inventory', [AvailabilityController::class, 'inventory'])->name('inventory');

        // Routes avec paramètre {room}
        Route::prefix('room/{room}')->group(function () {
            Route::get('/', [AvailabilityController::class, 'roomDetail'])->name('room.detail');
            Route::get('/conflicts', [AvailabilityController::class, 'showConflicts'])->name('room.conflicts');
        });

        // Réserver sans conflit - avec restrictions
        Route::post('/reserve-without-conflict', [AvailabilityController::class, 'reserveWithoutConflict'])
            ->name('reserve.without.conflict')
            ->middleware('checkrole:Super,Admin,Receptionist');

        // API AJAX
        Route::get('/check-availability', [AvailabilityController::class, 'checkAvailability'])->name('check.availability');
        Route::get('/calendar-cell-details', [AvailabilityController::class, 'calendarCellDetails'])->name('calendar.cell.details');

        // Export seulement pour admins
        Route::post('/export', [AvailabilityController::class, 'export'])->name('export')
            ->middleware('checkrole:Super,Admin');
    });
});

// ==================== CHECK-IN (CORRIGÉ - VERSION FINALE) ====================

// Toutes les routes checkin regroupées sous un même préfixe
Route::prefix('checkin')->name('checkin.')->middleware(['auth'])->group(function () {

    // Routes de lecture (GET) - Accessibles à plusieurs rôles
    Route::get('/', [CheckInController::class, 'index'])->name('index')
        ->middleware('checkrole:Super,Admin,Receptionist,Housekeeping');

    Route::get('/search', [CheckInController::class, 'search'])->name('search')
        ->middleware('checkrole:Super,Admin,Receptionist,Housekeeping');

    Route::get('/availability/check', [CheckInController::class, 'checkAvailability'])->name('availability')
        ->middleware('checkrole:Super,Admin,Receptionist,Housekeeping');

    // ✅ ROUTE DIRECT CHECKIN (celle que vous cherchez)
    Route::get('/direct', [CheckInController::class, 'directCheckIn'])->name('direct')
        ->middleware('checkrole:Super,Admin,Receptionist');

    // Route pour traiter le direct checkin
    Route::post('/process-direct-checkin', [CheckInController::class, 'processDirectCheckIn'])->name('process-direct-checkin')
        ->middleware('checkrole:Super,Admin,Receptionist');

    // Route show avec paramètre
    Route::get('/{transaction}', [CheckInController::class, 'show'])->name('show')
        ->middleware('checkrole:Super,Admin,Receptionist,Housekeeping');

    // Routes POST avec paramètre
    Route::post('/{transaction}', [CheckInController::class, 'store'])->name('store')
        ->middleware('checkrole:Super,Admin,Receptionist');

    Route::post('/{transaction}/quick', [CheckInController::class, 'quickCheckIn'])->name('quick')
        ->middleware('checkrole:Super,Admin,Receptionist');
});

// Dashboard checkin (hors du groupe car c'est un dashboard général)
Route::get('/checkin-dashboard', [DashboardController::class, 'checkinDashboard'])
    ->name('checkin.dashboard')
    ->middleware(['auth', 'checkrole:Super,Admin,Receptionist']);

// ==================== HOUSEKEEPING POUR RÉCEPTION ====================
Route::prefix('housekeeping')->name('housekeeping.')->middleware(['auth', 'checkrole:Super,Admin,Housekeeping,Receptionist', 'plan.module:housekeeping'])->group(function () {
    // Dashboard et listes
    Route::get('/', [HousekeepingController::class, 'index'])->name('index');
    Route::get('/dashboard', [HousekeepingController::class, 'index'])->name('dashboard');
    Route::get('/to-clean', [HousekeepingController::class, 'toClean'])->name('to-clean');
    Route::get('/quick-list/{status}', [HousekeepingController::class, 'quickList'])->name('quick-list');

    // ✅ AJOUTER CES NOUVELLES ROUTES POUR VOIR LES CHECK-IN/OUT
    Route::get('/checkins', [HousekeepingController::class, 'viewCheckins'])->name('checkins')
        ->middleware('checkrole:Super,Admin,Housekeeping,Receptionist');

    Route::get('/checkouts', [HousekeepingController::class, 'viewCheckouts'])->name('checkouts')
        ->middleware('checkrole:Super,Admin,Housekeeping,Receptionist');

    Route::get('/today-schedule', [HousekeepingController::class, 'todaySchedule'])->name('today-schedule')
        ->middleware('checkrole:Super,Admin,Housekeeping,Receptionist');

    Route::get('/room/{room}/status', [HousekeepingController::class, 'roomStatus'])->name('room.status')
        ->middleware('checkrole:Super,Admin,Housekeeping,Receptionist');

    Route::get('/occupied-rooms', [HousekeepingController::class, 'occupiedRooms'])->name('occupied-rooms')
        ->middleware('checkrole:Super,Admin,Housekeeping,Receptionist');

    // Routes pour les statistiques en lecture seule
    Route::get('/stats/checkins-today', [HousekeepingController::class, 'checkinsToday'])->name('stats.checkins-today')
        ->middleware('checkrole:Super,Admin,Housekeeping,Receptionist');

    Route::get('/stats/checkouts-today', [HousekeepingController::class, 'checkoutsToday'])->name('stats.checkouts-today')
        ->middleware('checkrole:Super,Admin,Housekeeping,Receptionist');

    Route::post('/room/{room}/clean', [HousekeepingController::class, 'cleanRoom'])
        ->name('clean-room')
        ->middleware('checkrole:Super,Admin,Housekeeping');

    Route::post('/room/{room}/mark-cleaned', [HousekeepingController::class, 'markAsCleaned'])
        ->name('mark-cleaned')
        ->middleware('checkrole:Super,Admin,Housekeeping');

    // Rapports et statistiques
    Route::get('/reports', [HousekeepingController::class, 'reports'])->name('reports');
    Route::get('/daily-report', [HousekeepingController::class, 'dailyReport'])->name('daily-report');
    Route::post('/daily-report/notes', [HousekeepingController::class, 'saveDailyNotes'])->name('daily-report.notes');
    Route::get('/stats', [HousekeepingController::class, 'stats'])->name('stats');
    Route::get('/schedule', [HousekeepingController::class, 'schedule'])->name('schedule');
    Route::get('/monthly-stats', [HousekeepingController::class, 'monthlyStats'])->name('monthly-stats');

    // Maintenance et inspections
    Route::get('/maintenance', [HousekeepingController::class, 'maintenance'])->name('maintenance');
    Route::get('/inspections', [HousekeepingController::class, 'inspections'])->name('inspections');

    // Mobile
    Route::get('/mobile', [HousekeepingController::class, 'mobile'])->name('mobile');
    Route::get('/scan', [HousekeepingController::class, 'scan'])->name('scan');
    Route::post('/scan/process', [HousekeepingController::class, 'processScan'])->name('scan.process');

    // API pour scan mobile
    Route::post('/api/scan', [HousekeepingController::class, 'scanApi'])->name('api.scan.process');

    // Routes avec paramètre {room}
    Route::prefix('room/{room}')->group(function () {
        // Actions seulement pour housekeeping staff
        Route::middleware('checkrole:Super,Admin,Housekeeping')->group(function () {
            Route::post('/start-cleaning', [HousekeepingController::class, 'startCleaning'])->name('start-cleaning');
            Route::post('/finish-cleaning', [HousekeepingController::class, 'finishCleaning'])->name('finish-cleaning');
            Route::post('/mark-inspection', [HousekeepingController::class, 'markInspection'])->name('mark-inspection');
            Route::post('/mark-maintenance', [HousekeepingController::class, 'markMaintenance'])->name('mark-maintenance');
            Route::post('/complete-inspection', [HousekeepingController::class, 'completeInspection'])->name('complete-inspection');
            Route::get('/maintenance-form', [HousekeepingController::class, 'showMaintenanceForm'])->name('maintenance-form');
            Route::post('/end-maintenance', [HousekeepingController::class, 'endMaintenance'])->name('end-maintenance');
        });

        // Gestion avancée seulement pour admins
        Route::middleware('checkrole:Super,Admin')->group(function () {
            Route::post('/assign-cleaner', [HousekeepingController::class, 'assignCleaner'])->name('assign-cleaner');
            Route::post('/update-priority', [HousekeepingController::class, 'updatePriority'])->name('update-priority');
        });
    });

    // Export seulement pour admins
    Route::post('/export', [HousekeepingController::class, 'export'])->name('export')
        ->middleware('checkrole:Super,Admin');
});

// ==================== ROUTES HOUSEKEEPING SUPPLÉMENTAIRES ====================
Route::middleware(['auth', 'checkrole:Super,Admin,Housekeeping,Receptionist'])->group(function () {
    // API pour mobile
    Route::post('/housekeeping/api/scan', [HousekeepingController::class, 'scanApi'])
        ->name('housekeeping.api.scan');

    // Route alternative pour finish-cleaning
    Route::post('/housekeeping/room/{room}/finish', [HousekeepingController::class, 'finishCleaning'])
        ->name('housekeeping.finish');

    // Routes de test
    Route::get('/housekeeping/test/auto-mark', function () {
        $controller = new HousekeepingController;
        $count = $controller->autoMarkDirtyRooms();

        return back()->with('success', __('flash.rooms_marked_dirty', ['count' => $count]));
    })->name('housekeeping.test.auto-mark')
        ->middleware('checkrole:Super,Admin');
});

// ==================== HOUSEKEEPING STAFF SEULEMENT ====================
Route::group(['middleware' => ['auth', 'checkrole:Super,Admin,Housekeeping']], function () {
    // Routes déjà définies ci-dessus
});

// ==================== ROUTE ADMIN ====================
Route::get('/admin', function () {
    if (auth()->user()->role === 'Customer') {
        return redirect()->route('transaction.myReservations');
    }

    return redirect()->route('dashboard.index');
})->name('admin');

// ==================== STATISTIQUES RÉCEPTIONNISTES ====================
Route::group(['middleware' => ['auth', 'checkrole:Super,Admin,Receptionist']], function () {
    Route::prefix('receptionist')->name('receptionist.')->group(function () {
        Route::get('/stats', [App\Http\Controllers\ReceptionistSessionController::class, 'getPersonalStats'])
            ->name('stats');
        Route::get('/history', [App\Http\Controllers\ReceptionistSessionController::class, 'getSessionHistory'])
            ->name('history');
        Route::get('/session/{id}', [App\Http\Controllers\ReceptionistSessionController::class, 'getSessionDetails'])
            ->name('session.details');
    });
});

// ==================== ROUTES DEBUG ====================
if (env('APP_DEBUG', false)) {
    Route::get('/test-delete-customer/{id}', function ($id) {
        try {
            $customer = \App\Models\Customer::find($id);
            if (! $customer) {
                return 'Customer not found';
            }

            $customerName = $customer->name;
            if ($customer->user) {
                $customer->user->delete();
            }
            $customer->delete();

            return redirect('customer')->with('success', 'Test delete successful: '.$customerName);
        } catch (\Exception $e) {
            return 'Error: '.$e->getMessage();
        }
    })->name('test.delete.customer');

    Route::get('/test-route/{id}', function ($id) {
        return response()->json([
            'id' => $id,
            'route_exists' => Route::has('transaction.extend'),
            'url' => route('transaction.extend', $id),
            'all_routes' => collect(Route::getRoutes())->map(function ($route) {
                return [
                    'uri' => $route->uri(),
                    'name' => $route->getName(),
                    'methods' => $route->methods(),
                ];
            })->filter(function ($route) {
                return str_contains($route['uri'], 'transaction');
            })->values(),
        ]);
    })->name('test.route');

    Route::get('/test-email-check/{email}', function ($email) {
        $customer = \App\Models\Customer::where('email', $email)->first();
        if ($customer) {
            return response()->json([
                'exists' => true,
                'customer' => [
                    'name' => $customer->name,
                    'email' => $customer->email,
                    'phone' => $customer->phone,
                    'reservation_count' => $customer->transactions()->count(),
                ],
            ]);
        }

        return response()->json(['exists' => false]);
    });

    Route::get('/debug-routes', function () {
        $routes = collect(Route::getRoutes())->map(function ($route) {
            return [
                'method' => implode('|', $route->methods()),
                'uri' => $route->uri(),
                'name' => $route->getName(),
                'action' => $route->getActionName(),
            ];
        });

        return response()->json($routes);
    });

    Route::get('/test-status/{id}', function ($id) {
        $transaction = \App\Models\Transaction::find($id);
        if (! $transaction) {
            return 'Transaction not found';
        }

        return response()->json([
            'id' => $transaction->id,
            'status' => $transaction->status,
            'status_label' => $transaction->status_label,
            'status_color' => $transaction->status_color,
            'status_icon' => $transaction->status_icon,
            'check_in' => $transaction->check_in,
            'check_out' => $transaction->check_out,
            'is_reservation' => $transaction->isReservation(),
            'is_active' => $transaction->isActive(),
            'is_completed' => $transaction->isCompleted(),
            'is_cancelled' => $transaction->isCancelled(),
            'can_be_cancelled' => $transaction->canBeCancelled(),
            'is_fully_paid' => $transaction->isFullyPaid(),
            'total_price' => $transaction->getTotalPrice(),
            'total_paid' => $transaction->getTotalPayment(),
            'remaining' => $transaction->getRemainingPayment(),
        ]);
    });

    Route::get('/test-auto-status', function () {
        \Artisan::call('transactions:update-statuses');

        return response()->json([
            'output' => \Artisan::output(),
            'success' => true,
        ]);
    })->name('test.auto-status');

    Route::get('/test-payment-validation/{id}', function ($id) {
        $transaction = \App\Models\Transaction::find($id);
        if (! $transaction) {
            return response()->json(['error' => 'Transaction not found'], 404);
        }

        return response()->json([
            'transaction_id' => $transaction->id,
            'can_complete' => $transaction->isFullyPaid(),
            'total_price' => $transaction->getTotalPrice(),
            'total_paid' => $transaction->getTotalPayment(),
            'remaining' => $transaction->getRemainingPayment(),
            'payment_rate' => $transaction->getPaymentRate(),
            'test_scenarios' => [
                'should_block_completed' => ! $transaction->isFullyPaid() && $transaction->status === 'active',
                'should_allow_completed' => $transaction->isFullyPaid() && $transaction->status === 'active',
            ],
        ]);
    });

    Route::get('/test-availability/{roomId}', function ($roomId) {
        $room = \App\Models\Room::find($roomId);
        if (! $room) {
            return response()->json(['error' => 'Room not found'], 404);
        }

        $checkIn = now()->format('Y-m-d');
        $checkOut = now()->addDays(2)->format('Y-m-d');

        return response()->json([
            'room_id' => $room->id,
            'room_number' => $room->number,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'is_available' => $room->isAvailableForPeriod($checkIn, $checkOut),
            'room_status' => $room->room_status_id,
            'is_occupied_today' => $room->isOccupiedOnDate(now()),
            'next_available_date' => $room->next_available_date,
            'available_periods' => $room->getAvailablePeriods(now(), now()->addDays(30), 1),
        ]);
    });

    Route::get('/test-checkin/{transactionId}', function ($transactionId) {
        $transaction = \App\Models\Transaction::find($transactionId);
        if (! $transaction) {
            return response()->json(['error' => 'Transaction not found'], 404);
        }

        return response()->json([
            'transaction_id' => $transaction->id,
            'customer' => $transaction->customer->name,
            'room' => $transaction->room->number,
            'check_in_date' => $transaction->check_in->format('Y-m-d'),
            'check_out_date' => $transaction->check_out->format('Y-m-d'),
            'status' => $transaction->status,
            'can_be_checked_in' => $transaction->canBeCheckedIn(),
            'can_be_checked_out' => $transaction->canBeCheckedOut(),
            'is_fully_paid' => $transaction->isFullyPaid(),
            'actual_check_in' => $transaction->actual_check_in,
            'actual_check_out' => $transaction->actual_check_out,
            'room_availability' => $transaction->room->isAvailableForPeriod(
                $transaction->check_in,
                $transaction->check_out,
                $transaction->id
            ),
        ]);
    });

    Route::get('/test-permissions', function () {
        $user = auth()->user();
        if (! $user) {
            return 'Non connecté';
        }

        $tests = [
            'admin_cannot_delete' => route('transaction.destroy', 1),
            'receptionist_cannot_access_users' => route('user.index'),
            'housekeeping_read_only' => route('room.edit', 1),
        ];

        return view('test-permissions', [
            'user' => $user,
            'tests' => $tests,
        ]);
    })->middleware('auth');

    Route::get('/test-simple-conflicts/{room}', [AvailabilityController::class, 'showConflictsSimple'])
        ->name('test.simple.conflicts');

    Route::get('/test-receptionist-access', function () {
        $user = auth()->user();
        if (! $user) {
            return 'Non connecté';
        }

        $routes = [
            'transaction.index' => Route::has('transaction.index'),
            'transaction.create' => Route::has('transaction.create'),
            'restaurant.index' => Route::has('restaurant.index'),
            'housekeeping.index' => Route::has('housekeeping.index'),
            'customer.index' => Route::has('customer.index'),
            'availability.dashboard' => Route::has('availability.dashboard'),
        ];

        return response()->json([
            'user_role' => $user->role,
            'routes' => $routes,
            'can_access_transaction' => in_array($user->role, ['Super', 'Admin', 'Receptionist']),
            'can_access_restaurant' => in_array($user->role, ['Super', 'Admin', 'Receptionist', 'Customer', 'Housekeeping']),
            'can_access_housekeeping_view' => in_array($user->role, ['Super', 'Admin', 'Receptionist', 'Housekeeping']),
        ]);
    })->middleware('auth');
}

// ==================== ROUTE D'URGENCE ====================
Route::get('/force-logout-all', function () {
    \Illuminate\Support\Facades\Auth::logout();
    session()->flush();
    session()->invalidate();
    session()->regenerateToken();
    \Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget('laravel_session'));
    \Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget('XSRF-TOKEN'));

    return redirect('/login')->with('success', __('flash.logout_forced'));
});

// ==================== API POUR RECHERCHE DE CLIENTS ====================
Route::middleware(['auth', 'checkrole:Super,Admin,Receptionist'])->group(function () {
    Route::get('/api/customers', [CustomerController::class, 'apiSearch'])->name('api.customers.search');

});

// ==================== FALLBACK FICHIERS STORAGE (logos, images) ====================
// Sur hébergement mutualisé (FTP), le lien symbolique public/storage casse souvent :
// les images tombent alors sur le Route::fallback (redirection login) au lieu d'être servies.
// Cette route sert directement le fichier depuis le disque "public" si le symlink est absent.
// Quand le symlink existe, le serveur web sert l'image et cette route n'est jamais atteinte.
Route::get('/storage/{path}', function (string $path) {
    $disk = \Illuminate\Support\Facades\Storage::disk('public');

    abort_if(str_contains($path, '..') || ! $disk->exists($path), 404);

    return response()->file($disk->path($path), [
        'Cache-Control' => 'public, max-age=604800',
    ]);
})->where('path', '.*')->name('storage.file');

// ==================== ROUTE FALLBACK ====================
Route::fallback(function () {
    if (auth()->check()) {
        if (auth()->user()->role === 'Customer') {
            return redirect()->route('transaction.myReservations')->with('error', __('flash.page_not_found'));
        }

        return redirect()->route('dashboard.index')->with('error', __('flash.page_not_found'));
    }

    return redirect()->route('login.index')->with('error', __('flash.page_not_found_login'));
});
