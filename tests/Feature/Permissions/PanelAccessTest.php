<?php

use App\Enums\UserStatus;
use Filament\Facades\Filament;

dataset('panel access matrix', [
    'owner' => ['owner', ['admin', 'pos', 'warehouse', 'driver']],
    'manager' => ['manager', ['admin', 'pos', 'warehouse']],
    'seller' => ['seller', ['admin']],
    'cashier' => ['cashier', ['pos']],
    'inventory' => ['inventory', ['admin', 'warehouse']],
    'accountant' => ['accountant', ['admin']],
    'driver' => ['driver', ['driver']],
    'cpa' => ['cpa', ['admin']],
]);

it('gives each role access only to its panels', function (string $role, array $panels) {
    $user = userWithRole($role);

    foreach (['admin', 'pos', 'warehouse', 'driver'] as $panelId) {
        expect($user->canAccessPanel(Filament::getPanel($panelId)))
            ->toBe(in_array($panelId, $panels, true), "{$role} on {$panelId}");
    }
})->with('panel access matrix');

it('blocks an active role holder from a panel they are not granted', function () {
    $seller = userWithRole('seller');

    expect($seller->canAccessPanel(Filament::getPanel('pos')))->toBeFalse();
});

it('blocks deactivated users from every panel even when their role allows it', function () {
    $owner = userWithRole('owner', ['status' => UserStatus::Deactivated]);

    foreach (['admin', 'pos', 'warehouse', 'driver'] as $panelId) {
        expect($owner->canAccessPanel(Filament::getPanel($panelId)))->toBeFalse();
    }
});

it('blocks invited users until they set a password', function () {
    $user = userWithRole('seller', ['status' => UserStatus::Invited]);

    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();
});
