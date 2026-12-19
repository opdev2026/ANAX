<?php

namespace App\Filament\Warehouse\Pages;

use App\Enums\PutawayTaskStatus;
use App\Models\PutawayTask;
use App\Services\Inventory\WarehouseAccessService;
use App\Services\Receiving\ReceivingException;
use App\Services\Warehouse\PutawayService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;

/**
 * Open put-away tasks in the warehouses the user can see. The worker scans the bin they put the stock in; the bin is
 * checked (type, status, capacity) before the stock moves.
 */
class PutawayQueue extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownOnSquareStack;

    protected static string|\UnitEnum|null $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Put-away';

    protected static ?string $title = 'Put-away queue';

    protected string $view = 'filament.warehouse.pages.putaway-queue';

    /** @var array<int, string> */
    public array $binCodes = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('view_any_putaway_task') ?? false;
    }

    /**
     * @return Collection<int, PutawayTask>
     */
    #[Computed]
    public function tasks(): Collection
    {
        $query = PutawayTask::query()
            ->whereIn('status', [PutawayTaskStatus::Pending->value, PutawayTaskStatus::InProgress->value])
            ->with(['product', 'suggestedLocation', 'fromLocation'])
            ->orderBy('id');

        return $query
            ->whereHas('fromLocation', fn (Builder $location) => app(WarehouseAccessService::class)
                ->scopeToVisibleWarehouses($location, auth()->user()))
            ->limit(200)
            ->get();
    }

    public function complete(int $taskId): void
    {
        $code = trim($this->binCodes[$taskId] ?? '');

        if ($code === '') {
            Notification::make()->title('Scan the bin first.')->danger()->send();

            return;
        }

        try {
            app(PutawayService::class)->complete(auth()->user(), PutawayTask::query()->findOrFail($taskId), $code);

            unset($this->binCodes[$taskId], $this->tasks);
            Notification::make()->title('Put away')->success()->send();
        } catch (ReceivingException $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();
        }
    }
}
