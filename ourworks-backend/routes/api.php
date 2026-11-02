<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\AdultConfirmationController;
use App\Http\Controllers\AppealController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\ChapterController;
use App\Http\Controllers\ChapterOrderController;
use App\Http\Controllers\ContentRulesController;
use App\Http\Controllers\CurrentUserController;
use App\Http\Controllers\EmailChangeController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\MarkdownPreviewController;
use App\Http\Controllers\Moderation;
use App\Http\Controllers\Moderation\EvidenceLockController;
use App\Http\Controllers\Moderation\ModerationLogController;
use App\Http\Controllers\Moderation\SuspensionController;
use App\Http\Controllers\Moderation\TagModerationController;
use App\Http\Controllers\Moderation\WorkModerationController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PreferencesController;
use App\Http\Controllers\PseudonymAvatarController;
use App\Http\Controllers\PseudonymController;
use App\Http\Controllers\PublicConfigController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\UserAvatarController;
use App\Http\Controllers\UserWorkController;
use App\Http\Controllers\WorkController;
use App\Http\Controllers\WorkCoverController;
use App\Http\Controllers\WorkImageController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::post('/register', [RegisteredUserController::class, 'store'])
            ->middleware('throttle:register')
            ->name('register');

        Route::post('/login', [AuthenticatedSessionController::class, 'store'])
            ->middleware('throttle:login')
            ->name('login');

        Route::post('/two-factor-challenge', [TwoFactorChallengeController::class, 'store'])
            ->middleware('throttle:two-factor')
            ->name('two-factor.challenge');

        Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
            ->middleware('auth:sanctum')
            ->name('logout');

        Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
            ->middleware('throttle:password-reset')
            ->name('password.email');

        Route::post('/reset-password', [NewPasswordController::class, 'store'])
            ->middleware('throttle:password-reset')
            ->name('password.store');

        Route::post('/email/verify/{id}/{hash}', VerifyEmailController::class)
            ->middleware(['auth:sanctum', 'signed:relative', 'throttle:6,1'])
            ->name('verification.verify');

        Route::post('/email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
            ->middleware(['auth:sanctum', 'throttle:6,1'])
            ->name('verification.send');
    });

    Route::get('/config', PublicConfigController::class)->name('config');
    Route::get('/content-rules', ContentRulesController::class)->name('content-rules');
    Route::get('/legal/{page}', LegalPageController::class)->name('legal.show');

    Route::get('/tags/categories', [TagController::class, 'categories'])->name('tags.categories');
    Route::get('/tags/suggestions', [TagController::class, 'suggestions'])
        ->middleware('throttle:suggestions')
        ->name('tags.suggestions');
    Route::get('/tags/lookup', [TagController::class, 'lookup'])
        ->middleware('throttle:suggestions')
        ->name('tags.lookup');
    Route::get('/tags/{tag}', [TagController::class, 'show'])->whereNumber('tag')->name('tags.show');

    Route::get('/works', [WorkController::class, 'index'])->name('works.index');
    Route::get('/works/{work}', [WorkController::class, 'show'])->name('works.show');
    Route::get('/works/{work}/chapters/{chapter}', [ChapterController::class, 'show'])
        ->middleware('block-ai-crawlers')
        ->scopeBindings()
        ->name('works.chapters.show');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/user', [CurrentUserController::class, 'show'])->name('user.show');

        Route::post('/user/email/confirm/{id}/{hash}', [EmailChangeController::class, 'confirm'])
            ->middleware(['signed:relative', 'throttle:6,1'])
            ->name('user.email.confirm');
        Route::delete('/user/email/pending', [EmailChangeController::class, 'destroy'])->name('user.email.cancel');

        Route::middleware('throttle:reauthenticate')->group(function () {
            Route::put('/user/password', [PasswordController::class, 'update'])->name('user.password.update');

            Route::post('/user/two-factor', [TwoFactorController::class, 'store'])->name('user.two-factor.store');
            Route::post('/user/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('user.two-factor.confirm');
            Route::delete('/user/two-factor', [TwoFactorController::class, 'destroy'])->name('user.two-factor.destroy');
            Route::post('/user/two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('user.two-factor.recovery-codes');

            Route::post('/user/email', [EmailChangeController::class, 'store'])->name('user.email.store');
            Route::delete('/user', [AccountController::class, 'destroy'])->name('user.destroy');
        });

        Route::post('/user/adult-confirmation', AdultConfirmationController::class)->name('user.adult-confirmation');
        Route::put('/user/preferences', [PreferencesController::class, 'update'])->name('user.preferences.update');

        // Not behind the suspension check: a suspended account must be able to appeal.
        Route::get('/user/appeals', [AppealController::class, 'index'])->name('user.appeals.index');
        Route::post('/appeals', [AppealController::class, 'store'])
            ->middleware('throttle:appeals')
            ->name('appeals.store');

        Route::post('/reports', [ReportController::class, 'store'])
            ->middleware('throttle:reports')
            ->name('reports.store');

        // Suspended accounts can read and delete, but these refuse to create or change anything.
        Route::middleware(['verified', 'not-suspended'])->group(function () {
            Route::middleware('throttle:uploads')->group(function () {
                Route::post('/user/avatar', [UserAvatarController::class, 'store'])->name('user.avatar.store');
                Route::post('/user/pseudonyms/{pseudonym}/avatar', [PseudonymAvatarController::class, 'store'])
                    ->can('update', 'pseudonym')
                    ->name('user.pseudonyms.avatar.store');
                Route::post('/works/{work}/cover', [WorkCoverController::class, 'store'])
                    ->can('update', 'work')
                    ->name('works.cover.store');
                Route::post('/works/{work}/images', [WorkImageController::class, 'store'])
                    ->can('update', 'work')
                    ->name('works.images.store');
            });

            Route::delete('/user/avatar', [UserAvatarController::class, 'destroy'])->name('user.avatar.destroy');
            Route::delete('/user/pseudonyms/{pseudonym}/avatar', [PseudonymAvatarController::class, 'destroy'])
                ->can('update', 'pseudonym')
                ->name('user.pseudonyms.avatar.destroy');

            Route::apiResource('/user/pseudonyms', PseudonymController::class)
                ->only(['index', 'store', 'update', 'destroy'])
                ->names('user.pseudonyms');

            Route::get('/user/works', [UserWorkController::class, 'index'])->name('user.works.index');

            Route::post('/markdown/preview', MarkdownPreviewController::class)
                ->middleware('throttle:previews')
                ->name('markdown.preview');

            Route::apiResource('/works', WorkController::class)->only(['store', 'update', 'destroy']);
            Route::delete('/works/{work}/cover', [WorkCoverController::class, 'destroy'])
                ->can('update', 'work')
                ->name('works.cover.destroy');
            Route::put('/works/{work}/chapter-order', [ChapterOrderController::class, 'update'])
                ->can('update', 'work')
                ->name('works.chapter-order.update');
            Route::apiResource('/works.chapters', ChapterController::class)
                ->only(['store', 'update', 'destroy'])
                ->scoped();
        });

        Route::prefix('moderation')->middleware(['can:moderate', 'staff-2fa'])->name('moderation.')->group(function () {
            Route::get('/reports', [Moderation\ReportController::class, 'index'])->name('reports.index');
            Route::get('/appeals', [Moderation\AppealController::class, 'index'])->name('appeals.index');
            Route::put('/appeals/{appeal}', [Moderation\AppealController::class, 'update'])->name('appeals.update');
            Route::put('/reports/{report}', [Moderation\ReportController::class, 'update'])->name('reports.update');

            Route::post('/works/{work}/hide', [WorkModerationController::class, 'store'])
                ->can('moderate', 'work')
                ->name('works.hide');
            Route::delete('/works/{work}/hide', [WorkModerationController::class, 'destroy'])
                ->can('moderate', 'work')
                ->name('works.restore');
            Route::post('/works/{work}/lock', [EvidenceLockController::class, 'store'])
                ->can('moderate', 'work')
                ->name('works.lock');

            Route::get('/pseudonyms', [SuspensionController::class, 'index'])->name('pseudonyms.index');
            Route::get('/pseudonyms/{pseudonym}', [SuspensionController::class, 'show'])->name('pseudonyms.show');
            Route::post('/pseudonyms/{pseudonym}/suspension', [SuspensionController::class, 'store'])->name('pseudonyms.suspend');
            Route::delete('/pseudonyms/{pseudonym}/suspension', [SuspensionController::class, 'destroy'])->name('pseudonyms.unsuspend');

            Route::get('/tags', [TagModerationController::class, 'index'])->name('tags.index');
            Route::put('/tags/{tag}', [TagModerationController::class, 'update'])->name('tags.update');
            Route::post('/tags/{tag}/merge', [TagModerationController::class, 'merge'])->name('tags.merge');

            Route::get('/log', [ModerationLogController::class, 'index'])->name('log.index');
        });

        Route::prefix('admin')->middleware(['can:administer', 'staff-2fa'])->name('admin.')->group(function () {
            Route::get('/users', [Admin\UserController::class, 'index'])->name('users.index');
            Route::put('/users/{user}/role', [Admin\UserController::class, 'updateRole'])->name('users.role.update');
            Route::delete('/users/{user}/two-factor', [Admin\UserController::class, 'resetTwoFactor'])->name('users.two-factor.reset');

            Route::get('/evidence', [Admin\EvidenceController::class, 'index'])->name('evidence.index');
            Route::get('/evidence/{record}', [Admin\EvidenceController::class, 'show'])->name('evidence.show');
            Route::delete('/evidence/{record}/lock', [Admin\EvidenceController::class, 'destroy'])->name('evidence.release');
        });
    });
});
