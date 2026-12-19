<?php

namespace App\Filament\Warehouse\Pages;

use App\Enums\ReplenishmentTaskStatus;
use App\Filament\Warehouse\Concerns\ResolvesWarehouseScans;
use App\Models\ReplenishmentTask;
use App\Services\Approvals\ApprovalException;
use App\Services\Inventory\InventoryException;
use App\Services\Inventory\WarehouseAccessService;
use App\Services\InventoryControl\InventoryControlException;
use App\Services\InventoryControl\ReplenishmentService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;

/**
 * Refill tasks for pick faces. The worker scans the bin the stock comes from and the pick face it goes to.
 */
class ReplenishmentQueue extends Page
{
    use ResolvesWarehouseScans;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static string|\UnitEnum|null $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Replenishment';

    protected static ?string $title = 'Replenishment queue';

    protected string $view = 'filament.warehouse.pages.replenishment-queue';

    /** @var array<int, string> */
    public array $fromCodes = [];

    /** @var array<int, string> */
    public array $toCodes = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('perform_replenishment') ?? false;
    }

    /**
     * @return Collection<int, ReplenishmentTask>
     */
    #[Computed]
    public function tasks(): Collection
    {
        return ReplenishmentTask::query()
            ->with(['product', 'lot', 'fromLocation', 'toLocation'])
            ->whereIn('status', [ReplenishmentTaskStatus::Open->value, ReplenishmentTaskStatus::InProgress->value])
            ->whereHas('fromLocation', fn ($location) => app(WarehouseAccessService::class)->scopeToVisibleWarehouses($location, auth()->user()))
            ->orderBy('id')
            ->limit(200)
            ->get();
    }

    public function complete(int $taskId): void
    {
        $task = ReplenishmentTask::query()->findOrFail($taskId);
        $from = $this->findBin($this->fromCodes[$taskId] ?? '');
        $to = $this->findBin($this->toCodes[$taskId] ?? '');

        if ($from === null || $to === null) {
            Notification::make()->title('Scan both bins.')->danger()->send();

            return;
        }

        try {
            app(ReplenishmentService::class)->complete(auth()->user(), $task, $from, $to);

            unset($this->fromCodes[$taskId], $this->toCodes[$taskId], $this->tasks);
            Notification::make()->title('Replenished')->success()->send();
        } catch (InventoryControlException|InventoryException|ApprovalException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
        }
    }
}
