<?php
// routes/web.php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Auth\EmailCheckController;
use App\Http\Controllers\Auth\SponsorCheckController;
use App\Http\Controllers\Auth\RegisteredUserController; 
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\MemberAssistantController;
use App\Http\Controllers\UserPackageController;
use App\Http\Controllers\NetworkController;
use App\Http\Controllers\RankController;
use App\Http\Controllers\MyPvController;
use App\Http\Controllers\WalletController;
use App\Http\Controllers\WishlistController;
use App\Http\Controllers\WithdrawalController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\CommissionTriggerController;
use App\Http\Controllers\CommissionController;
use App\Http\Controllers\CommissionDashboardController;
use App\Http\Controllers\KycController;
use App\Http\Controllers\QuestionController;
use App\Http\Controllers\PublicationController;
use App\Http\Controllers\ServicesController;
use App\Http\Controllers\Auth\SocialiteController;
use App\Http\Controllers\WebhookController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ActivationController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\PackageController as AdminPackageController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\AdminOrderController;
use App\Http\Controllers\Admin\CommissionController as AdminCommissionController;
use App\Http\Controllers\Admin\CommissionPeriodController as AdminCommissionPeriodController;
use App\Http\Controllers\Admin\WalletController as AdminWalletController;
use App\Http\Controllers\Admin\WithdrawalController as AdminWithdrawalController;
use App\Http\Controllers\Admin\MemberTrashController as AdminMemberTrashController;
use App\Http\Controllers\Admin\RankController as AdminRankController;
use App\Http\Controllers\Admin\KycController as AdminKycController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\SettingController as AdminSettingController;
use App\Http\Controllers\Admin\ActivationController as AdminActivationController;

use App\Http\Controllers\LegalController;

use App\Http\Controllers\Admin\AdminPVController;
use App\Http\Controllers\Admin\AdminPVImportController;

// Controllers Cashier
use App\Http\Controllers\Cashier\CashierController;
use App\Http\Controllers\Cashier\CashierCaisseController;
use App\Http\Controllers\Cashier\OfflineBonusController;
use App\Http\Controllers\Cashier\GuichetWithdrawalController;

use App\Http\Controllers\Cashier\PvDistributionController;
use App\Http\Controllers\Admin\AdminCashierController;

// Admin POS Reports Controller
use App\Http\Controllers\Admin\AdminPOSReportController;

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Admin\AdminCommissionHistoryController;

use App\Http\Controllers\Cashier\ConsultationController;


// ============================================================
// ROUTES PUBLIQUES
// ============================================================

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::get('/a-propos', [\App\Http\Controllers\SitePageController::class, 'about'])->name('site.about');
Route::get('/offre', [\App\Http\Controllers\SitePageController::class, 'offer'])->name('site.offer');
Route::get('/remuneration', [\App\Http\Controllers\SitePageController::class, 'remuneration'])->name('site.remuneration');
Route::get('/contact', [\App\Http\Controllers\SitePageController::class, 'contact'])->name('contact');
Route::post('/contact', [\App\Http\Controllers\ContactMessageController::class, 'store'])
    ->middleware('throttle:contact')
    ->name('contact.store');

// Sponsor & Email check (AJAX)
Route::get('/check-email', [EmailCheckController::class, 'check'])->name('check.email');
Route::get('/check-sponsor', [SponsorCheckController::class, 'check'])->name('check.sponsor');

// NOUVELLE ROUTE : Vérification du code sponsor au format 51XXXX
Route::post('/check-sponsor-code', [RegisteredUserController::class, 'checkSponsorCode'])
    ->name('check.sponsor.code');

// Produits (publics)
Route::get('/products', [ProductController::class, 'index'])->name('products.index');
Route::get('/products/search', [ProductController::class, 'search'])->name('products.search');
Route::get('/products/{slug}', [ProductController::class, 'show'])->name('products.show');

// Paiements (publics)
Route::get('/payment/success', [PaymentController::class, 'success'])->name('payment.success');
Route::get('/payment/cancel', [PaymentController::class, 'cancel'])->name('payment.cancel');

// ============================================================
// ACTIVATION DE COMPTE (PUBLIC)
// ============================================================
Route::get('/activate/{code}', [ActivationController::class, 'activateWithLink'])->name('activate.account');

// ============================================================
// PAGES LEGALES
// ============================================================
Route::view('/privacy-policy', 'pages.privacy-policy')->name('privacy-policy');
Route::view('/terms-of-service', 'pages.terms-of-service')->name('terms-of-service');
Route::view('/cookie-policy', 'pages.cookie-policy')->name('cookie-policy');

// ============================================================
// WEBHOOKS (PUBLIC) - Sans CSRF
// ============================================================
Route::prefix('webhook')->group(function () {
    // FlexPay retiré du flux actif (410).
    Route::post('/flexpay', [WebhookController::class, 'flexpay'])
        ->name('webhook.flexpay')
        ->withoutMiddleware(['csrf']);

    // OPTGateway — signature t=,v1= (docs.optgateway.com)
    Route::post('/optgateway', [WebhookController::class, 'optgateway'])
        ->middleware('webhook.optgateway')
        ->name('webhook.optgateway')
        ->withoutMiddleware(['csrf']);

    Route::post('/crypto', [WebhookController::class, 'crypto'])
        ->middleware('webhook.verify:crypto')
        ->name('webhook.crypto')
        ->withoutMiddleware(['csrf']);

    // Signature Binance = openssl_verify (pas le HMAC générique webhook.verify)
    Route::post('/binancepay', [WebhookController::class, 'binancepay'])
        ->middleware('webhook.binance')
        ->name('webhook.binancepay')
        ->withoutMiddleware(['csrf']);

    Route::post('/mobile-money', [WebhookController::class, 'mobileMoney'])
        ->middleware('webhook.verify:mobile_money')
        ->name('webhook.mobile-money')
        ->withoutMiddleware(['csrf']);

    Route::post('/payment', [WebhookController::class, 'payment'])
        ->middleware('webhook.verify:payment')
        ->name('webhook.payment')
        ->withoutMiddleware(['csrf']);
});

// ============================================================
// WISHLIST
// ============================================================
Route::middleware(['auth', 'active'])->prefix('wishlist')->name('wishlist.')->group(function () {
    Route::get('/', [WishlistController::class, 'index'])->name('index');
    Route::post('/add/{product}', [WishlistController::class, 'add'])->name('add');
    Route::delete('/remove/{product}', [WishlistController::class, 'remove'])->name('remove');
    Route::post('/toggle/{product}', [WishlistController::class, 'toggle'])->name('toggle');
});

// ============================================================
// NOTIFICATIONS
// ============================================================
Route::middleware(['auth', 'active'])->prefix('notifications')->name('notifications.')->group(function () {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::post('/mark-all-read', [NotificationController::class, 'markAllRead'])->name('mark-all-read');
    Route::post('/mark-action-feedback-read', [NotificationController::class, 'markActionFeedbackRead'])->name('mark-action-feedback-read');
    Route::delete('/selected', [NotificationController::class, 'destroySelected'])->name('destroy-selected');
    Route::delete('/', [NotificationController::class, 'destroyAll'])->name('destroy-all');
    Route::get('/{id}/open', [NotificationController::class, 'openLinked'])->name('open');
    Route::get('/{id}', [NotificationController::class, 'show'])->name('show');
    Route::post('/{id}/mark-as-read', [NotificationController::class, 'markAsRead'])->name('mark-read');
    Route::delete('/{id}', [NotificationController::class, 'destroy'])->name('destroy');
});

// ============================================================
// ROUTES AUTHENTIFIEES (Utilisateur)
// ============================================================
Route::middleware(['auth', 'active'])->group(function () {

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/stats', [DashboardController::class, 'apiStats'])->name('dashboard.stats');
    Route::get('/dashboard/chart', [DashboardController::class, 'chartData'])->name('dashboard.chart');
    Route::get('/view-as-member', [DashboardController::class, 'viewAsMember'])
        ->middleware('role:admin')
        ->name('view-as-member');

    // ============================================================
    // PROFIL
    // ============================================================
    Route::prefix('profile')->name('profile.')->group(function () {
        Route::get('/', [ProfileController::class, 'index'])->name('index');
        Route::get('/settings', [ProfileController::class, 'settings'])->name('settings');
        Route::get('/password', [ProfileController::class, 'password'])->name('password');
        Route::get('/referral', [ProfileController::class, 'referral'])->name('referral');
        Route::get('/about', [ProfileController::class, 'about'])->name('about');
        Route::get('/help', [ProfileController::class, 'help'])->name('help');
        Route::get('/assistant', [MemberAssistantController::class, 'index'])->name('assistant');
        Route::get('/assistant/search', [MemberAssistantController::class, 'search'])->name('assistant.search');
        Route::put('/', [ProfileController::class, 'update'])->name('update');
        Route::post('/avatar', [ProfileController::class, 'updateAvatar'])->name('update-avatar');
        Route::delete('/avatar', [ProfileController::class, 'deleteAvatar'])->name('delete-avatar');
        Route::put('/password', [ProfileController::class, 'updatePassword'])->name('update-password');
        Route::delete('/', [ProfileController::class, 'destroy'])->name('destroy');
        Route::get('/google/link', [ProfileController::class, 'linkGoogle'])->name('google.link');
    });

    // ============================================================
    // ABONNEMENTS (PACKAGES)
    // ============================================================
    Route::prefix('subscriptions')->name('subscriptions.')->group(function () {
        Route::get('/', [UserPackageController::class, 'index'])->name('index');
        Route::post('/buy', [UserPackageController::class, 'buy'])->name('buy');
        Route::post('/upgrade', [UserPackageController::class, 'upgrade'])->name('upgrade');
    });

    // ============================================================
    // RESEAU (NETWORK/GENEALOGY)
    // ============================================================
    Route::prefix('network')->name('network.')->group(function () {
        Route::get('/', [NetworkController::class, 'index'])->name('index');
        Route::get('/show/{id}', [NetworkController::class, 'show'])->name('show')->whereNumber('id');
        Route::get('/tree', [NetworkController::class, 'treeData'])->name('tree');
        Route::get('/downlines', [NetworkController::class, 'downlines'])->name('downlines');
        Route::get('/search', [NetworkController::class, 'search'])->name('search');
        Route::get('/stats', [NetworkController::class, 'apiStats'])->name('stats');
        Route::get('/children/{id}', [NetworkController::class, 'getChildren'])->name('children');
    });

    // ============================================================
    // GRADES (RANKS)
    // ============================================================
    Route::prefix('rank')->name('rank.')->group(function () {
        Route::get('/', [RankController::class, 'index'])->name('index');
        Route::get('/leaderboard', [RankController::class, 'leaderboard'])->name('leaderboard');
        Route::get('/progress', [RankController::class, 'apiProgress'])->name('progress');
    });

    // ============================================================
    // PV MEMBRE (historique personnel)
    // ============================================================
    Route::get('/my-pv', [MyPvController::class, 'index'])->name('my-pv.index');

    // ============================================================
    // PORTEFEUILLE (WALLET)
    // ============================================================
    Route::prefix('wallet')->name('wallet.')->group(function () {
        Route::get('/', [WalletController::class, 'index'])->name('index');
        Route::get('/transactions', [WalletController::class, 'transactions'])->name('transactions');
        Route::get('/transactions/{id}', [WalletController::class, 'showTransaction'])->name('transactions.show');
        Route::get('/export', [WalletController::class, 'export'])->name('export');
        Route::get('/deposit', [WalletController::class, 'deposit'])->name('deposit');
        Route::post('/deposit', [WalletController::class, 'storeDeposit'])->name('deposit.store');
        Route::post('/deposits/{transaction}/cancel', [WalletController::class, 'cancelDeposit'])
            ->name('deposits.cancel');
        Route::post('/refunds/{transaction}/dismiss', [WalletController::class, 'dismissRefund'])
            ->name('refunds.dismiss');
        Route::post('/withdrawals/{transaction}/cancel', [WalletController::class, 'cancelWithdrawalTransaction'])
            ->name('withdrawals.cancel');
        Route::get('/balance', [WalletController::class, 'apiBalance'])->name('balance');
    });

    // ============================================================
    // RETRAITS (WITHDRAWALS)
    // ============================================================
    Route::prefix('withdrawal')->name('withdrawal.')->group(function () {
        Route::get('/', [WithdrawalController::class, 'index'])->name('index');
        Route::post('/', [WithdrawalController::class, 'store'])->name('store');
        Route::get('/{id}', [WithdrawalController::class, 'show'])->name('show');
        Route::post('/{id}/cancel', [WithdrawalController::class, 'cancel'])->name('cancel');
    });

    // ============================================================
    // KYC
    // ============================================================
    Route::prefix('kyc')->name('kyc.')->group(function () {
        Route::get('/', [KycController::class, 'index'])->name('index');
        Route::get('/create', [KycController::class, 'create'])->name('create');
        Route::post('/', [KycController::class, 'store'])->name('store');
        Route::get('/status', [KycController::class, 'getStatus'])->name('status');
    });

    // ============================================================
    // SERVICES (hub membre)
    // ============================================================
    Route::get('/services', [ServicesController::class, 'index'])->name('services.index');

    // ============================================================
    // SUPERVISION — questions & publications
    // ============================================================
    Route::resource('questions', QuestionController::class)->except(['edit', 'update']);
    Route::post('questions/{question}/answer', [QuestionController::class, 'answer'])
        ->name('questions.answer')
        ->middleware('role:admin|it_manager');
    Route::post('questions/{question}/messages', [QuestionController::class, 'storeMessage'])
        ->name('questions.messages.store');

    Route::resource('publications', PublicationController::class);
    // POST dédié pour l’édition en XHR/multipart (évite un _method PUT perdu → store).
    Route::post('publications/{publication}/update', [PublicationController::class, 'update'])
        ->name('publications.update.post');
    Route::delete('publications/media/{media}', [PublicationController::class, 'deleteMedia'])
        ->name('publications.media.destroy');

    // Site officiel — messages visiteurs (admin + it_manager)
    Route::prefix('site-management')->name('site-management.')->middleware('supervision')->group(function () {
        Route::get('/contacts', [\App\Http\Controllers\SiteContactController::class, 'index'])->name('contacts.index');
        Route::get('/contacts/{contactMessage}', [\App\Http\Controllers\SiteContactController::class, 'show'])->name('contacts.show');
        Route::patch('/contacts/{contactMessage}', [\App\Http\Controllers\SiteContactController::class, 'update'])->name('contacts.update');
        Route::delete('/contacts/{contactMessage}', [\App\Http\Controllers\SiteContactController::class, 'destroy'])->name('contacts.destroy');
    });

    // Tableau de bord Responsable IT
    Route::prefix('it-manager')->name('it-manager.')->middleware('role:it_manager|admin')->group(function () {
        Route::get('/', [\App\Http\Controllers\ItManager\DashboardController::class, 'index'])->name('dashboard');

        Route::prefix('activity-register')->name('activity-register.')->group(function () {
            Route::get('/', [\App\Http\Controllers\ItManager\ActivityRegisterController::class, 'index'])->name('index');
            Route::get('/day/{date?}', [\App\Http\Controllers\ItManager\ActivityRegisterController::class, 'show'])
                ->where('date', '[0-9]{4}-[0-9]{2}-[0-9]{2}')
                ->name('show');
            Route::get('/lookup-member', [\App\Http\Controllers\ItManager\ActivityRegisterController::class, 'lookupMember'])->name('lookup-member');
            Route::post('/', [\App\Http\Controllers\ItManager\ActivityRegisterController::class, 'store'])->name('store');
            Route::patch('/entries/{entry}', [\App\Http\Controllers\ItManager\ActivityRegisterController::class, 'update'])->name('entries.update');
            Route::delete('/entries/{entry}', [\App\Http\Controllers\ItManager\ActivityRegisterController::class, 'destroy'])->name('entries.destroy');
        });

        Route::get('/follow-up', [\App\Http\Controllers\ItManager\FollowUpController::class, 'index'])->name('follow-up.index');
        Route::post('/follow-up', [\App\Http\Controllers\ItManager\FollowUpController::class, 'store'])->name('follow-up.store');
        Route::get('/follow-up/global-pdf', [\App\Http\Controllers\ItManager\FollowUpController::class, 'exportGlobalPdf'])->name('follow-up.global-pdf');
        Route::get('/follow-up/entries/{entry}/edit', [\App\Http\Controllers\ItManager\FollowUpController::class, 'editEntry'])->name('follow-up.entry.edit');
        Route::get('/follow-up/members/{member}', [\App\Http\Controllers\ItManager\FollowUpController::class, 'show'])->name('follow-up.show');
        Route::patch('/follow-up/members/{member}/date', [\App\Http\Controllers\ItManager\FollowUpController::class, 'updateDate'])->name('follow-up.update-date');
        Route::get('/members', [\App\Http\Controllers\ItManager\MembersController::class, 'index'])->name('members.index');

        Route::get('/site-pages', [\App\Http\Controllers\ItManager\SitePagesController::class, 'edit'])->name('site-pages.edit');
        Route::put('/site-pages', [\App\Http\Controllers\ItManager\SitePagesController::class, 'update'])->name('site-pages.update');

        Route::get('/faq', [\App\Http\Controllers\ItManager\FaqController::class, 'edit'])->name('faq.edit');
        Route::put('/faq', [\App\Http\Controllers\ItManager\FaqController::class, 'update'])->name('faq.update');

        Route::get('/announcements', [\App\Http\Controllers\ItManager\AnnouncementController::class, 'create'])->name('announcements.create');
        Route::post('/announcements', [\App\Http\Controllers\ItManager\AnnouncementController::class, 'store'])->name('announcements.store');

        Route::get('/media', [\App\Http\Controllers\ItManager\MediaController::class, 'index'])->name('media.index');
        Route::post('/media', [\App\Http\Controllers\ItManager\MediaController::class, 'store'])->name('media.store');
        Route::delete('/media', [\App\Http\Controllers\ItManager\MediaController::class, 'destroy'])->name('media.destroy');
    });

    // ============================================================
    // RAPPORTS
    // ============================================================
    Route::prefix('report')->name('report.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/earnings', [ReportController::class, 'earnings'])->name('earnings');
        Route::get('/network', [ReportController::class, 'network'])->name('network');
        Route::get('/export', [ReportController::class, 'export'])->name('export');
        Route::get('/downline', [ReportController::class, 'downline'])->name('downline');
        Route::get('/downline/network', [ReportController::class, 'downlineNetworkShow'])->name('downline.network');
        Route::get('/downline/network/pdf', [ReportController::class, 'downlineNetworkPdf'])->name('downline.network.pdf');
        Route::get('/downline/{period}', [ReportController::class, 'downlineShow'])
            ->where('period', '[0-9]{4}-[0-9]{2}')
            ->name('downline.show');
        Route::get('/downline/{period}/pdf', [ReportController::class, 'downlinePdf'])
            ->where('period', '[0-9]{4}-[0-9]{2}')
            ->name('downline.pdf');
    });

    // ============================================================
    // PANIER (CART) - Utilisateur
    // ============================================================
    Route::prefix('cart')->name('cart.')->group(function () {
        Route::get('/', [CartController::class, 'index'])->name('index');
        Route::get('/count', [CartController::class, 'count'])->name('count');
        Route::post('/add', [CartController::class, 'add'])->name('add');
        Route::post('/add-package', [CartController::class, 'addPackage'])->name('add-package');
        Route::delete('/remove/{id}', [CartController::class, 'remove'])->name('remove');
        Route::put('/update', [CartController::class, 'update'])->name('update');
        Route::delete('/clear', [CartController::class, 'clear'])->name('clear');
        Route::post('/checkout', [CartController::class, 'checkout'])->name('checkout');
    });

    // ============================================================
    // PAIEMENTS
    // ============================================================
    Route::post('/payment/process', [PaymentController::class, 'process'])->name('payment.process');
    Route::post('/payment/mobile', [PaymentController::class, 'initierPaiement'])->name('payment.mobile');
    Route::get('/payment/status/{reference}', [PaymentController::class, 'verifierStatut'])->name('payment.status');

    // ============================================================
    // COMMANDES (ORDERS) - Routes utilisateur
    // ============================================================
    Route::prefix('orders')->name('orders.')->group(function () {
        Route::get('/', [OrderController::class, 'index'])->name('index');
        Route::get('/{order}', [OrderController::class, 'show'])->name('show');
        Route::post('/{order}/cancel', [OrderController::class, 'cancel'])->name('cancel');
        Route::get('/invoice/{order}', [OrderController::class, 'invoice'])->name('invoice');
        Route::get('/invoice/{order}/download', [OrderController::class, 'downloadInvoice'])->name('invoice.download');
    });

    // ============================================================
    // COMMISSIONS
    // ============================================================
    Route::prefix('commissions')->name('commissions.')->group(function () {
        Route::get('/', [CommissionController::class, 'index'])->name('index');
        Route::get('/stats', [CommissionController::class, 'stats'])->name('stats');
        Route::get('/dashboard', [CommissionDashboardController::class, 'index'])->name('dashboard');
        Route::get('/export', [CommissionController::class, 'export'])->name('export');
        Route::get('/levels', [CommissionController::class, 'getLevelCommissions'])->name('levels');
        Route::get('/{id}/json', [CommissionController::class, 'getJsonDetails'])->name('json.details');
        Route::get('/export-pdf', [CommissionController::class, 'exportPdf'])->name('export-pdf');
        Route::get('/{id}', [CommissionController::class, 'show'])->name('show');
    });

    // ============================================================
    // ACTIVATION DE COMPTE (AUTHENTIFIE)
    // ============================================================
    Route::prefix('activate')->name('activate.')->group(function () {
        Route::get('/', [ActivationController::class, 'index'])->name('index');
        Route::post('/code', [ActivationController::class, 'activateWithCode'])
            ->middleware('throttle:6,1')
            ->name('code');
        Route::post('/package', [ActivationController::class, 'activateWithPackage'])->name('package');
        Route::post('/resend', [ActivationController::class, 'resendCode'])->name('resend');
        Route::post('/request-admin', [ActivationController::class, 'requestAdminActivation'])->name('request-admin');
    });

}); // FIN DU GROUPE auth, active

// ============================================================
// ROUTES CASHIER
// ============================================================
Route::middleware(['auth', 'active'])->prefix('cashier')->name('cashier.')->group(function () {
    
    // Dashboard
    Route::get('/dashboard', [CashierController::class, 'dashboard'])->name('dashboard');
    
    // POS - Vente directe (un seul produit)
    Route::get('/pos', [CashierController::class, 'pos'])->name('pos');
    Route::get('/pos/sale/{product}', [CashierController::class, 'posSale'])->name('pos.sale');
    Route::post('/pos/order', [CashierController::class, 'createOrder'])->name('pos.order');
    Route::post('/pos/multi-order', [CashierController::class, 'createMultiOrder'])->name('pos.multi-order');
    Route::get('/product/find/{id}', [CashierController::class, 'findProduct'])->name('product.find');
    Route::get('/product/find-by-sku/{sku}', [CashierController::class, 'findProductBySku'])->name('product.find-by-sku');
    
    // Panier multi-produits
    Route::post('/cart/add', [CashierController::class, 'addToCart'])->name('cart.add');
    Route::post('/cart/portion', [CashierController::class, 'updateCartPortion'])->name('cart.portion');
    Route::post('/cart/price-tier', [CashierController::class, 'updateCartPriceTier'])->name('cart.price-tier');
    Route::post('/cart/clear', [CashierController::class, 'clearCart'])->name('cart.clear');
    Route::get('/checkout', [CashierController::class, 'checkout'])->name('checkout');
    Route::post('/checkout/order', [CashierController::class, 'createCheckoutOrder'])->name('checkout.order');
    
    // Commandes
    Route::get('/orders', [CashierController::class, 'orders'])->name('orders');
    Route::get('/orders/{id}', [CashierController::class, 'showOrder'])->name('orders.show');
    Route::get('/orders/invoice/{id}', [CashierController::class, 'invoice'])->name('orders.invoice');
    Route::get('/orders/invoice/{id}/print', [CashierController::class, 'printInvoice'])->name('orders.invoice.print');
    Route::post('/orders/{id}/cancel', [CashierController::class, 'cancelOrder'])->name('orders.cancel');
    Route::post('/orders/{id}/request-cancellation', [CashierController::class, 'requestCancellation'])->name('orders.request-cancellation');
    
    // Clients
    Route::get('/customers', [CashierController::class, 'customers'])->name('customers');
    Route::get('/customers/search', [CashierController::class, 'searchCustomer'])->name('customers.search');
    Route::post('/customers', [CashierController::class, 'createCustomer'])->name('customers.store');
    Route::get('/customers/{id}', [CashierController::class, 'showCustomer'])->name('customers.show');

    Route::get('/workflow-pending-counts', [\App\Http\Controllers\WorkflowPendingCountController::class, 'cashier'])
        ->name('workflow-pending-counts');

    // Consultations
    Route::get('/consultations', [ConsultationController::class, 'index'])->name('consultations.index');
    Route::get('/consultations/create', [ConsultationController::class, 'create'])->name('consultations.create');
    Route::post('/consultations', [ConsultationController::class, 'store'])->name('consultations.store');
    Route::get('/consultations/{consultation}', [ConsultationController::class, 'show'])->name('consultations.show');
    Route::post('/consultations/{consultation}/checkout-selection', [ConsultationController::class, 'checkoutSelection'])->name('consultations.checkout-selection');
    Route::post('/consultations/{consultation}/cancel-checkout', [ConsultationController::class, 'cancelCheckout'])->name('consultations.cancel-checkout');
    Route::get('/consultations/{consultation}/print', [ConsultationController::class, 'print'])->name('consultations.print');
    Route::get('/consultations/{consultation}/print/pdf', [ConsultationController::class, 'printPdf'])->name('consultations.print.pdf');
    
    // Membres
    Route::get('/members', [CashierController::class, 'members'])->name('members');
    Route::get('/members/create', [CashierController::class, 'memberCreate'])->name('members.create');
    Route::get('/members/activity-guests', [CashierController::class, 'searchActivityGuests'])->name('members.activity-guests');
    Route::get('/members/pos-clients', [CashierController::class, 'searchPosClients'])->name('members.pos-clients');
    Route::post('/members', [CashierController::class, 'memberStore'])->name('members.store');
    Route::get('/check-member-code', [CashierController::class, 'checkMemberCode'])->name('check-member-code');         
    Route::get('/search-sponsors', [CashierController::class, 'searchSponsors'])->name('search-sponsors');
    Route::get('/members/{member}', [CashierController::class, 'memberShow'])->name('members.show');
    Route::get('/members/{member}/edit', [CashierController::class, 'memberEdit'])->name('members.edit');
    Route::put('/members/{member}', [CashierController::class, 'memberUpdate'])->name('members.update');
    Route::get('/members/{member}/commissions', [CashierController::class, 'memberCommissions'])->name('members.commissions');
    Route::get('/members/{member}/orders', [CashierController::class, 'memberOrders'])->name('members.orders');
    Route::get('/members/{id}/adhesion-pdf', [CashierController::class, 'generateAdhesionForm'])->name('members.adhesion-pdf');
    Route::get('/members/{id}/pay-slip', [CashierController::class, 'memberPaySlip'])->name('members.pay-slip');
    Route::get('/members/{id}/pay-slip-pdf', [CashierController::class, 'memberPaySlipPdf'])->name('members.pay-slip-pdf');
    Route::post('/members/{id}/force-pay-commissions', [CashierController::class, 'forcePayAllCommissions'])->name('members.force-pay');
    
    // Vérification du parrain
    Route::get('/check-sponsor', [CashierController::class, 'checkSponsor'])->name('check-sponsor');
    
    // Commissions
    Route::get('/commissions', [CashierController::class, 'commissions'])->name('commissions');
    Route::get('/commissions/export', [CashierController::class, 'exportCommissions'])->name('commissions.export');
    Route::get('/commissions/export-pdf', [CashierController::class, 'exportPdf'])->name('commissions.export-pdf');
    Route::get('/commissions/export-global-pdf', [CashierController::class, 'exportGlobalCommissionPdf'])->name('commissions.export-global-pdf');
    Route::get('/commissions/stats', [CashierController::class, 'commissionsStats'])->name('commissions.stats');
    Route::get('/commissions/member/{user}', [CashierController::class, 'commissionsMemberShow'])->name('commissions.member');
    Route::get('/commissions/member/{user}/pdf', [CashierController::class, 'exportMemberCommissionPdf'])->name('commissions.member.pdf');
    Route::get('/commissions/{id}', [CashierController::class, 'commissionShow'])->name('commissions.show');
    Route::post('/commissions/{id}/approve', [CashierController::class, 'approveCommission'])->name('commissions.approve');
    Route::post('/commissions/{id}/reject', [CashierController::class, 'rejectCommission'])->name('commissions.reject');
    Route::post('/commissions/{id}/pay', [CashierController::class, 'commissionPay'])->name('commissions.pay');
    Route::post('/commissions/{id}/cancel', [CashierController::class, 'commissionCancel'])->name('commissions.cancel');
    Route::post('/commissions/batch-approve', [CashierController::class, 'batchApproveCommissions'])->name('commissions.batch-approve');

    // Bonus hors système (PV importés → calcul → portefeuilles)
    Route::prefix('offline-bonus')->name('offline-bonus.')->group(function () {
        Route::get('/calculate', [OfflineBonusController::class, 'calculateIndex'])->name('calculate');
        Route::post('/calculate', [OfflineBonusController::class, 'calculate'])->name('calculate.run');
        Route::post('/calculate-branch', [OfflineBonusController::class, 'calculateBranch'])->name('calculate.branch');
        Route::get('/pay', [OfflineBonusController::class, 'payIndex'])->name('pay');
        Route::get('/pay/global-pdf', [OfflineBonusController::class, 'exportGlobalPdf'])->name('pay.global-pdf');
        Route::get('/pay/{userId}', [OfflineBonusController::class, 'payShow'])->name('pay.show');
        Route::post('/pay-period', [OfflineBonusController::class, 'payPeriod'])->name('pay.period');
        Route::post('/pay-member/{userId}', [OfflineBonusController::class, 'payMember'])->name('pay.member');
    });

    // Retraits guichet (espèces + reçu thermique)
    Route::prefix('guichet')->name('guichet.')->group(function () {
        Route::get('/', [GuichetWithdrawalController::class, 'index'])->name('index');
        Route::get('/export-daily-pdf', [GuichetWithdrawalController::class, 'exportDailyPdf'])->name('export-daily-pdf');
        Route::get('/export-signoff-pdf', [GuichetWithdrawalController::class, 'exportSignoffPdf'])->name('export-signoff-pdf');
        Route::get('/create', [GuichetWithdrawalController::class, 'create'])->name('create');
        Route::get('/find-member', [GuichetWithdrawalController::class, 'findMember'])->name('find-member');
        Route::post('/', [GuichetWithdrawalController::class, 'store'])->name('store');
        Route::get('/{id}', [GuichetWithdrawalController::class, 'show'])->name('show')->whereNumber('id');
        Route::get('/{id}/receipt', [GuichetWithdrawalController::class, 'receipt'])->name('receipt')->whereNumber('id');
        Route::post('/{id}/fulfill', [GuichetWithdrawalController::class, 'fulfill'])->name('fulfill')->whereNumber('id');
        Route::post('/{id}/cancel', [GuichetWithdrawalController::class, 'cancel'])->name('cancel')->whereNumber('id');
    });
    
    // Ventes du jour
    Route::get('/daily-sales', [CashierController::class, 'dailySales'])->name('daily-sales');

    // Caisse du jour (entrées / sorties espèces)
    Route::get('/caisse', [CashierCaisseController::class, 'index'])->name('caisse.index');
    
    // Historique complet
    Route::get('/history', [CashierController::class, 'history'])->name('history');
    Route::get('/history/export-pdf', [CashierController::class, 'historyExportPdf'])->name('history.export-pdf');
    
    // Statistiques
    Route::get('/stats', [CashierController::class, 'stats'])->name('stats');
    Route::get('/stats/export', [CashierController::class, 'exportStats'])->name('stats.export');
    
    // Profil caissier
    Route::get('/profile', [CashierController::class, 'profile'])->name('profile');
    Route::put('/profile', [CashierController::class, 'updateProfile'])->name('profile.update');
    Route::put('/profile/password', [CashierController::class, 'updatePassword'])->name('profile.update-password');
    Route::post('/profile/avatar', [CashierController::class, 'updateAvatar'])->name('profile.update-avatar');
    Route::delete('/profile/avatar', [CashierController::class, 'deleteAvatar'])->name('profile.delete-avatar');
    Route::delete('/profile', [CashierController::class, 'destroyProfile'])->name('profile.destroy');
    
    // Factures
    Route::get('/invoice/{order}/pdf', [CashierController::class, 'downloadInvoice'])->name('invoice.download');

    // ============================================================
    // GESTION DES PV - NOUVEAU
    // ============================================================
    Route::prefix('pv')->name('pv.')->group(function () {
        Route::get('/', [PvDistributionController::class, 'index'])->name('dashboard');
        Route::get('/find-member', [PvDistributionController::class, 'findMemberByCode'])->name('find-member');
        Route::get('/transactions', [PvDistributionController::class, 'transactions'])->name('transactions');
        Route::get('/transactions/{transaction}', [PvDistributionController::class, 'showTransaction'])->name('transactions.show');
        Route::get('/distribute', [PvDistributionController::class, 'createDistribution'])->name('distribute');
        Route::post('/distribute', [PvDistributionController::class, 'distribute'])->name('distribute.post');
        Route::post('/approve/{allocation}', [PvDistributionController::class, 'approveAllocation'])->name('approve');
        Route::get('/search-member', [PvDistributionController::class, 'searchNetworkMember'])->name('search-member');
        Route::get('/member/{member}', [PvDistributionController::class, 'getMemberPvDetails'])->name('member.details');
    });

    // ============================================================
    // DÉPENSES
    // ============================================================
    Route::prefix('expenses')->name('expenses.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Cashier\ExpenseController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\Cashier\ExpenseController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\Cashier\ExpenseController::class, 'store'])->name('store');
        Route::get('/export', [\App\Http\Controllers\Cashier\ExpenseController::class, 'export'])->name('export');
        Route::get('/stats', [\App\Http\Controllers\Cashier\ExpenseController::class, 'stats'])->name('stats');
        Route::get('/search-members', [\App\Http\Controllers\Cashier\ExpenseController::class, 'searchMembers'])->name('search-members');
        Route::get('/{expense}', [\App\Http\Controllers\Cashier\ExpenseController::class, 'show'])->name('show');
        Route::get('/{expense}/edit', [\App\Http\Controllers\Cashier\ExpenseController::class, 'edit'])->name('edit');
        Route::put('/{expense}', [\App\Http\Controllers\Cashier\ExpenseController::class, 'update'])->name('update');
        Route::delete('/{expense}', [\App\Http\Controllers\Cashier\ExpenseController::class, 'destroy'])->name('destroy');
    });

    // ============================================================
    // RAPPORTS JOURNALIERS
    // ============================================================
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Cashier\CashierReportController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\Cashier\CashierReportController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\Cashier\CashierReportController::class, 'store'])->name('store');
        Route::get('/{id}', [\App\Http\Controllers\Cashier\CashierReportController::class, 'show'])->name('show');
        Route::get('/{id}/pdf', [\App\Http\Controllers\Cashier\CashierReportController::class, 'pdf'])->name('pdf');
        Route::get('/{id}/print', [\App\Http\Controllers\Cashier\CashierReportController::class, 'print'])->name('print');
        Route::post('/{id}/approve', [\App\Http\Controllers\Cashier\CashierReportController::class, 'approve'])->name('approve');
        Route::post('/{id}/reject', [\App\Http\Controllers\Cashier\CashierReportController::class, 'reject'])->name('reject');
        Route::delete('/{id}', [\App\Http\Controllers\Cashier\CashierReportController::class, 'destroy'])->name('destroy');
        
    });
});

// ============================================================
// ROUTES ADMIN
// ============================================================
Route::prefix('admin')
    ->middleware(['auth', 'active', 'admin'])
    ->name('admin.')
    ->group(function () {

        // Dashboard Admin
        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/stats', [AdminDashboardController::class, 'apiStats'])->name('dashboard.stats');
        Route::get('/dashboard/chart-data', [AdminDashboardController::class, 'chartData'])->name('dashboard.chart');

        // ============================================================
        // USERS ADMIN
        // ============================================================
        Route::prefix('users')->name('users.')->group(function () {
            Route::get('/', [AdminUserController::class, 'index'])->name('index');
            Route::get('/create', [AdminUserController::class, 'create'])->name('create');
            Route::post('/', [AdminUserController::class, 'store'])->name('store');
            Route::get('/verify-sponsor', [AdminUserController::class, 'verifySponsor'])->name('verify-sponsor');
            Route::get('/{id}', [AdminUserController::class, 'show'])->name('show');
            Route::get('/{id}/edit', [AdminUserController::class, 'edit'])->name('edit');
            Route::put('/{id}', [AdminUserController::class, 'update'])->name('update');
            Route::delete('/{id}', [AdminUserController::class, 'destroy'])->name('destroy');
            Route::get('/{id}/toggle-status', [AdminUserController::class, 'toggleStatus'])->name('toggle-status');
            Route::post('/{id}/assign-package', [AdminUserController::class, 'assignPackage'])->name('assign-package');
            Route::get('/{id}/reset-password', [AdminUserController::class, 'resetPassword'])->name('reset-password');
            Route::get('/search', [AdminUserController::class, 'search'])->name('search');
            Route::get('/export', [AdminUserController::class, 'export'])->name('export');
            Route::post('/import', [AdminUserController::class, 'import'])->name('import');
        });
        Route::get('/users', [AdminUserController::class, 'index'])->name('users');

        Route::get('/workflow-pending-counts', [\App\Http\Controllers\WorkflowPendingCountController::class, 'admin'])
            ->name('workflow-pending-counts');

        Route::prefix('notifications')->name('notifications.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\NotificationController::class, 'index'])->name('index');
            Route::post('/mark-all-read', [\App\Http\Controllers\Admin\NotificationController::class, 'markAllRead'])->name('mark-all-read');
            Route::delete('/selected', [\App\Http\Controllers\Admin\NotificationController::class, 'destroySelected'])->name('destroy-selected');
            Route::get('/{id}', [\App\Http\Controllers\Admin\NotificationController::class, 'show'])->name('show');
            Route::post('/{id}/mark-as-read', [\App\Http\Controllers\Admin\NotificationController::class, 'markAsRead'])->name('mark-read');
            Route::delete('/{id}', [\App\Http\Controllers\Admin\NotificationController::class, 'destroy'])->name('destroy');
            Route::delete('/', [\App\Http\Controllers\Admin\NotificationController::class, 'destroyAll'])->name('destroy-all');
        });

        Route::prefix('consultations')->name('consultations.')->group(function () {
            Route::get('/count-pending', [App\Http\Controllers\Admin\ConsultationController::class, 'countPending'])->name('count');
            Route::get('/', [App\Http\Controllers\Admin\ConsultationController::class, 'index'])->name('index');
            Route::get('/{consultation}/print', [App\Http\Controllers\Admin\ConsultationController::class, 'print'])->name('print');
            Route::get('/{consultation}/print/pdf', [App\Http\Controllers\Admin\ConsultationController::class, 'printPdf'])->name('print.pdf');
            Route::get('/{consultation}', [App\Http\Controllers\Admin\ConsultationController::class, 'show'])->name('show');
            Route::put('/{consultation}', [App\Http\Controllers\Admin\ConsultationController::class, 'update'])->name('update');
            Route::delete('/{consultation}', [App\Http\Controllers\Admin\ConsultationController::class, 'destroy'])->name('destroy');
        });
// ============================================================
// GESTION DES PV (Points de Volume) - ADMIN
// ============================================================
Route::prefix('pv')->name('pv.')->group(function () {
    
    // ============================================================
    // ROUTES STATIQUES (DOIVENT ÊTRE AVANT LES ROUTES DYNAMIQUES)
    // ============================================================
    
    // Page principale = Page d'import
    Route::get('/', [AdminPVImportController::class, 'index'])->name('index');
    
    // ROUTES D'IMPORT
    Route::prefix('import')->name('import.')->group(function () {
        Route::get('/', [AdminPVImportController::class, 'index'])->name('index');
        Route::post('/csv', [AdminPVImportController::class, 'importCSV'])->name('csv');
        Route::post('/manual', [AdminPVImportController::class, 'importFromOrder'])->name('manual');
        Route::post('/monthly', [AdminPVImportController::class, 'addMonthlyPV'])->name('monthly');
        Route::post('/historical', [AdminPVImportController::class, 'importHistoricalPV'])->name('historical');
    });
    
    // Page de recherche
    Route::get('/search', [AdminPVController::class, 'search'])->name('search');
    Route::get('/export', [AdminPVController::class, 'export'])->name('export');
    
    // Statistiques
    Route::get('/stats', [AdminPVController::class, 'stats'])->name('stats');
    Route::get('/history/{user?}', [AdminPVController::class, 'history'])->name('history');
    
    // ROUTES API STATIQUES
    Route::get('/search-user', [AdminPVImportController::class, 'searchUser'])->name('search-user');
    Route::get('/user-stats/{userId}', [AdminPVImportController::class, 'getUserStats'])->name('user-stats');

    // GESTION DES PÉRIODES
    Route::prefix('periods')->name('periods.')->group(function () {
        Route::get('/', [AdminPVController::class, 'periods'])->name('index');
        Route::post('/create', [AdminPVController::class, 'createPeriod'])->name('create');
        Route::post('/{period}/process', [AdminPVController::class, 'processPeriod'])->name('process');
        Route::post('/{period}/reset-monthly', [AdminPVController::class, 'resetMonthlyPV'])->name('reset-monthly');
        Route::delete('/{period}/clean', [AdminPVController::class, 'cleanPeriod'])->name('clean');
    });

    // ============================================================
    // ROUTES POUR L'HISTORIQUE DES COMMISSIONS
    // ============================================================
    Route::prefix('commission-history')->name('commission-history.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\AdminCommissionHistoryController::class, 'index'])->name('index');
        // UI Recalculer retirée — calcul métier via caissier « Bonus hors système »
        Route::post('/recalculate', [\App\Http\Controllers\Admin\AdminCommissionHistoryController::class, 'recalculate'])->name('recalculate');
        Route::get('/{period}/details', [\App\Http\Controllers\Admin\AdminCommissionHistoryController::class, 'details'])->name('details');
        Route::get('/{period}/pdf', [\App\Http\Controllers\Admin\AdminCommissionHistoryController::class, 'exportPDF'])->name('commission-history.pdf');
        Route::get('/{period}/global-pdf', [\App\Http\Controllers\Admin\AdminCommissionHistoryController::class, 'exportGlobalPDF'])->name('global-pdf');
    });
    
    // ============================================================
    // ROUTES DYNAMIQUES (AVEC PARAMÈTRES) - APRÈS LES STATIQUES
    // ============================================================
    
    // Gestion individuelle d'un utilisateur
    Route::get('/{user}', [AdminPVController::class, 'show'])->name('show');
    Route::put('/{user}', [AdminPVController::class, 'update'])->name('update');
    Route::post('/{user}/monthly', [AdminPVController::class, 'addMonthly'])->name('monthly');
    Route::post('/{user}/add-historical', [AdminPVController::class, 'addHistorical'])->name('add-historical');
    Route::post('/{user}/add-monthly', [AdminPVImportController::class, 'addMonthlyPV'])->name('add-monthly');
    Route::get('/{user}/rank-info', [AdminPVController::class, 'getRankInfo'])->name('rank-info');
    Route::post('/{user}/recalculate-rank', [AdminPVController::class, 'recalculateRank'])->name('recalculate-rank');
    Route::put('/reset/{user}', [AdminPVController::class, 'reset'])->name('reset');
    
    // Routes avec paramètres dynamiques
    Route::put('/history/{id}', [AdminPVController::class, 'updateHistory'])->name('update-history');
    Route::delete('/history/{id}', [AdminPVController::class, 'deleteHistory'])->name('delete-history');
    
    // Attribution massive
    Route::post('/bulk', [AdminPVController::class, 'bulkAssign'])->name('bulk');

}); // FIN GROUPE PV

        Route::get('/pv', [AdminPVController::class, 'index'])->name('pv');

        // ============================================================
        // GESTION DES CAISSIERS - ADMIN
        // ============================================================
        Route::prefix('cashiers')->name('cashiers.')->group(function () {
            Route::get('/', [AdminCashierController::class, 'index'])->name('index');
            Route::get('/{id}', [AdminCashierController::class, 'show'])->name('show');
            Route::post('/{id}/toggle-status', [AdminCashierController::class, 'toggleStatus'])->name('toggle-status');
            Route::delete('/{id}', [AdminCashierController::class, 'destroy'])->name('destroy');
        });

        // ============================================================
        // PACKAGES ADMIN
        // ============================================================
        Route::prefix('packages')->name('packages.')->group(function () {
            Route::get('/', [AdminPackageController::class, 'index'])->name('index');
            Route::get('/create', [AdminPackageController::class, 'create'])->name('create');
            Route::post('/', [AdminPackageController::class, 'store'])->name('store');
            Route::get('/{id}/edit', [AdminPackageController::class, 'edit'])->name('edit');
            Route::put('/{id}', [AdminPackageController::class, 'update'])->name('update');
            Route::delete('/{id}', [AdminPackageController::class, 'destroy'])->name('destroy');
            Route::get('/{id}/toggle-status', [AdminPackageController::class, 'toggleStatus'])->name('toggle-status');
            Route::post('/{id}/duplicate', [AdminPackageController::class, 'duplicate'])->name('duplicate');
        });
        Route::get('/packages', [AdminPackageController::class, 'index'])->name('packages');

        // ============================================================
        // PRODUCTS ADMIN
        // ============================================================
        Route::prefix('products')->name('products.')->group(function () {
            Route::get('/', [AdminProductController::class, 'index'])->name('index');
            Route::get('/create', [AdminProductController::class, 'create'])->name('create');
            Route::post('/', [AdminProductController::class, 'store'])->name('store');
            Route::get('/barcodes', [AdminProductController::class, 'showBarcodes'])->name('barcodes');
            Route::get('/barcodes/print-all', [AdminProductController::class, 'printAllBarcodes'])->name('print-all-barcodes');
            Route::get('/generate-all-barcodes', [AdminProductController::class, 'generateAllBarcodes'])->name('generate-all-barcodes');
            // Alias historiques QR → code-barres
            Route::get('/qr-codes', [AdminProductController::class, 'showBarcodes'])->name('qr-codes');
            Route::get('/qr-codes/print-all', [AdminProductController::class, 'printAllBarcodes'])->name('print-all-qr');
            Route::get('/generate-all-qr', [AdminProductController::class, 'generateAllBarcodes'])->name('generate-all-qr');
            Route::post('/generate-qr-codes', [AdminProductController::class, 'generateQrCodesBatch'])->name('generate-qr-codes');
            // Stock multi-produits (avant /{id})
            Route::get('/stock', [AdminProductController::class, 'stockOverview'])->name('stock-overview');
            Route::post('/stock', [AdminProductController::class, 'bulkUpdateStock'])->name('stock-bulk');
            Route::get('/stock/history', [AdminProductController::class, 'stockHistory'])->name('stock-history');
            Route::get('/{id}', [AdminProductController::class, 'show'])->name('show');
            Route::get('/{id}/edit', [AdminProductController::class, 'edit'])->name('edit');
            // POST accepté aussi : le spoof PUT + multipart (image) provoque un 405 si _method est perdu
            Route::match(['put', 'patch', 'post'], '/{id}', [AdminProductController::class, 'update'])->name('update');
            Route::delete('/{id}', [AdminProductController::class, 'destroy'])->name('destroy');
            Route::get('/{id}/stock', [AdminProductController::class, 'stock'])->name('stock');
            Route::post('/{id}/stock', [AdminProductController::class, 'updateStock'])->name('stock.update');
            Route::get('/{id}/toggle-status', [AdminProductController::class, 'toggleStatus'])->name('toggle-status');
            Route::get('/{id}/toggle-featured', [AdminProductController::class, 'toggleFeatured'])->name('toggle-featured');
            Route::delete('/{id}/gallery', [AdminProductController::class, 'removeGalleryImage'])->name('remove-gallery');
            Route::get('/{id}/barcode', [AdminProductController::class, 'showBarcode'])->name('barcode');
            Route::get('/{id}/generate-barcode', [AdminProductController::class, 'generateBarcode'])->name('generate-barcode');
            Route::get('/{id}/download-barcode', [AdminProductController::class, 'downloadBarcode'])->name('download-barcode');
            Route::get('/{id}/qr-code', [AdminProductController::class, 'showBarcode'])->name('qr-code');
            Route::get('/{id}/generate-qr', [AdminProductController::class, 'generateBarcode'])->name('generate-qr');
            Route::get('/{id}/download-qr', [AdminProductController::class, 'downloadBarcode'])->name('download-qr');
        });
        Route::get('/products', [AdminProductController::class, 'index'])->name('products');

        // ============================================================
        // PHARMACIE (kit Excel : dashboard, achats, ventes, caisse, assurances, registres)
        // ============================================================
        Route::prefix('pharmacy')->name('pharmacy.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\Pharmacy\DashboardController::class, 'index'])->name('dashboard');

            Route::get('/purchases', [\App\Http\Controllers\Admin\Pharmacy\PurchaseController::class, 'index'])->name('purchases.index');
            Route::get('/purchases/create', [\App\Http\Controllers\Admin\Pharmacy\PurchaseController::class, 'create'])->name('purchases.create');
            Route::post('/purchases', [\App\Http\Controllers\Admin\Pharmacy\PurchaseController::class, 'store'])->name('purchases.store');
            Route::get('/purchases/{purchase}', [\App\Http\Controllers\Admin\Pharmacy\PurchaseController::class, 'show'])->name('purchases.show');
            Route::put('/purchases/{purchase}/payment', [\App\Http\Controllers\Admin\Pharmacy\PurchaseController::class, 'updatePayment'])->name('purchases.payment');

            Route::get('/cash', [\App\Http\Controllers\Admin\Pharmacy\CashController::class, 'index'])->name('cash.index');
            Route::get('/cash/create', [\App\Http\Controllers\Admin\Pharmacy\CashController::class, 'create'])->name('cash.create');
            Route::post('/cash', [\App\Http\Controllers\Admin\Pharmacy\CashController::class, 'store'])->name('cash.store');
            Route::put('/cash/float', [\App\Http\Controllers\Admin\Pharmacy\CashController::class, 'updateFloat'])->name('cash.float');

            Route::get('/insurers', [\App\Http\Controllers\Admin\Pharmacy\InsurerController::class, 'index'])->name('insurers.index');
            Route::get('/insurers/create', [\App\Http\Controllers\Admin\Pharmacy\InsurerController::class, 'create'])->name('insurers.create');
            Route::post('/insurers', [\App\Http\Controllers\Admin\Pharmacy\InsurerController::class, 'store'])->name('insurers.store');
            Route::put('/insurers/{insurer}', [\App\Http\Controllers\Admin\Pharmacy\InsurerController::class, 'update'])->name('insurers.update');
            Route::post('/insurers/{insurer}/payments', [\App\Http\Controllers\Admin\Pharmacy\InsurerController::class, 'storePayment'])->name('insurers.payments.store');

            Route::get('/registers', [\App\Http\Controllers\Admin\Pharmacy\RegisterController::class, 'index'])->name('registers.index');
            Route::get('/registers/create', [\App\Http\Controllers\Admin\Pharmacy\RegisterController::class, 'create'])->name('registers.create');
            Route::post('/registers/suppliers', [\App\Http\Controllers\Admin\Pharmacy\RegisterController::class, 'storeSupplier'])->name('registers.suppliers.store');
            Route::put('/registers/suppliers/{supplier}', [\App\Http\Controllers\Admin\Pharmacy\RegisterController::class, 'updateSupplier'])->name('registers.suppliers.update');
            Route::post('/registers/patients', [\App\Http\Controllers\Admin\Pharmacy\RegisterController::class, 'storePatient'])->name('registers.patients.store');
            Route::put('/registers/patients/{patient}', [\App\Http\Controllers\Admin\Pharmacy\RegisterController::class, 'updatePatient'])->name('registers.patients.update');
        });

        // ============================================================
        // ORDERS ADMIN
        // ============================================================
        Route::prefix('orders')->name('orders.')->group(function () {
            Route::get('/', [AdminOrderController::class, 'index'])->name('index');
            Route::get('/{order}', [AdminOrderController::class, 'show'])->name('show');
            Route::get('/{order}/invoice', [AdminOrderController::class, 'invoice'])->name('invoice');
            Route::put('/{order}/status', [AdminOrderController::class, 'updateStatus'])->name('update-status');
            Route::get('/export', [AdminOrderController::class, 'export'])->name('export');
            Route::put('/{order}/handle-cancellation', [AdminOrderController::class, 'handleCancellation'])->name('handle-cancellation');
        });

        // ============================================================
        // COMMISSIONS ADMIN
        // ============================================================
        Route::prefix('commissions')->name('commissions.')->group(function () {
            Route::get('/', [AdminCommissionController::class, 'index'])->name('index');
            
            // ROUTES STATIQUES 
            Route::get('/export', [AdminCommissionController::class, 'export'])->name('export');
            Route::get('/export-pdf', [AdminCommissionController::class, 'exportPDF'])->name('export-pdf');
            Route::get('/export-global-pdf', [AdminCommissionController::class, 'exportGlobalPDF'])->name('export-global-pdf');
            Route::get('/stats', [AdminCommissionController::class, 'stats'])->name('stats');
            
            Route::post('/batch-approve', [AdminCommissionController::class, 'batchApprove'])->name('batch-approve');
            Route::post('/recalculate', [CommissionTriggerController::class, 'recalculateAll'])->name('recalculate');
            
            Route::post('/force-monthly', [CommissionTriggerController::class, 'forceMonthlyProcessing'])->name('force-monthly');
            Route::get('/monthly-status', [CommissionTriggerController::class, 'getMonthlyStatus'])->name('monthly-status');
            Route::post('/trigger-package', [CommissionTriggerController::class, 'triggerPackageCommission'])->name('trigger-package');
            Route::post('/trigger-retail', [CommissionTriggerController::class, 'triggerRetailCommission'])->name('trigger-retail');
            Route::get('/periods', [CommissionTriggerController::class, 'getPeriods'])->name('periods.list');
            Route::post('/periods/{periodId}/step', [CommissionTriggerController::class, 'processPeriodStep'])->name('periods.step');

            // ============================================================
            // PÉRIODES DE COMMISSIONS
            // ============================================================
            Route::prefix('periods')->name('periods.')->group(function () {
                Route::get('/', [AdminCommissionPeriodController::class, 'index'])->name('index');
                Route::post('/create', [AdminCommissionPeriodController::class, 'create'])->name('create');
                Route::get('/{id}', [AdminCommissionPeriodController::class, 'show'])->name('show');
                Route::post('/{id}/process', [AdminCommissionPeriodController::class, 'process'])->name('process');
                Route::post('/{id}/close', [AdminCommissionPeriodController::class, 'close'])->name('close');
                Route::delete('/{id}', [AdminCommissionPeriodController::class, 'destroy'])->name('destroy');
                Route::get('/{id}/export', [AdminCommissionPeriodController::class, 'export'])->name('export');
                Route::delete('/{period}/clean', [CommissionTriggerController::class, 'cleanPeriod'])->name('clean');
            });

            // ROUTES DYNAMIQUES 
            Route::get('/member/{user}', [AdminCommissionController::class, 'memberShow'])->name('member');
            Route::get('/member/{user}/pdf', [AdminCommissionController::class, 'exportMemberPDF'])->name('member.pdf');
            Route::get('/{id}', [AdminCommissionController::class, 'show'])->name('show');
            Route::post('/{id}/approve', [AdminCommissionController::class, 'approve'])->name('approve');
            Route::post('/{id}/reject', [AdminCommissionController::class, 'reject'])->name('reject');
            Route::get('/network/{id}', [AdminCommissionController::class, 'viewNetwork'])->name('network');
        });

        // Route alias (hors groupe pour compatibilité)
        Route::get('/commissions', [AdminCommissionController::class, 'index'])->name('commissions');

        // ============================================================
        // WALLETS ADMIN
        // ============================================================
        Route::prefix('wallets')->name('wallets.')->group(function () {
            Route::get('/', [AdminWalletController::class, 'index'])->name('index');
            Route::get('/{id}', [AdminWalletController::class, 'show'])->name('show');
            Route::post('/{id}/adjust', [AdminWalletController::class, 'adjust'])->name('adjust');
            Route::get('/{id}/toggle-status', [AdminWalletController::class, 'toggleStatus'])->name('toggle-status');
            Route::get('/export', [AdminWalletController::class, 'export'])->name('export');
            Route::get('/stats', [AdminWalletController::class, 'stats'])->name('stats');
        });
        Route::get('/wallets', [AdminWalletController::class, 'index'])->name('wallets');

        // ============================================================
        // WITHDRAWALS ADMIN
        // ============================================================
        Route::prefix('withdrawals')->name('withdrawals.')->group(function () {
            Route::get('/', [AdminWithdrawalController::class, 'index'])->name('index');
            Route::get('/{id}', [AdminWithdrawalController::class, 'show'])->name('show');
            Route::post('/batch-approve', [AdminWithdrawalController::class, 'batchApprove'])->name('batch-approve');
            Route::post('/{id}/process', [AdminWithdrawalController::class, 'process'])->name('process');
            Route::post('/{id}/approve', [AdminWithdrawalController::class, 'approve'])->name('approve');
            Route::post('/{id}/confirm', [AdminWithdrawalController::class, 'confirm'])->name('confirm');
            Route::post('/{id}/reject', [AdminWithdrawalController::class, 'reject'])->name('reject');
            Route::get('/export', [AdminWithdrawalController::class, 'export'])->name('export');
            Route::get('/stats', [AdminWithdrawalController::class, 'stats'])->name('stats');
        });
        Route::get('/withdrawals', [AdminWithdrawalController::class, 'index'])->name('withdrawals');

        // Poubelle des suppressions membres (admin only)
        Route::prefix('member-trash')->name('member-trash.')->group(function () {
            Route::get('/', [AdminMemberTrashController::class, 'index'])->name('index');
            Route::get('/{id}', [AdminMemberTrashController::class, 'show'])->name('show')->whereNumber('id');
            Route::delete('/{id}', [AdminMemberTrashController::class, 'destroy'])->name('destroy')->whereNumber('id');
        });

        // ============================================================
        // RANKS ADMIN
        // ============================================================
        Route::prefix('ranks')->name('ranks.')->group(function () {
            Route::get('/', [AdminRankController::class, 'index'])->name('index');
            Route::get('/create', [AdminRankController::class, 'create'])->name('create');
            Route::post('/', [AdminRankController::class, 'store'])->name('store');
            Route::get('/{id}/edit', [AdminRankController::class, 'edit'])->name('edit');
            Route::put('/{id}', [AdminRankController::class, 'update'])->name('update');
            Route::delete('/{id}', [AdminRankController::class, 'destroy'])->name('destroy');
            Route::get('/{id}/toggle-status', [AdminRankController::class, 'toggleStatus'])->name('toggle-status');
            Route::post('/reassign-all', [AdminRankController::class, 'reassignAll'])->name('reassign-all');
            Route::post('/{id}/reassign-user', [AdminRankController::class, 'reassignUser'])->name('reassign-user');

            Route::prefix('history')->name('history.')->group(function () {
                Route::get('/', [AdminRankController::class, 'history'])->name('index');
                Route::get('/export', [AdminRankController::class, 'exportHistory'])->name('export');
            });
            Route::get('/history', [AdminRankController::class, 'history'])->name('history');
        });
        Route::get('/ranks', [AdminRankController::class, 'index'])->name('ranks');

        // ============================================================
        // KYC ADMIN
        // ============================================================
        Route::prefix('kyc')->name('kyc.')->group(function () {
            Route::get('/', [AdminKycController::class, 'index'])->name('index');
            Route::post('/{id}/verify', [AdminKycController::class, 'verify'])->name('verify');
            Route::post('/{id}/reject', [AdminKycController::class, 'reject'])->name('reject');
            Route::get('/export', [AdminKycController::class, 'export'])->name('export');
        });
        Route::get('/kyc', [AdminKycController::class, 'index'])->name('kyc');

        // ============================================================
        // REPORTS ADMIN
        // ============================================================
        Route::prefix('reports')->name('reports.')->group(function () {
            Route::get('/', [AdminReportController::class, 'index'])->name('index');
            Route::get('/sales', [AdminReportController::class, 'sales'])->name('sales');
            Route::get('/commissions', [AdminReportController::class, 'commissions'])->name('commissions');
            Route::get('/users', [AdminReportController::class, 'users'])->name('users');
            Route::get('/withdrawals', [AdminReportController::class, 'withdrawals'])->name('withdrawals');
            Route::get('/export', [AdminReportController::class, 'export'])->name('export');
            Route::get('/pdf/{type}', [AdminReportController::class, 'exportPdf'])->name('pdf');
            
            // ═══════════════════════════════════════════════════════════════
            // RAPPORT RÉSEAU UTILISATEUR
            // ═══════════════════════════════════════════════════════════════
            Route::get('/user-network/search', [AdminReportController::class, 'userNetworkSearch'])->name('user-network.search');
            Route::get('/user-network', [AdminReportController::class, 'userNetwork'])->name('user-network');
            Route::get('/user-network/{userId}', [AdminReportController::class, 'userNetwork'])->name('user-network.view');
            Route::get('/user-network/{userId}/pdf', [AdminReportController::class, 'exportUserNetworkPdf'])->name('user-network.pdf');
        });
        Route::get('/reports', [AdminReportController::class, 'index'])->name('reports');

        // ============================================================
        // SETTINGS ADMIN
        // ============================================================
        Route::prefix('settings')->name('settings.')->group(function () {
            Route::get('/', [AdminSettingController::class, 'index'])->name('index');
            Route::put('/', [AdminSettingController::class, 'update'])->name('update');

            Route::prefix('commission')->name('commission.')->group(function () {
                Route::get('/', [AdminSettingController::class, 'commission'])->name('index');
                Route::put('/', [AdminSettingController::class, 'updateCommission'])->name('update');
            });

            Route::prefix('payment')->name('payment.')->group(function () {
                Route::get('/', [AdminSettingController::class, 'payment'])->name('index');
                Route::put('/', [AdminSettingController::class, 'updatePayment'])->name('update');
            });

            Route::get('/commission', [AdminSettingController::class, 'commission'])->name('commission');
            Route::get('/payment', [AdminSettingController::class, 'payment'])->name('payment');
            Route::put('/commission/update', [AdminSettingController::class, 'updateCommission'])->name('update-commission');
            Route::put('/payment/update', [AdminSettingController::class, 'updatePayment'])->name('update-payment');

            Route::post('/clear-cache', [AdminSettingController::class, 'clearCache'])->name('clear-cache');
            Route::post('/optimize', [AdminSettingController::class, 'optimize'])->name('optimize');
            Route::post('/toggle-maintenance', [AdminSettingController::class, 'toggleMaintenance'])->name('toggle-maintenance');
            Route::get('/system-info', [AdminSettingController::class, 'systemInfo'])->name('system-info');
        });
        Route::get('/settings', [AdminSettingController::class, 'index'])->name('settings');

        // ============================================================
        // ADMIN ACTIVATIONS
        // ============================================================
        Route::prefix('activations')->name('activations.')->group(function () {
            Route::get('/', [AdminActivationController::class, 'index'])->name('index');
            Route::get('/{id}', [AdminActivationController::class, 'show'])->name('show');
            Route::post('/{id}/generate-code', [AdminActivationController::class, 'generateCodeWithPackage'])->name('generate-code');
            Route::post('/{id}/activate', [AdminActivationController::class, 'activateManually'])->name('activate');
            Route::post('/{id}/send-code', [AdminActivationController::class, 'sendCode'])->name('send-code');
            Route::post('/{id}/activate-with-package', [AdminActivationController::class, 'activateWithPackage'])->name('activate-with-package');
            Route::get('/{id}/check-balance', [AdminActivationController::class, 'checkUserBalance'])->name('check-balance');
        });

        // ============================================================
        // RAPPORTS POS ADMIN
        // ============================================================
        Route::prefix('pos-reports')->name('pos-reports.')->group(function () {
            Route::get('/', [AdminPOSReportController::class, 'index'])->name('index');
            Route::get('/sales', [AdminPOSReportController::class, 'sales'])->name('sales');
            Route::get('/commissions', [AdminPOSReportController::class, 'commissions'])->name('commissions');
            Route::get('/export', [AdminPOSReportController::class, 'export'])->name('export');
            Route::get('/export-pdf', [AdminPOSReportController::class, 'exportPdf'])->name('export-pdf');
        });

    }); // FIN DU GROUPE ADMIN

Route::get('/mentions-legales', [LegalController::class, 'legal'])->name('legal.mentions');
Route::get('/confidentialite', [LegalController::class, 'privacy'])->name('legal.privacy');
Route::get('/conditions-generales', [LegalController::class, 'terms'])->name('legal.terms');

// ============================================================
// AUTHENTIFICATION
// ============================================================
require __DIR__ . '/auth.php';

// ============================================================
// FALLBACK ROUTE
// ============================================================
Route::fallback(function () {
    return redirect()->route('home');
})->name('fallback');