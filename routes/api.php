<?php

use Lir\Kit\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;
use Lir\Kit\Features;
use Lir\Kit\Http\Controllers\WebhooksController;
use Lir\Kit\Services\Webhooks;
use Lir\Kit\Http\Controllers\ApiTokensController;
use Lir\Kit\Services\ApiTokens;
use Lir\Kit\Http\Controllers\AuditLogController;
use Lir\Kit\Http\Controllers\AuthPageController;
use Lir\Kit\Http\Controllers\DesignSettingsController;
use Lir\Kit\Http\Controllers\LicenseController;
use Lir\Kit\Http\Controllers\LoginSettingsController;
use Lir\Kit\Http\Controllers\MailSettingsController;
use Lir\Kit\Http\Controllers\MenuController;
use Lir\Kit\Http\Controllers\UserAvatarController;
use Lir\Kit\Http\Controllers\RolesController;
use Lir\Kit\Http\Controllers\SessionController;
use Lir\Kit\Http\Controllers\UsernameController;
use Lir\Kit\Http\Controllers\EmailChangeController;
use Lir\Kit\Http\Controllers\SiteSettingsController;
use Lir\Kit\Http\Controllers\SsoSettingsController;
use Lir\Kit\Http\Controllers\SubscriptionController;
use Lir\Kit\Http\Controllers\CommandsController;
use Lir\Kit\Http\Controllers\DocsController;
use Lir\Kit\Http\Controllers\IntegrationsController;
use Lir\Kit\Http\Controllers\QueueMonitorController;
use Lir\Kit\Http\Controllers\SystemHealthController;
use Lir\Kit\Http\Controllers\TenantsController;
use Lir\Kit\Http\Controllers\UsersController;
use Lir\Kit\Services\Subscription;
use Lir\Kit\Services\Tenancy;

/*
| Layar pengaturan. Semua rute butuh ability `lir-kit.manage` (config/lir-kit.php).
| Bagian yang dimatikan di config 'lir-kit.features' tidak mendaftarkan rutenya (404).
*/
Route::middleware(config('lir-kit.routes.api_middleware'))->prefix(config('lir-kit.routes.api_prefix'))->name('lir-kit.')->group(function () {
    if (Features::enabled(Features::OTP)) {
        Route::middleware('lir.platform:main')->get('login-method', [LoginSettingsController::class, 'showMethod'])->name('login-method.show');
        Route::middleware('lir.platform:main')->put('login-method', [LoginSettingsController::class, 'updateMethod'])->name('login-method.update');
        Route::middleware('lir.platform:main')->get('login-code-email', [LoginSettingsController::class, 'showEmail'])->name('login-code-email.show');
        Route::middleware('lir.platform:main')->put('login-code-email', [LoginSettingsController::class, 'updateEmail'])->name('login-code-email.update');
        Route::middleware('lir.platform:main')->delete('login-code-email', [LoginSettingsController::class, 'resetEmail'])->name('login-code-email.destroy');
    }

    if (Features::enabled(Features::MAIL)) {
        Route::get('mail-settings', [MailSettingsController::class, 'show'])->name('mail-settings.show');
        Route::put('mail-settings', [MailSettingsController::class, 'update'])->middleware('lir.company-writable')->name('mail-settings.update');
        Route::post('mail-settings/test', [MailSettingsController::class, 'test'])->middleware('throttle:10,1')->middleware('lir.company-writable')->name('mail-settings.test');
    }

    if (Features::enabled(Features::MENU)) {
        Route::get('menu', [MenuController::class, 'show'])->name('menu.show');
        Route::put('menu', [MenuController::class, 'update'])->middleware('lir.company-writable')->name('menu.update');
        Route::delete('menu', [MenuController::class, 'destroy'])->middleware('lir.company-writable')->name('menu.destroy');
    }

    if (Features::enabled(Features::ACCESS)) {
        Route::get('users', [UsersController::class, 'index'])->name('users.index');
        Route::post('users', [UsersController::class, 'store'])->middleware('throttle:30,1')->middleware('lir.company-writable')->name('users.store');
        Route::put('users/{user}', [UsersController::class, 'update'])->middleware('lir.company-writable')->name('users.update');
        Route::delete('users/{user}', [UsersController::class, 'destroy'])->name('users.destroy');
        Route::post('users/{user}/invite', [UsersController::class, 'invite'])->middleware('throttle:10,1')->middleware('lir.company-writable')->name('users.invite');
        Route::post('users/{user}/reset-password', [UsersController::class, 'resetPassword'])->middleware('throttle:10,1')->middleware('lir.company-writable')->name('users.reset-password');
        Route::post('users/{user}/reset-link', [UsersController::class, 'sendResetLink'])->middleware('throttle:10,1')->middleware('lir.company-writable')->name('users.reset-link');
        Route::post('users/{user}/verification', [UsersController::class, 'sendVerification'])->middleware('throttle:10,1')->middleware('lir.company-writable')->name('users.verification');

        Route::get('users/{user}/avatar', [UserAvatarController::class, 'show'])->name('users.avatar.show');
        Route::post('users/{user}/avatar', [UserAvatarController::class, 'store'])->middleware('throttle:30,1')->middleware('lir.company-writable')->name('users.avatar.store');
        Route::delete('users/{user}/avatar', [UserAvatarController::class, 'destroy'])->middleware('lir.company-writable')->name('users.avatar.destroy');

        Route::get('roles', [RolesController::class, 'index'])->name('roles.index');
        Route::post('roles', [RolesController::class, 'store'])->middleware('lir.company-writable')->name('roles.store');
        Route::put('roles/{role}', [RolesController::class, 'update'])->middleware('lir.company-writable')->name('roles.update');
        Route::delete('roles/{role}', [RolesController::class, 'destroy'])->middleware('lir.company-writable')->name('roles.destroy');
    }

    if (Tenancy::enabled()) {
        Route::get('tenants', [TenantsController::class, 'index'])->name('tenants.index');
        Route::post('tenants', [TenantsController::class, 'store'])->middleware('throttle:10,1')->name('tenants.store');
        Route::post('tenants/switch', [TenantsController::class, 'switch'])->name('tenants.switch');

        if (Subscription::enabled()) {
            Route::get('subscription', [SubscriptionController::class, 'show'])->name('subscription.show');
            Route::post('subscription', [SubscriptionController::class, 'store'])->middleware('throttle:10,1')->name('subscription.store');
            Route::get('subscription-renewals/{renewal}/proof', [SubscriptionController::class, 'proof'])->name('subscription.proof');
            Route::get('subscription/history', [SubscriptionController::class, 'history'])->name('subscription.history');
            Route::get('tenants/{tenant}/renewals', [SubscriptionController::class, 'historyOfCompany'])->name('tenants.renewals');
            Route::get('subscription-renewals', [SubscriptionController::class, 'pending'])->name('subscription.renewals');
            Route::post('subscription-renewals/{renewal}', [SubscriptionController::class, 'decide'])->name('subscription.decide');
            Route::put('tenants/{tenant}/subscription', [TenantsController::class, 'updateSubscription'])->name('tenants.subscription.update');
        }

        Route::get('tenants/{tenant}', [TenantsController::class, 'show'])->name('tenants.show');
        Route::post('tenants/{tenant}/invitations', [TenantsController::class, 'invite'])->middleware('throttle:30,1')->name('tenants.invitations.store');
        Route::post('tenants/{tenant}/invitations/{invitation}', [TenantsController::class, 'resendInvitation'])->middleware('throttle:10,1')->name('tenants.invitations.resend');
        Route::delete('tenants/{tenant}/invitations/{invitation}', [TenantsController::class, 'cancelInvitation'])->name('tenants.invitations.destroy');
        Route::put('tenants/{tenant}', [TenantsController::class, 'update'])->name('tenants.update');
        Route::post('tenants/{tenant}/identity', [TenantsController::class, 'updateIdentity'])->middleware('throttle:30,1')->name('tenants.identity.update');
        Route::delete('tenants/{tenant}', [TenantsController::class, 'destroy'])->name('tenants.destroy');
        Route::get('tenants/{tenant}/members', [TenantsController::class, 'members'])->name('tenants.members.index');
        Route::put('tenants/{tenant}/members/{user}', [TenantsController::class, 'updateMember'])->name('tenants.members.update');
        Route::delete('tenants/{tenant}/members/{user}', [TenantsController::class, 'removeMember'])->name('tenants.members.destroy');
    }

    if (ApiTokens::enabled()) {
        Route::get('api-tokens', [ApiTokensController::class, 'index'])->name('api-tokens.index');
        Route::post('api-tokens', [ApiTokensController::class, 'store'])->middleware(['throttle:10,1', 'lir.company-writable'])->name('api-tokens.store');
        Route::get('api-tokens/{token}', [ApiTokensController::class, 'show'])->middleware('throttle:20,1')->name('api-tokens.show');
        Route::put('api-tokens/{token}', [ApiTokensController::class, 'update'])->middleware('lir.company-writable')->name('api-tokens.update');
        Route::post('api-tokens/{token}/regenerate', [ApiTokensController::class, 'regenerate'])->middleware(['throttle:10,1', 'lir.company-writable'])->name('api-tokens.regenerate');
        Route::delete('api-tokens/{token}', [ApiTokensController::class, 'destroy'])->name('api-tokens.destroy');
    }

    if (Webhooks::enabled()) {
        Route::get('webhooks', [WebhooksController::class, 'index'])->name('webhooks.index');
        Route::post('webhooks', [WebhooksController::class, 'store'])->middleware('lir.company-writable')->name('webhooks.store');
        Route::get('webhooks/{webhook}', [WebhooksController::class, 'show'])->middleware('throttle:20,1')->name('webhooks.show');
        Route::put('webhooks/{webhook}', [WebhooksController::class, 'update'])->middleware('lir.company-writable')->name('webhooks.update');
        Route::delete('webhooks/{webhook}', [WebhooksController::class, 'destroy'])->name('webhooks.destroy');
        Route::post('webhooks/{webhook}/secret', [WebhooksController::class, 'regenerate'])->middleware(['throttle:10,1', 'lir.company-writable'])->name('webhooks.secret');
        Route::post('webhooks/{webhook}/test', [WebhooksController::class, 'test'])->middleware(['throttle:10,1', 'lir.company-writable'])->name('webhooks.test');
        Route::get('webhooks/{webhook}/deliveries', [WebhooksController::class, 'deliveries'])->name('webhooks.deliveries');
    }

    if (Features::enabled(Features::NOTIFICATIONS)) {
        Route::get('notifications', [NotificationController::class, 'index'])->withoutMiddleware('lir.verified')->name('notifications.index');
        Route::post('notifications/read/{notification?}', [NotificationController::class, 'read'])->withoutMiddleware('lir.verified')->name('notifications.read');
    }

    if (Features::enabled(Features::SITE)) {
        Route::middleware('lir.platform:main')->get('site', [SiteSettingsController::class, 'show'])->name('site.show');
        Route::middleware('lir.platform:main')->post('site', [SiteSettingsController::class, 'update'])->middleware('throttle:30,1')->name('site.update');
    }

    // Ganti email sendiri (dikonfirmasi lewat alamat baru). Terbuka sebelum verifikasi: alamat yang salah ketik bisa diganti.
    Route::get('email-change', [EmailChangeController::class, 'show'])->withoutMiddleware('lir.verified')->name('email-change.status');
    Route::post('email-change', [EmailChangeController::class, 'store'])->withoutMiddleware('lir.verified')->middleware('throttle:6,1')->name('email-change.store');
    Route::post('email-change/resend', [EmailChangeController::class, 'resend'])->withoutMiddleware('lir.verified')->middleware('throttle:6,1')->name('email-change.resend');
    Route::delete('email-change', [EmailChangeController::class, 'destroy'])->withoutMiddleware('lir.verified')->name('email-change.destroy');

    // Username sendiri; menjawab "tidak aktif" sampai username dinyalakan.
    Route::get('username', [UsernameController::class, 'show'])->name('username.show');
    Route::put('username', [UsernameController::class, 'update'])->middleware('throttle:10,1')->name('username.update');

    if (Features::enabled(Features::SESSIONS)) {
        Route::get('login-history', [SessionController::class, 'mine'])->withoutMiddleware('lir.verified')->name('login-history.mine');
        Route::get('users/{user}/login-history', [SessionController::class, 'ofUser'])->name('login-history.user');
        Route::middleware('lir.platform:main')->get('session-policy', [SessionController::class, 'showPolicy'])->name('session-policy.show');
        Route::middleware('lir.platform:main')->put('session-policy', [SessionController::class, 'updatePolicy'])->name('session-policy.update');
        Route::middleware('lir.platform:main')->get('login-notice', [SessionController::class, 'showLoginNotice'])->name('login-notice.show');
        Route::middleware('lir.platform:main')->put('login-notice', [SessionController::class, 'updateLoginNotice'])->name('login-notice.update');
    }

    if (Features::enabled(Features::SSO)) {
        Route::middleware('lir.platform:main')->get('sso', [SsoSettingsController::class, 'show'])->name('sso.show');
        Route::middleware('lir.platform:main')->put('sso', [SsoSettingsController::class, 'update'])->name('sso.update');
        Route::middleware('lir.platform:main')->post('sso/test', [SsoSettingsController::class, 'test'])->middleware('throttle:10,1')->name('sso.test');
    }

    if (Features::enabled(Features::DESIGN)) {
        Route::get('design', [DesignSettingsController::class, 'show'])->name('design.show');
        Route::put('design', [DesignSettingsController::class, 'update'])->middleware('lir.company-writable')->name('design.update');
        Route::middleware('lir.platform:main')->get('auth-page', [AuthPageController::class, 'show'])->name('auth-page.show');
        Route::middleware('lir.platform:main')->put('auth-page', [AuthPageController::class, 'update'])->name('auth-page.update');
    }

    if (Features::enabled(Features::HEALTH)) {
        Route::middleware('lir.platform')->get('health', [SystemHealthController::class, 'show'])->middleware('throttle:30,1')->name('health.show');

        // Dengan hak sendiri (queue_ability), orang yang bekerja di perusahaan default juga boleh; selain itu superadmin saja.
        Route::middleware('lir.platform:queue')->prefix('monitor')->name('monitor.')->group(function () {
            // Batas per rute: halaman ini memperbarui diri terus-menerus, dan itu tidak boleh menghabiskan jatah tombolnya.
            Route::get('/', [QueueMonitorController::class, 'overview'])->middleware('throttle:60,1,lir-monitor-overview')->name('overview');
            Route::get('runs', [QueueMonitorController::class, 'runs'])->middleware('throttle:60,1,lir-monitor-runs')->name('runs');
            Route::get('tasks', [QueueMonitorController::class, 'tasks'])->middleware('throttle:30,1,lir-monitor-tasks')->name('tasks');
            Route::post('tasks/{key}/run', [QueueMonitorController::class, 'runTask'])->middleware('throttle:10,1,lir-monitor-tasks-run')->name('tasks.run');
            Route::post('tasks/{key}/pause', [QueueMonitorController::class, 'pauseTask'])->middleware('throttle:30,1,lir-monitor-tasks-pause')->name('tasks.pause');
            Route::delete('tasks/{key}/pause', [QueueMonitorController::class, 'resumeTask'])->middleware('throttle:30,1,lir-monitor-tasks-resume')->name('tasks.resume');
            Route::get('failed', [QueueMonitorController::class, 'failed'])->middleware('throttle:30,1,lir-monitor-failed')->name('failed');
            Route::post('failed/retry', [QueueMonitorController::class, 'retryAll'])->middleware('throttle:10,1,lir-monitor-failed-retry-all')->name('failed.retry-all');
            Route::delete('failed', [QueueMonitorController::class, 'flush'])->middleware('throttle:10,1,lir-monitor-failed-flush')->name('failed.flush');
            Route::post('failed/{id}/retry', [QueueMonitorController::class, 'retry'])->middleware('throttle:30,1,lir-monitor-failed-retry')->name('failed.retry');
            Route::delete('failed/{id}', [QueueMonitorController::class, 'forget'])->middleware('throttle:30,1,lir-monitor-failed-forget')->name('failed.forget');
        });
    }

    // Integrasi milik tiap perusahaan; tiap bagian dijaga haknya sendiri di controller.
    if (Features::enabled(Features::INTEGRATIONS)) {
        Route::prefix('integrations')->name('integrations.')->group(function () {
            Route::get('/', [IntegrationsController::class, 'show'])->middleware('throttle:60,1')->name('show');
            Route::put('{section}', [IntegrationsController::class, 'update'])->middleware(['throttle:30,1', 'lir.company-writable'])->name('update');
            Route::post('{section}/test', [IntegrationsController::class, 'test'])->middleware('throttle:10,1')->name('test');
        });
    }

    if (Features::enabled(Features::COMMANDS)) {
        Route::middleware('lir.platform')->get('commands', [CommandsController::class, 'index'])->middleware('throttle:30,1')->name('commands.index');
    }

    if (Features::enabled(Features::DOCS)) {
        Route::get('docs', [DocsController::class, 'index'])->middleware('throttle:60,1')->name('docs.index');
        Route::get('docs/{topic}', [DocsController::class, 'show'])->middleware('throttle:60,1')->name('docs.show');
    }

    if (Features::enabled(Features::LICENSE)) {
        Route::middleware('lir.platform:main')->get('license', [LicenseController::class, 'show'])->name('license.show');
        Route::middleware('lir.platform:main')->post('license/activate', [LicenseController::class, 'activate'])->middleware('throttle:10,1')->name('license.activate');
        Route::middleware('lir.platform:main')->post('license/upload', [LicenseController::class, 'upload'])->middleware('throttle:10,1')->name('license.upload');
        Route::middleware('lir.platform:main')->post('license/check', [LicenseController::class, 'check'])->middleware('throttle:10,1')->name('license.check');
    }

    if (Features::enabled(Features::AUDIT)) {
        Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');
        Route::middleware('lir.platform')->get('audit-log/checkpoints', [AuditLogController::class, 'checkpoints'])->name('audit-log.checkpoints');
        Route::get('audit-log/export', [AuditLogController::class, 'export'])->middleware('throttle:10,1')->name('audit-log.export');
        Route::middleware('lir.platform')->post('audit-log/verify', [AuditLogController::class, 'verify'])->middleware('throttle:10,1')->name('audit-log.verify');
    }
});
