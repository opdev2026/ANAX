<?php

namespace App\Filament\Pages;

use App\Services\Expiry\ExpiryDashboardService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Stock by stage and aging bucket, lots expiring in the next 30 days, and the slow-mover count. Values show only with
 * view_cost.
 */
class ExpiryDashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|\UnitEnum|null $navigationGroup = 'Expiry & closeout';

    protected static ?string $navigationLabel = 'Expiry dashboard';

    protected static ?string $title = 'Expiry dashboard';

    protected string $view = 'filament.pages.expiry-dashboard';

    public static function canAccess(): bool
    {
        return Auth::user()?->can('view_expiry_dashboard') ?? false;
    }

    /**
     * @return array{stages: list<array<string, mixed>>, aging: array<string, float>, expiring: mixed, slow_movers: int}
     */
    public function getSummaryProperty(): array
    {
        return app(ExpiryDashboardService::class)->summary();
    }

    public function canSeeValue(): bool
    {
        return (bool) Auth::user()?->can('view_cost');
    }
}
