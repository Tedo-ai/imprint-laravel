<?php

declare(strict_types=1);

namespace Imprint\Laravel;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\ServiceProvider;
use Imprint\Client;
use Imprint\Configuration;
use Imprint\Imprint;
use Imprint\Laravel\Database\QueryListener;
use Imprint\Laravel\Http\TraceMiddleware;
use Imprint\Laravel\Queue\JobListener;

class ImprintServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/imprint.php', 'imprint');

        // Register the Configuration as a singleton
        $this->app->singleton(Configuration::class, function ($app) {
            $config = $app['config']['imprint'];

            return new Configuration(
                apiKey: $config['api_key'] ?? '',
                serviceName: $config['service_name'] ?? 'laravel-app',
                ingestUrl: $config['ingest_url'] ?? 'https://api.imprint.cloud/v1/spans',
                enabled: $config['enabled'] ?? true,
                debug: $config['debug'] ?? false,
                batchSize: $config['batch_size'] ?? 100,
                bufferSize: $config['buffer_size'] ?? 1000,
                samplingRate: $config['sampling_rate'] ?? 1.0,
                ignorePaths: $config['ignore_paths'] ?? [],
                ignoreExtensions: $config['ignore_extensions'] ?? [],
            );
        });

        // Register the Client as a singleton
        $this->app->singleton(Client::class, function ($app) {
            return new Client($app->make(Configuration::class));
        });

        // Configure the static facade
        $this->app->resolving(Client::class, function (Client $client, $app) {
            Imprint::configure($app->make(Configuration::class));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../config/imprint.php' => config_path('imprint.php'),
        ], 'imprint-config');

        // Ensure the client is resolved (and Imprint is configured)
        $this->app->make(Client::class);

        $config = $this->app['config']['imprint'];

        // Register HTTP middleware
        if ($config['instrumentation']['http'] ?? true) {
            $this->registerHttpMiddleware();
        }

        // Register database query listener
        if ($config['instrumentation']['database'] ?? true) {
            $this->registerDatabaseListener();
        }

        // Register queue job listener
        if ($config['instrumentation']['queue'] ?? true) {
            $this->registerQueueListener();
        }

        // Register Blade directives
        $this->registerBladeDirectives();
    }

    /**
     * Register the HTTP tracing middleware.
     */
    protected function registerHttpMiddleware(): void
    {
        /** @var \Illuminate\Foundation\Http\Kernel $kernel */
        $kernel = $this->app->make(Kernel::class);

        // Add as the first middleware to capture the full request lifecycle
        $kernel->prependMiddleware(TraceMiddleware::class);
    }

    /**
     * Register the database query listener.
     */
    protected function registerDatabaseListener(): void
    {
        $listener = new QueryListener(
            $this->app->make(Client::class),
            $this->app['config']['imprint']['database_threshold_ms'] ?? 0
        );

        $this->app['events']->listen(
            \Illuminate\Database\Events\QueryExecuted::class,
            [$listener, 'handle']
        );
    }

    /**
     * Register the queue job listener.
     */
    protected function registerQueueListener(): void
    {
        $listener = new JobListener($this->app->make(Client::class));

        $this->app['events']->listen(
            \Illuminate\Queue\Events\JobProcessing::class,
            [$listener, 'onJobProcessing']
        );

        $this->app['events']->listen(
            \Illuminate\Queue\Events\JobProcessed::class,
            [$listener, 'onJobProcessed']
        );

        $this->app['events']->listen(
            \Illuminate\Queue\Events\JobFailed::class,
            [$listener, 'onJobFailed']
        );
    }

    /**
     * Register Blade directives.
     */
    protected function registerBladeDirectives(): void
    {
        if (!$this->app->bound('blade.compiler')) {
            return;
        }

        $this->app['blade.compiler']->directive('imprintMeta', function () {
            return '<?php echo \Imprint\Laravel\View\ImprintMeta::render(); ?>';
        });
    }
}
