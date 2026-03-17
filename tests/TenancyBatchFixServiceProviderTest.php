<?php

namespace Houlokmah\TenancyBatchFix\Tests;

use Illuminate\Bus\BatchRepository;
use Illuminate\Bus\DatabaseBatchRepository;
use Illuminate\Queue\Events\JobProcessing;
use ReflectionProperty;
use Stancl\Tenancy\Events\TenancyBootstrapped;

class TenancyBatchFixServiceProviderTest extends TestCase
{
    public function test_batch_repository_is_fresh_after_rebind(): void
    {
        // First resolution triggers BusServiceProvider (deferred) which overrides
        // our bind() with singleton(). This is expected and is the exact problem
        // we solve. The fix works because event listeners re-apply bind().
        $first = $this->app->make(BatchRepository::class);

        // Fire TenancyBootstrapped to trigger rebind (simulates real workflow)
        $tenancy = $this->createMock(\Stancl\Tenancy\Tenancy::class);
        event(new TenancyBootstrapped($tenancy));

        // After rebind, instances should be fresh (not singleton)
        $second = $this->app->make(BatchRepository::class);
        $third = $this->app->make(BatchRepository::class);

        $this->assertNotSame($second, $third, 'BatchRepository should not be a singleton after rebind');
    }

    public function test_database_batch_repository_is_fresh_after_rebind(): void
    {
        $first = $this->app->make(DatabaseBatchRepository::class);

        $tenancy = $this->createMock(\Stancl\Tenancy\Tenancy::class);
        event(new TenancyBootstrapped($tenancy));

        $second = $this->app->make(DatabaseBatchRepository::class);
        $third = $this->app->make(DatabaseBatchRepository::class);

        $this->assertNotSame($second, $third, 'DatabaseBatchRepository should not be a singleton after rebind');
    }

    public function test_batch_repository_is_database_batch_repository_instance(): void
    {
        $instance = $this->app->make(BatchRepository::class);

        $this->assertInstanceOf(DatabaseBatchRepository::class, $instance);
    }

    public function test_rebind_clears_stale_singleton_on_tenancy_bootstrapped(): void
    {
        // Simulate BusServiceProvider overriding with singleton
        $this->app->singleton(BatchRepository::class, function ($app) {
            return $app->make(DatabaseBatchRepository::class);
        });

        // Resolve to cache the singleton
        $stale = $this->app->make(BatchRepository::class);
        $alsoStale = $this->app->make(BatchRepository::class);
        $this->assertSame($stale, $alsoStale, 'Should be same singleton before event');

        // Fire TenancyBootstrapped to trigger rebind
        $tenancy = $this->createMock(\Stancl\Tenancy\Tenancy::class);
        event(new TenancyBootstrapped($tenancy));

        // Now it should be a fresh instance (not the stale singleton)
        $fresh = $this->app->make(BatchRepository::class);
        $this->assertNotSame($stale, $fresh, 'Should be a fresh instance after TenancyBootstrapped');

        // And subsequent resolutions should also be fresh (not singleton)
        $another = $this->app->make(BatchRepository::class);
        $this->assertNotSame($fresh, $another, 'Should create new instance each time after rebind');
    }

    public function test_queue_before_triggers_rebind(): void
    {
        // Simulate BusServiceProvider overriding with singleton
        $this->app->singleton(BatchRepository::class, function ($app) {
            return $app->make(DatabaseBatchRepository::class);
        });

        $stale = $this->app->make(BatchRepository::class);

        // Fire JobProcessing event (Queue::before)
        $job = $this->createMock(\Illuminate\Contracts\Queue\Job::class);
        $job->method('getConnectionName')->willReturn('database');
        event(new JobProcessing('database', $job));

        $fresh = $this->app->make(BatchRepository::class);
        $this->assertNotSame($stale, $fresh, 'Should be fresh after Queue::before');
    }

    public function test_uses_default_batch_table(): void
    {
        $this->app['config']->set('queue.batching.table', 'custom_batches');

        // Re-register to pick up new config
        (new \Houlokmah\TenancyBatchFix\TenancyBatchFixServiceProvider($this->app))->register();

        $instance = $this->app->make(DatabaseBatchRepository::class);

        $reflection = new ReflectionProperty(DatabaseBatchRepository::class, 'table');
        $reflection->setAccessible(true);

        $this->assertEquals('custom_batches', $reflection->getValue($instance));
    }

    public function test_package_config_overrides_queue_config(): void
    {
        $this->app['config']->set('queue.batching.table', 'default_batches');
        $this->app['config']->set('tenancy-batch-fix.table', 'override_batches');

        (new \Houlokmah\TenancyBatchFix\TenancyBatchFixServiceProvider($this->app))->register();

        $instance = $this->app->make(DatabaseBatchRepository::class);

        $reflection = new ReflectionProperty(DatabaseBatchRepository::class, 'table');
        $reflection->setAccessible(true);

        $this->assertEquals('override_batches', $reflection->getValue($instance));
    }

    public function test_config_is_publishable(): void
    {
        $registered = $this->app['config']->get('tenancy-batch-fix');

        $this->assertIsArray($registered, 'Package config should be merged');
        $this->assertArrayHasKey('table', $registered);
        $this->assertArrayHasKey('connection', $registered);
    }
}
