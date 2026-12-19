<?php

namespace App\Providers\Filament;

use App\Http\Controllers\LabelPrintJobHtmlController;
use App\Http\Controllers\PurchaseOrderDocumentController;
use App\Http\Controllers\StockCountSheetController;
use App\Providers\Filament\Concerns\ConfiguresPanelAuth;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    use ConfiguresPanelAuth;

    public function panel(Panel $panel): Panel
    {
        return $this->configurePanelAuth($panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->navigationGroups([
                'Catalog',
                'Purchasing',
                'Warehouse',
                'Sales',
                'POS',
                'Accounting',
                'Online Store',
                'Reports',
                'Approvals',
                'Administration',
            ])
            ->colors([
                'primary' => Color::Amber,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            // Inside the panel so the printable order gets the panel's sign-in, active-user and login-window checks.
            ->authenticatedRoutes(function (): void {
                Route::get('purchase-orders/{purchaseOrder}/document', PurchaseOrderDocumentController::class)
                    ->name('purchase-orders.document');
                Route::get('label-print-jobs/{labelPrintJob}/html', LabelPrintJobHtmlController::class)
                    ->name('label-print-jobs.html');
                Route::get('stock-counts/{stockCount}/sheet', StockCountSheetController::class)
                    ->name('stock-counts.sheet');
            })
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
                FilamentInfoWidget::class,
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
        );
    }
}
