<?php

declare(strict_types=1);

namespace Modules\Inventory\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Modules\Catalog\Domain\Contracts\ConfigurationAvailability;
use Modules\Core\Authorization\Permissions;
use Modules\Core\Domain\Events\DomainEvent;
use Modules\Core\Infrastructure\Outbox\EventCatalog;
use Modules\Core\Modules\ModuleServiceProvider;
use Modules\Inventory\Application\Listeners\ReserveStockForOrder;
use Modules\Inventory\Console\ExpireReservationsCommand;
use Modules\Inventory\Console\ReserveMissedOrdersCommand;
use Modules\Inventory\Console\VerifyStockCommand;
use Modules\Inventory\Domain\Contracts\ReservationService;
use Modules\Inventory\Domain\Contracts\StockAvailability;
use Modules\Inventory\Domain\Contracts\StockLedger;
use Modules\Inventory\Domain\Contracts\WarehouseDirectory;
use Modules\Inventory\Domain\Events\ReservationCreated;
use Modules\Inventory\Domain\Events\ReservationFailed;
use Modules\Inventory\Domain\Events\ReservationReleased;
use Modules\Inventory\Domain\Events\StockChanged;
use Modules\Inventory\Domain\Events\StockLow;
use Modules\Inventory\Domain\Models\StockItem;
use Modules\Inventory\Domain\Models\StockMovement;
use Modules\Inventory\Domain\Models\Warehouse;
use Modules\Inventory\Domain\Policies\StockItemPolicy;
use Modules\Inventory\Domain\Policies\StockMovementPolicy;
use Modules\Inventory\Domain\Policies\WarehousePolicy;
use Modules\Inventory\Filament\Dashboard\StockAttentionSource;
use Modules\Inventory\Infrastructure\ChannelConfigurationAvailability;
use Modules\Inventory\Infrastructure\EloquentReservationService;
use Modules\Inventory\Infrastructure\EloquentStockAvailability;
use Modules\Inventory\Infrastructure\EloquentStockLedger;
use Modules\Inventory\Infrastructure\EloquentWarehouseDirectory;
use Throwable;

final class InventoryServiceProvider extends ModuleServiceProvider
{
    public function moduleName(): string
    {
        return 'Inventory';
    }

    public function permissions(): array
    {
        return [
            ...Permissions::crud('inventory.warehouses'),
            'inventory.stock.view',
            'inventory.stock.update',
            'inventory.stock.adjust',
            'inventory.stock.receive',
            'inventory.stock.transfer',
            ...Permissions::readOnly('inventory.movements'),
        ];
    }

    public function attentionSources(): array
    {
        return [StockAttentionSource::class];
    }

    public function register(): void
    {
        $this->mergeConfigFrom($this->manifest()->path('config/inventory.php'), 'inventory');

        $this->app->singleton(WarehouseDirectory::class, EloquentWarehouseDirectory::class);
        $this->app->singleton(StockLedger::class, EloquentStockLedger::class);
        $this->app->singleton(EloquentReservationService::class);
        $this->app->singleton(ReservationService::class, fn ($app): EloquentReservationService => $app->make(EloquentReservationService::class));
        $this->app->singleton(StockAvailability::class, EloquentStockAvailability::class);
        // Catalog extension point: configurable-product availability comes from stock.
        $this->app->singleton(ConfigurationAvailability::class, ChannelConfigurationAvailability::class);
    }

    protected function bootModule(): void
    {
        Gate::policy(Warehouse::class, WarehousePolicy::class);
        Gate::policy(StockItem::class, StockItemPolicy::class);
        Gate::policy(StockMovement::class, StockMovementPolicy::class);

        $this->app->make(EventCatalog::class)->register(
            StockChanged::class,
            StockLow::class,
            ReservationCreated::class,
            ReservationFailed::class,
            ReservationReleased::class,
        );

        $this->loadViewsFrom($this->manifest()->path('resources/views'), 'inventory');

        $this->subscribeToOrderPlaced();

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('inventory:expire-reservations')->everyMinute()->withoutOverlapping()->name('inventory:expire-reservations');
            $schedule->command('inventory:reserve-missed-orders')->everyFiveMinutes()->withoutOverlapping()->name('inventory:reserve-missed-orders');
        });

        if ($this->app->runningInConsole()) {
            $this->commands([ExpireReservationsCommand::class, ReserveMissedOrdersCommand::class, VerifyStockCommand::class]);
        }
    }

    /**
     * Named consumer of `sales.order.placed`: matches the event by its public NAME, never by importing the
     * Sales class. A failure is reported and left to the reserve-missed-orders catch-up; it must never
     * break the request that placed the order.
     */
    private function subscribeToOrderPlaced(): void
    {
        Event::listen('Modules\*\Domain\Events\*', function (string $class, array $payload): void {
            $event = $payload[0] ?? null;

            if (! $event instanceof DomainEvent || $event::eventName() !== ReserveStockForOrder::EVENT) {
                return;
            }

            try {
                $this->app->make(ReserveStockForOrder::class)->consume($event->messageId, $event->payload());
            } catch (Throwable $e) {
                report($e);
            }
        });
    }
}
