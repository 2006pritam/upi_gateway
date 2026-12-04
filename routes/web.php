<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\FeedbackController;
use App\Http\Controllers\Admin\TransactionDebuggerController;
use App\Http\Controllers\ApiKeyController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ChangePasswordController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\ConfirmPasswordController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EarningsController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\EmailSetupController;
use App\Http\Controllers\HelpdeskController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\MerchantSubscriptionController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentLinkController;
use App\Http\Controllers\PublicLinkController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\PaymentAccountController;
use App\Http\Controllers\SandboxCheckoutController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\WebhookController;
use App\Http\Middleware\RedirectIfInstalled;
use Illuminate\Support\Facades\Route;

// ── Installer ─────────────────────────────────────────────────────────────────
Route::middleware(RedirectIfInstalled::class)->prefix('install')->name('install.')->group(function () {
    Route::get('/', [InstallController::class, 'index'])->name('index');
    Route::get('/database', [InstallController::class, 'database'])->name('database');
    Route::post('/database', [InstallController::class, 'databaseSave'])->name('database.save');
    Route::get('/migrate', [InstallController::class, 'migrate'])->name('migrate');
    Route::post('/migrate', [InstallController::class, 'migrateRun'])->name('migrate.run');
    Route::get('/admin', [InstallController::class, 'admin'])->name('admin');
    Route::post('/admin', [InstallController::class, 'adminSave'])->name('admin.save');
    Route::get('/done', [InstallController::class, 'done'])->name('done');
});

Route::view('/', 'welcome')->name('home');
Route::view('/docs', 'docs')->name('docs');
Route::get('/contact', [HelpdeskController::class, 'contact'])->name('contact.show');
Route::post('/contact', [HelpdeskController::class, 'store'])->middleware('throttle:5,10,helpdesk')->name('contact.store');
Route::get('/integrations/{kind}', [\App\Http\Controllers\IntegrationDownloadController::class, 'show'])->whereIn('kind', ['woocommerce', 'php', 'node'])->name('integrations.download');

// ── Public checkout pages ─────────────────────────────────────────────────────
Route::get('/pay/{order}', [CheckoutController::class, 'show'])->name('pay.show');
Route::get('/pay/{order}/status', [CheckoutController::class, 'status'])->middleware('throttle:pay-status')->name('pay.status');
Route::post('/pay/{order}/start', [CheckoutController::class, 'start'])->middleware('throttle:pay-start')->name('pay.start');
Route::match(['get', 'post'], '/pay/{order}/return', [CheckoutController::class, 'return'])->middleware('throttle:pay-return')->name('pay.return');
Route::post('/pay/{order}/utr', [CheckoutController::class, 'submitUtr'])->middleware('throttle:pay-utr')->name('pay.utr');
Route::get('/pay/{order}/receipt', [CheckoutController::class, 'receipt'])->middleware('throttle:pay-receipt')->name('pay.receipt');
Route::get('/pay/{order}/qr.svg', [CheckoutController::class, 'qr'])->name('pay.qr');

Route::get('/p/{link}', [PublicLinkController::class, 'show'])->name('link.show');
Route::post('/p/{link}', [PublicLinkController::class, 'pay'])->middleware('throttle:pay-link')->name('link.pay');

Route::get('/sandbox/pay/{order}', [SandboxCheckoutController::class, 'show'])
    ->middleware('throttle:pay-view')->name('sandbox.pay.show');
Route::post('/sandbox/pay/{order}/simulate', [SandboxCheckoutController::class, 'simulate'])
    ->middleware('throttle:pay-simulate')->name('sandbox.pay.simulate');

// Clerk sign-in: exchanges a verified Clerk session for a normal login (or password re-confirmation).
Route::post('/auth/clerk', [\App\Http\Controllers\ClerkAuthController::class, 'login'])->middleware('throttle:10,1,clerk')->name('clerk.login');

// ── Guest auth ────────────────────────────────────────────────────────────────
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1,login');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1,register');
});

// Password confirmation is limited to enabled, subscription-active users.
Route::middleware(['auth', 'active', 'subscription'])->group(function () {
    Route::get('/confirm-password', [ConfirmPasswordController::class, 'show'])->name('password.confirm');
    Route::post('/confirm-password', [ConfirmPasswordController::class, 'confirm']);
});

// ── Authenticated routes ──────────────────────────────────────────────────────
// The plan page, plan request, helpdesk and logout are the only merchant web
// actions allowed before approval/payment or after expiration.
Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/subscription', [MerchantSubscriptionController::class, 'show'])->name('subscription.show');
    Route::post('/subscription/request', [MerchantSubscriptionController::class, 'requestPlan'])->middleware('throttle:10,1,plan-request')->name('subscription.request');
    Route::post('/subscription/pay', [MerchantSubscriptionController::class, 'pay'])->middleware('throttle:6,1,plan-pay')->name('subscription.pay');
    Route::get('/helpdesk', [HelpdeskController::class, 'index'])->name('helpdesk.index');
    Route::post('/helpdesk', [HelpdeskController::class, 'store'])->middleware('throttle:5,10,helpdesk')->name('helpdesk.store');

    Route::middleware('subscription')->group(function () {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');

        Route::get('/accounts', [PaymentAccountController::class, 'index'])->name('accounts.index');
        Route::get('/accounts/create', [PaymentAccountController::class, 'create'])->name('accounts.create');
        Route::post('/accounts', [PaymentAccountController::class, 'store'])->name('accounts.store');
        // Scope account bindings to the authenticated user so Merchant B cannot
        // reach Merchant A's accounts even if they guess the numeric ID.
        Route::get('/accounts/{account}/email-setup', [EmailSetupController::class, 'show'])->name('accounts.email-setup')->can('update', 'account');
        Route::post('/accounts/{account}/limit', [PaymentAccountController::class, 'updateLimit'])->name('accounts.limit')->can('update', 'account');
        Route::post('/accounts/{account}/toggle', [PaymentAccountController::class, 'toggle'])->name('accounts.toggle')->can('update', 'account');
        Route::post('/accounts/{account}/default', [PaymentAccountController::class, 'makeDefault'])->name('accounts.default')->can('update', 'account');
        Route::delete('/accounts/{account}', [PaymentAccountController::class, 'destroy'])->name('accounts.destroy')->can('delete', 'account');

        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/create', [OrderController::class, 'create'])->name('orders.create');
        Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
        Route::get('/orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::post('/orders/{order}/recheck', [OrderController::class, 'recheck'])->name('orders.recheck');
        Route::post('/orders/{order}/approve-utr', [OrderController::class, 'approveUtr'])->name('orders.approve-utr');
        Route::post('/orders/{order}/reject-utr', [OrderController::class, 'rejectUtr'])->name('orders.reject-utr');
        Route::post('/orders/{order}/refund', [OrderController::class, 'refund'])->name('orders.refund');
        Route::get('/webhooks', [WebhookController::class, 'index'])->name('webhooks.index');
        Route::post('/webhooks/{log}/resend', [WebhookController::class, 'resend'])->middleware('throttle:20,1')->name('webhooks.resend');
        Route::post('/orders/{order}/mark-paid', [OrderController::class, 'markPaid'])->name('orders.mark-paid');

        Route::get('/links', [PaymentLinkController::class, 'index'])->name('links.index');
        Route::post('/links', [PaymentLinkController::class, 'store'])->name('links.store');
        Route::put('/links/{link}', [PaymentLinkController::class, 'update'])->name('links.update');
        Route::post('/links/{link}/toggle', [PaymentLinkController::class, 'toggle'])->name('links.toggle');
        Route::delete('/links/{link}', [PaymentLinkController::class, 'destroy'])->name('links.destroy');
        Route::get('/links/{link}/poster', [PaymentLinkController::class, 'poster'])->name('links.poster');

        Route::get('/subscriptions', [SubscriptionController::class, 'index'])->name('subscriptions.index');
        Route::post('/subscriptions', [SubscriptionController::class, 'store'])->name('subscriptions.store');
        Route::post('/subscriptions/{subscription}', [SubscriptionController::class, 'update'])->name('subscriptions.update');
        Route::post('/subscriptions/{subscription}/bill', [SubscriptionController::class, 'billNow'])->middleware('throttle:10,1')->name('subscriptions.bill');
        Route::get('/earnings', EarningsController::class.'@index')->name('earnings.index');

        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export.csv', [ReportController::class, 'export'])->name('reports.export');

        Route::post('/settings/alerts', [SettingsController::class, 'updateAlerts'])->name('settings.alerts');
        Route::post('/settings/alerts/test', [SettingsController::class, 'testTelegram'])->middleware('throttle:5,1')->name('settings.alerts.test');

        Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
        Route::post('/settings/profile', [SettingsController::class, 'updateProfile'])->name('settings.profile');
        Route::post('/settings/webhook', [SettingsController::class, 'updateWebhook'])->name('settings.webhook');
        Route::post('/settings/webhook-endpoints', [SettingsController::class, 'storeWebhookEndpoint'])->name('settings.webhook-endpoints.store');
        Route::delete('/settings/webhook-endpoints/{endpoint}', [SettingsController::class, 'destroyWebhookEndpoint'])->name('settings.webhook-endpoints.destroy');
        Route::post('/settings/sandbox/webhook', [SettingsController::class, 'updateSandboxWebhook'])->name('settings.sandbox.webhook');
        Route::post('/settings/sandbox/regenerate-keys', [SettingsController::class, 'regenerateSandboxKeys'])->name('settings.sandbox.regenerate');
        Route::post('/settings/sandbox/revoke-keys', [SettingsController::class, 'revokeSandboxKeys'])->name('settings.sandbox.revoke');
        Route::post('/settings/rotation', [SettingsController::class, 'updateRotation'])->name('settings.rotation');
        Route::post('/settings/redirect-domains', [SettingsController::class, 'updateRedirectDomains'])->name('settings.redirect-domains');
        Route::post('/settings/api-keys', [ApiKeyController::class, 'store'])->middleware('throttle:20,1')->name('api-keys.store');
        Route::post('/settings/api-keys/{apiKey}', [ApiKeyController::class, 'update'])->name('api-keys.update');
        Route::delete('/settings/api-keys/{apiKey}', [ApiKeyController::class, 'destroy'])->name('api-keys.destroy');
        Route::post('/settings/regenerate-keys', [SettingsController::class, 'regenerateKeys'])->name('settings.regenerate');

        // Password change — uses Auth::logoutOtherDevices to sign out other sessions.
        Route::get('/settings/password', [ChangePasswordController::class, 'show'])->name('password.change.show');
        Route::put('/settings/password', [ChangePasswordController::class, 'update'])->name('password.change');

        // Admin routes — require password re-confirmation within the last 15 minutes.
        Route::prefix('admin')->name('admin.')->middleware(['admin', 'password.confirm:,900'])->group(function () {
            Route::get('/merchants', [AdminController::class, 'merchants'])->name('merchants');
            Route::post('/merchants', [AdminController::class, 'storeMerchant'])->middleware('throttle:20,1')->name('merchants.store');
            Route::post('/merchants/{user}/toggle', [AdminController::class, 'toggleMerchant'])->name('merchants.toggle');
            Route::post('/merchants/{user}/approve', [AdminController::class, 'approveMerchant'])->name('merchants.approve');
            Route::post('/merchants/{user}/reject', [AdminController::class, 'rejectMerchant'])->name('merchants.reject');
            Route::post('/merchants/{user}/activate', [AdminController::class, 'activateSubscription'])->name('merchants.activate');
            Route::get('/feedback', [FeedbackController::class, 'index'])->name('feedback');
            Route::post('/feedback/{ticket}', [FeedbackController::class, 'update'])->name('feedback.update');
            Route::get('/orders', [AdminController::class, 'orders'])->name('orders');
            Route::get('/orders/{order}', [AdminController::class, 'showOrder'])->name('order.show');
            Route::get('/transaction-debugger', [TransactionDebuggerController::class, 'index'])->name('transactions.index');
            Route::get('/transaction-debugger/{order}', [TransactionDebuggerController::class, 'show'])->name('transactions.show');
        });
    });
});
