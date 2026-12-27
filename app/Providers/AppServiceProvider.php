<?php

namespace App\Providers;

use App\Listeners\RecordAuthActivity;
use App\Mail\Providers\SesClientFactory;
use App\Tenancy\TeamContext;
use Aws\Sqs\SqsClient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TeamContext::class);
        $this->app->singleton(SesClientFactory::class);
        $this->app->singleton(SqsClient::class, fn () => new SqsClient([
            'region' => explode('.', (string) parse_url(config()->string('malka.ses_queue_url'), PHP_URL_HOST))[1] ?? 'us-east-1',
            'version' => 'latest',
            // The queue waits up to 10 seconds for messages.
            'http' => ['connect_timeout' => 5, 'timeout' => 20],
        ]));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Event::subscribe(RecordAuthActivity::class);
        // Anything else would reach PostgreSQL as an invalid number.
        foreach (['campaign', 'contact', 'domain', 'field', 'group', 'import', 'media', 'report', 'segment', 'suppression', 'template'] as $id) {
            Route::pattern($id, '[0-9]{1,18}');
        }

        Route::pattern('token', '[0-9a-z-]{36,62}');
        Route::pattern('kind', 'lists|tags');
        Route::pattern('file', '[0-9a-f-]{36}\.(jpg|png|gif)');

        TrustProxies::at(config()->array('malka.trusted_proxies'));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Fails in development and tests when a query loads relations lazily.
        Model::preventLazyLoading(! app()->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
