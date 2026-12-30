<?php

use App\Email\Starters;
use App\Http\Controllers\AbuseReportController;
use App\Http\Controllers\AccessRequestController;
use App\Http\Controllers\Admin\AbuseReportsController;
use App\Http\Controllers\Admin\AccessRequestsController;
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Campaigns\CampaignActionController;
use App\Http\Controllers\Campaigns\CampaignController;
use App\Http\Controllers\Contacts\ContactBulkController;
use App\Http\Controllers\Contacts\ContactController;
use App\Http\Controllers\Contacts\CustomFieldController;
use App\Http\Controllers\Contacts\ExportContactsController;
use App\Http\Controllers\Contacts\GroupController;
use App\Http\Controllers\Contacts\ImportController;
use App\Http\Controllers\Contacts\SegmentController;
use App\Http\Controllers\Contacts\SuppressionController;
use App\Http\Controllers\Content\DesignController;
use App\Http\Controllers\Content\EmailPreviewController;
use App\Http\Controllers\Content\MediaController;
use App\Http\Controllers\Content\TemplateController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\Teams\TeamInvitationController;
use App\Http\Controllers\Tracking\SesWebhookController;
use App\Http\Controllers\Tracking\TrackingController;
use App\Http\Middleware\EnsureAdministrator;
use App\Http\Middleware\EnsureTeamMembership;
use Illuminate\Support\Facades\Route;

Route::get('/', [LandingController::class, 'show'])->defaults('locale', 'es')->name('home');
Route::get('en', [LandingController::class, 'show'])->defaults('locale', 'en')->name('home.en');
Route::get('guias', [GuideController::class, 'index'])->name('guides.index');
Route::get('guias/{guide}', [GuideController::class, 'show'])->whereIn('guide', array_keys(config()->array('guides')))->name('guides.show');
Route::post('access', [AccessRequestController::class, 'store'])->middleware('throttle:5,10,access-store')->name('access.store');
Route::withoutMiddleware('web')->group(function () {
    Route::get('robots.txt', [LandingController::class, 'robots'])->name('robots');
    Route::get('sitemap.xml', [LandingController::class, 'sitemap'])->name('sitemap');
});

Route::patch('locale', LocaleController::class)->middleware('throttle:30,1,locale-update')->name('locale.update');

// Without session or cookies: it is requested by email programs.
Route::withoutMiddleware('web')->group(function () {
    Route::get('t/o/{token}', [TrackingController::class, 'open'])->name('tracking.open');
    Route::get('t/c/{token}', [TrackingController::class, 'click'])->name('tracking.click');
    Route::get('u/{token}', [TrackingController::class, 'confirmUnsubscribe'])->name('tracking.unsubscribe');
    Route::post('u/{token}', [TrackingController::class, 'unsubscribe']);
    Route::post('webhooks/ses/{connection}', SesWebhookController::class)->where('connection', 'platform|[A-Za-z0-9]{40}')->name('webhooks.ses');
});
Route::get('media/{file}', [MediaController::class, 'show'])->withoutMiddleware('web')->name('media.show');

Route::get('abuse', [AbuseReportController::class, 'create'])->name('abuse.create');
Route::post('abuse', [AbuseReportController::class, 'store'])->middleware('throttle:5,10,abuse-store')->name('abuse.store');

Route::prefix('admin')->name('admin.')
    ->middleware(['auth', 'verified', EnsureAdministrator::class])
    ->group(function () {
        Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');
        Route::get('companies/{company}', [CompanyController::class, 'show'])->name('companies.show');
        Route::put('companies/{company}', [CompanyController::class, 'update'])->name('companies.update');
        Route::get('reports', [AbuseReportsController::class, 'index'])->name('reports.index');
        Route::put('reports/{report}', [AbuseReportsController::class, 'update'])->name('reports.update');
        Route::get('requests', [AccessRequestsController::class, 'index'])->name('requests.index');
        Route::put('requests/{accessRequest}', [AccessRequestsController::class, 'update'])->name('requests.update');
        Route::delete('requests/{accessRequest}', [AccessRequestsController::class, 'destroy'])->name('requests.destroy');
    });

Route::prefix('{current_team}')
    ->middleware(['auth', 'verified', EnsureTeamMembership::class])
    ->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        Route::prefix('campaigns')->name('campaigns.')->group(function () {
            Route::get('/', [CampaignController::class, 'index'])->name('index');
            Route::post('/', [CampaignController::class, 'store'])->name('store');
            Route::post('audience', [CampaignController::class, 'audienceCount'])->middleware('throttle:60,1,campaign-audience')->name('audience');
            Route::get('{campaign}', [CampaignController::class, 'show'])->name('show');
            Route::put('{campaign}', [CampaignController::class, 'update'])->middleware('throttle:60,1,campaign-update')->name('update');
            Route::delete('{campaign}', [CampaignController::class, 'destroy'])->name('destroy');
            Route::post('{campaign}/duplicate', [CampaignController::class, 'duplicate'])->name('duplicate');
            Route::post('{campaign}/start', [CampaignActionController::class, 'start'])->name('start');
            Route::post('{campaign}/unschedule', [CampaignActionController::class, 'unschedule'])->name('unschedule');
            Route::post('{campaign}/pause', [CampaignActionController::class, 'pause'])->name('pause');
            Route::post('{campaign}/resume', [CampaignActionController::class, 'resume'])->name('resume');
            Route::post('{campaign}/cancel', [CampaignActionController::class, 'cancel'])->name('cancel');
            Route::post('{campaign}/resolve', [CampaignActionController::class, 'resolve'])->name('resolve');
        });

        Route::prefix('templates')->name('templates.')->group(function () {
            Route::get('/', [TemplateController::class, 'index'])->name('index');
            Route::post('/', [TemplateController::class, 'store'])->name('store');
            Route::get('{template}', [TemplateController::class, 'edit'])->name('edit');
            Route::put('{template}', [TemplateController::class, 'update'])->middleware('throttle:60,1,template-update')->name('update');
            Route::post('{template}/duplicate', [TemplateController::class, 'duplicate'])->name('duplicate');
            Route::delete('{template}', [TemplateController::class, 'destroy'])->name('destroy');
        });

        Route::get('designs/{design}', [DesignController::class, 'show'])->whereIn('design', [...Starters::NAMES, '[0-9]{1,18}'])->middleware('throttle:120,1,designs-show')->name('designs.show');
        Route::post('email/preview', [EmailPreviewController::class, 'show'])->middleware('throttle:60,1,email-preview')->name('email.preview');
        Route::post('email/test', [EmailPreviewController::class, 'send'])->middleware('throttle:5,1,email-test')->name('email.test');

        Route::get('images', [MediaController::class, 'index'])->name('images.index');
        Route::post('images', [MediaController::class, 'store'])->middleware('throttle:60,1,images-store')->name('images.store');
        Route::delete('images/{media}', [MediaController::class, 'destroy'])->name('images.destroy');

        Route::prefix('contacts')->name('contacts.')->group(function () {
            Route::get('/', [ContactController::class, 'index'])->name('index');
            Route::get('export', ExportContactsController::class)->middleware('throttle:10,1,contacts-export')->name('export');
            Route::get('create', [ContactController::class, 'create'])->name('create');
            Route::post('/', [ContactController::class, 'store'])->name('store');
            Route::post('bulk', ContactBulkController::class)->name('bulk');
            Route::get('{contact}', [ContactController::class, 'show'])->name('show');
            Route::put('{contact}', [ContactController::class, 'update'])->name('update');
            Route::delete('{contact}', [ContactController::class, 'destroy'])->name('destroy');
            Route::post('{contact}/unsubscribe', [ContactController::class, 'unsubscribe'])->name('unsubscribe');

            Route::get('groups', [GroupController::class, 'index'])->name('groups.index');
            Route::post('groups/{kind}', [GroupController::class, 'store'])->name('groups.store');
            Route::put('groups/{kind}/{group}', [GroupController::class, 'update'])->name('groups.update');
            Route::delete('groups/{kind}/{group}', [GroupController::class, 'destroy'])->name('groups.destroy');
            Route::post('fields', [CustomFieldController::class, 'store'])->name('fields.store');
            Route::put('fields/{field}', [CustomFieldController::class, 'update'])->name('fields.update');
            Route::delete('fields/{field}', [CustomFieldController::class, 'destroy'])->name('fields.destroy');

            Route::get('segments', [SegmentController::class, 'index'])->name('segments.index');
            Route::get('segments/create', [SegmentController::class, 'create'])->name('segments.create');
            Route::post('segments', [SegmentController::class, 'store'])->name('segments.store');
            Route::post('segments/preview', [SegmentController::class, 'preview'])->middleware('throttle:60,1,segments-preview')->name('segments.preview');
            Route::get('segments/{segment}', [SegmentController::class, 'edit'])->name('segments.edit');
            Route::put('segments/{segment}', [SegmentController::class, 'update'])->name('segments.update');
            Route::delete('segments/{segment}', [SegmentController::class, 'destroy'])->name('segments.destroy');

            Route::get('suppressions', [SuppressionController::class, 'index'])->name('suppressions.index');
            Route::post('suppressions', [SuppressionController::class, 'store'])->middleware('throttle:20,1,suppressions-store')->name('suppressions.store');
            Route::delete('suppressions/{suppression}', [SuppressionController::class, 'destroy'])->name('suppressions.destroy');

            Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
            Route::post('imports', [ImportController::class, 'store'])->middleware('throttle:10,1,imports-store')->name('imports.store');
            Route::get('imports/{import}', [ImportController::class, 'show'])->name('imports.show');
            Route::post('imports/{import}/start', [ImportController::class, 'start'])->name('imports.start');
            Route::post('imports/{import}/resume', [ImportController::class, 'resume'])->name('imports.resume');
            Route::post('imports/{import}/cancel', [ImportController::class, 'cancel'])->name('imports.cancel');
            Route::get('imports/{import}/errors', [ImportController::class, 'errors'])->name('imports.errors');
        });
    });

Route::middleware(['auth'])->group(function () {
    Route::post('invitations/{invitation}/accept', [TeamInvitationController::class, 'accept'])->name('invitations.accept');
    Route::delete('invitations/{invitation}', [TeamInvitationController::class, 'decline'])->name('invitations.decline');
});

require __DIR__.'/settings.php';
