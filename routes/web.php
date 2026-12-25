<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\TenantDirectoryController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventExportController;
use App\Http\Controllers\EventInsightsController;
use App\Http\Controllers\HealthCheckController;
use App\Http\Controllers\MidtransWebhookController;
use App\Http\Controllers\OwnerGalleryController;
use App\Http\Controllers\Public\EventLandingController;
use App\Http\Controllers\Public\GuestGalleryController;
use App\Http\Controllers\Public\GuestSessionController;
use App\Http\Controllers\Public\GuestUploadController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\TenantMemberController;
use App\Http\Controllers\TenantSwitchController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome');
})->name('home');

Route::get('/health/ready', [HealthCheckController::class, 'ready'])->name('health.ready');

Route::get('/e/{slug}', [EventLandingController::class, 'show'])->name('events.public.show');
Route::post('/e/{slug}/sessions', [GuestSessionController::class, 'store'])
    ->middleware('throttle:30,1')
    ->name('events.public.sessions.store');
Route::post('/e/{slug}/uploads', [GuestUploadController::class, 'store'])
    ->middleware('throttle:60,1')
    ->name('events.public.uploads.store');
Route::post('/e/{slug}/uploads/presign', [GuestUploadController::class, 'presign'])
    ->middleware('throttle:60,1')
    ->name('events.public.uploads.presign');
Route::post('/e/{slug}/uploads/finalize', [GuestUploadController::class, 'finalize'])
    ->middleware('throttle:60,1')
    ->name('events.public.uploads.finalize');
Route::get('/e/{slug}/session-photos/{photo}/thumb', [GuestUploadController::class, 'sessionThumbnail'])
    ->name('events.public.session-photo.thumb');
Route::get('/e/{slug}/templates/{template}/overlay', [TemplateController::class, 'publicOverlayImage'])
    ->name('events.public.templates.overlay');
Route::get('/e/{slug}/watermark', [EventLandingController::class, 'watermarkImage'])
    ->name('events.public.watermark');

Route::get('/e/{slug}/gallery', [GuestGalleryController::class, 'index'])->name('events.public.gallery');
Route::get('/e/{slug}/slideshow', [GuestGalleryController::class, 'slideshow'])->name('events.public.slideshow');
Route::post('/e/{slug}/gallery/unlock', [GuestGalleryController::class, 'unlock'])
    ->middleware('throttle:15,1')
    ->name('events.public.gallery.unlock');
Route::get('/e/{slug}/gallery/feed', [GuestGalleryController::class, 'feed'])->name('events.public.gallery.feed');
Route::get('/e/{slug}/gallery/{photo}/thumb', [GuestGalleryController::class, 'thumb'])->name('events.public.gallery.thumb');
Route::get('/e/{slug}/gallery/{photo}/view', [GuestGalleryController::class, 'view'])->name('events.public.gallery.view');
Route::get('/e/{slug}/gallery/{photo}/download', [GuestGalleryController::class, 'download'])->name('events.public.gallery.download');

Route::get('/q/{code}', [EventLandingController::class, 'qrRedirect'])->name('qr.redirect');
Route::post('/webhooks/midtrans', MidtransWebhookController::class)->name('webhooks.midtrans');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:10,1');

    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:6,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/account', [AccountController::class, 'edit'])->name('account.edit');
    Route::patch('/account/profile', [AccountController::class, 'updateProfile'])->name('account.profile');
    Route::patch('/account/password', [AccountController::class, 'updatePassword'])->name('account.password');

    Route::post('/tenants/switch', TenantSwitchController::class)->name('tenants.switch');

    Route::middleware('tenant.access')->group(function () {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::get('/tenants/{tenant}/settings', [TenantController::class, 'show'])->name('tenants.settings');
        Route::patch('/tenants/{tenant}/settings', [TenantController::class, 'update'])->name('tenants.update');
        Route::get('/tenants/{tenant}/watermark', [TenantController::class, 'watermarkImage'])->name('tenants.watermark.image');
        Route::post('/tenants/{tenant}/watermark', [TenantController::class, 'uploadWatermark'])->name('tenants.watermark.update');
        Route::delete('/tenants/{tenant}/watermark', [TenantController::class, 'deleteWatermark'])->name('tenants.watermark.destroy');
        Route::get('/tenants/{tenant}/billing', [BillingController::class, 'show'])->name('tenants.billing');
        Route::post('/tenants/{tenant}/billing/plan', [BillingController::class, 'changePlan'])->name('tenants.billing.plan');
        Route::post('/tenants/{tenant}/billing/orders', [BillingController::class, 'createOrder'])->name('tenants.billing.orders.store');
        Route::post('/tenants/{tenant}/billing/orders/{creditOrder}/cancel', [BillingController::class, 'cancelOrder'])->name('tenants.billing.orders.cancel');
        Route::post('/tenants/{tenant}/members', [TenantMemberController::class, 'store'])->name('tenants.members.store');
        Route::delete('/tenants/{tenant}/members/{member}', [TenantMemberController::class, 'destroy'])->name('tenants.members.destroy');

        Route::get('/events', [EventController::class, 'index'])->name('events.index');
        Route::get('/events/create', [EventController::class, 'create'])->name('events.create');
        Route::post('/events', [EventController::class, 'store'])->name('events.store');
        Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');
        Route::get('/events/{event}/edit', [EventController::class, 'edit'])->name('events.edit');
        Route::patch('/events/{event}', [EventController::class, 'update'])->name('events.update');
        Route::patch('/events/{event}/status', [EventController::class, 'updateStatus'])->name('events.status');
        Route::get('/events/{event}/qr', [EventController::class, 'downloadQr'])->name('events.qr');
        Route::get('/events/{event}/qr-card', [EventController::class, 'qrCard'])->name('events.qr-card');

        Route::get('/events/{event}/templates', [TemplateController::class, 'index'])->name('events.templates.index');
        Route::post('/events/{event}/templates', [TemplateController::class, 'store'])->name('events.templates.store');
        Route::patch('/events/{event}/templates/frame-policy', [TemplateController::class, 'updateFramePolicy'])->name('events.templates.frame-policy');
        Route::post('/events/{event}/templates/{template}', [TemplateController::class, 'update'])->name('events.templates.update');
        Route::patch('/events/{event}/templates/{template}/publish', [TemplateController::class, 'publish'])->name('events.templates.publish');
        Route::patch('/events/{event}/templates/{template}/default', [TemplateController::class, 'setDefault'])->name('events.templates.default');
        Route::delete('/events/{event}/templates/{template}', [TemplateController::class, 'destroy'])->name('events.templates.destroy');
        Route::get('/events/{event}/templates/{template}/overlay', [TemplateController::class, 'overlayImage'])->name('events.templates.overlay');

        Route::get('/events/{event}/gallery', [OwnerGalleryController::class, 'index'])->name('events.owner-gallery.index');
        Route::post('/events/{event}/photos/bulk-moderate', [OwnerGalleryController::class, 'bulkModerate'])->name('events.owner-gallery.bulk-moderate');
        Route::patch('/events/{event}/photos/{photo}/moderate', [OwnerGalleryController::class, 'moderate'])->name('events.owner-gallery.moderate');
        Route::get('/events/{event}/photos/{photo}/image', [OwnerGalleryController::class, 'image'])->name('events.owner-gallery.image');

        Route::get('/events/{event}/insights', [EventInsightsController::class, 'index'])->name('events.insights');
        Route::patch('/events/{event}/sessions/{guestSession}/quota', [EventInsightsController::class, 'adjustQuota'])->name('events.sessions.quota');
        Route::patch('/events/{event}/sessions/{guestSession}/revoke', [EventInsightsController::class, 'revokeSession'])->name('events.sessions.revoke');
        Route::post('/events/{event}/exports', [EventExportController::class, 'store'])->name('events.exports.store');
        Route::get('/events/{event}/exports/{albumExport}/download', [EventExportController::class, 'download'])->name('events.exports.download');
    });

    Route::middleware('super.admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/tenants', TenantDirectoryController::class)->name('tenants.index');
        Route::post('/tenants', [TenantDirectoryController::class, 'provisionPartner'])->name('tenants.store');
        Route::post('/tenants/{tenant}/credits', [TenantDirectoryController::class, 'topUpCredits'])->name('tenants.credits');
        Route::patch('/tenants/{tenant}/status', [TenantDirectoryController::class, 'updateStatus'])->name('tenants.status');
        Route::patch('/tenants/{tenant}/plan', [TenantDirectoryController::class, 'updatePlan'])->name('tenants.plan');
        Route::post('/invitations', [TenantDirectoryController::class, 'createInvitation'])->name('invitations.store');
        Route::patch('/invitations/{invitation}/revoke', [TenantDirectoryController::class, 'revokeInvitation'])->name('invitations.revoke');
        Route::post('/credit-orders/{creditOrder}/confirm', [TenantDirectoryController::class, 'confirmOrder'])->name('credit-orders.confirm');
    });
});
