<?php

namespace Houlokmah\TenancyBatchFix;

use Illuminate\Bus\BatchFactory;
use Illuminate\Bus\BatchRepository;
use Illuminate\Bus\DatabaseBatchRepository;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
use Stancl\Tenancy\Events\TenancyBootstrapped;

class TenancyBatchFixServiceProvider extends ServiceProvider
{
    /**
     * Register the service provider.
     *
     * DatabaseBatchRepository must NOT be a singleton in a multi-tenant app.
     * QueueTenancyBootstrapper calls DB::purge('tenant') after each job,
     * which sets the cached connection's PDO to null. A singleton would hold
     * that stale object for every subsequent job, causing "prepare() on null".
     *
     * NOTE: BusServiceProvider is a DeferrableProvider. The first time
     * BatchRepository is resolved, it loads and re-registers the binding as
     * a singleton(), overriding this bind(). To counteract this, we re-apply
     * bind() on every TenancyBootstrapped event and in Queue::before() in boot().
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/tenancy-batch-fix.php', 'tenancy-batch-fix');

        $this->bindBatchRepository();
    }

    /**
     * Bootstrap the service provider.
     */
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/tenancy-batch-fix.php' => config_path('tenancy-batch-fix.php'),
            ], 'tenancy-batch-fix-config');
        }

        // Re-bind whenever tenancy is bootstrapped (covers both queue workers
        // AND the scheduler's runForMultiple tenant iteration).
        // TenancyBootstrapped fires after DatabaseTenancyBootstrapper::connectToTenant()
        // has run, so DB::connection() inside the closure will resolve to the live
        // tenant connection at the time BatchRepository is actually used.
        // Calling bind() also invokes dropStaleInstances(), clearing any previously
        // cached singleton that BusServiceProvider (a DeferrableProvider) may have
        // registered when BatchRepository was first resolved.
        Event::listen(TenancyBootstrapped::class, function () {
            $this->bindBatchRepository();
        });

        // Also re-bind before each queued job as a safety net for cases where
        // the TenancyBootstrapped event does not fire (e.g. central-connection jobs).
        Queue::before(function () {
            $this->bindBatchRepository();
        });
    }

    /**
     * Bind BatchRepository and DatabaseBatchRepository as non-singletons.
     *
     * Using bind() instead of singleton() creates a fresh instance per resolution,
     * always wrapping the current active connection. bind() also calls
     * dropStaleInstances(), clearing any previously cached singleton.
     */
    protected function bindBatchRepository(): void
    {
        $this->app->bind(DatabaseBatchRepository::class, function ($app) {
            return new DatabaseBatchRepository(
                $app->make(BatchFactory::class),
                $app->make('db')->connection($this->getBatchConnection()),
                $this->getBatchTable(),
            );
        });

        $this->app->bind(BatchRepository::class, function ($app) {
            return $app->make(DatabaseBatchRepository::class);
        });
    }

    /**
     * Get the configured batch table name.
     */
    protected function getBatchTable(): string
    {
        return config('tenancy-batch-fix.table')
            ?? config('queue.batching.table', 'job_batches');
    }

    /**
     * Get the configured batch database connection.
     *
     * Returns null by default, which means "use the current default connection"
     * — this is important for tenant-awareness, as the default connection
     * switches to 'tenant' during tenancy bootstrapping.
     */
    protected function getBatchConnection(): ?string
    {
        return config('tenancy-batch-fix.connection')
            ?? config('queue.batching.database');
    }
}
