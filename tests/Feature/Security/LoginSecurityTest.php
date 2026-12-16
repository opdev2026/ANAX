<?php

use App\Filament\Auth\Login;
use App\Models\LoginAttempt;
use App\Models\UserDevice;
use App\Services\Security\LoginSecurityService;
use App\Settings\SecuritySettings;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Login as LoginEvent;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function () {
    $settings = app(SecuritySettings::class);
    $settings->max_failed_logins = 3;
    $settings->lockout_minutes = 15;
    $settings->save();
});

it('locks an email after the configured number of failed attempts', function () {
    $service = app(LoginSecurityService::class);

    LoginAttempt::factory()->count(2)->create(['email' => 'locked@example.test']);

    expect($service->isLockedOut('locked@example.test'))->toBeFalse();

    LoginAttempt::factory()->create(['email' => 'locked@example.test']);

    expect($service->isLockedOut('locked@example.test'))->toBeTrue();
});

it('unlocks once the failures fall outside the lockout window', function () {
    $service = app(LoginSecurityService::class);

    LoginAttempt::factory()->count(3)->create([
        'email' => 'cooldown@example.test',
        'created_at' => now()->subMinutes(16),
    ]);

    expect($service->isLockedOut('cooldown@example.test'))->toBeFalse();
});

it('refuses sign-in on the login page while the email is locked out', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $user = userWithRole('seller', ['email' => 'lockout@example.test']);

    LoginAttempt::factory()->count(3)->create(['email' => 'lockout@example.test']);

    Livewire::test(Login::class)
        ->set('data.email', 'lockout@example.test')
        ->set('data.password', 'password')
        ->call('authenticate')
        ->assertHasErrors(['data.email']);

    expect(auth()->check())->toBeFalse()
        ->and($user->fresh()->last_login_at)->toBeNull();
});

it('records failed attempts from the login page against the user', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $user = userWithRole('seller', ['email' => 'failure@example.test']);

    Livewire::test(Login::class)
        ->set('data.email', 'failure@example.test')
        ->set('data.password', 'wrong-password')
        ->call('authenticate');

    expect(LoginAttempt::query()->where('email', 'failure@example.test')->where('succeeded', false)->where('user_id', $user->id)->count())
        ->toBe(1);
});

it('locks the login page on exactly the configured failed attempt, not earlier', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    userWithRole('seller', ['email' => 'counted@example.test']);
    $allowed = app(SecuritySettings::class)->max_failed_logins;

    $attempt = fn (string $password) => Livewire::test(Login::class)
        ->set('data.email', 'counted@example.test')
        ->set('data.password', $password)
        ->call('authenticate');

    foreach (range(1, $allowed - 1) as $ignored) {
        $attempt('wrong-password');
    }

    expect(app(LoginSecurityService::class)->isLockedOut('counted@example.test'))->toBeFalse();

    $attempt('wrong-password');

    expect(app(LoginSecurityService::class)->isLockedOut('counted@example.test'))->toBeTrue();
});

it('records successful sign-ins and updates the last login', function () {
    $user = userWithRole('seller');

    event(new LoginEvent('web', $user, false));

    expect($user->fresh()->last_login_at)->not->toBeNull()
        ->and(LoginAttempt::query()->where('user_id', $user->id)->where('succeeded', true)->count())->toBe(1);
});

it('detects a new device for alerting roles and alerts the owners and the user', function () {
    $owner = ownerUser();
    $manager = userWithRole('manager');

    $service = app(LoginSecurityService::class);

    expect($service->detectNewDevice($manager, '10.0.0.5', 'Browser A'))->toBeTrue()
        ->and($service->detectNewDevice($manager, '10.0.0.5', 'Browser A'))->toBeFalse()
        ->and(UserDevice::query()->where('user_id', $manager->id)->count())->toBe(1);

    expect(DatabaseNotification::query()->where('notifiable_id', $owner->id)->exists())->toBeTrue()
        ->and(DatabaseNotification::query()->where('notifiable_id', $manager->id)->exists())->toBeTrue();
});

it('ignores new devices for roles without new-device alerts', function () {
    $seller = userWithRole('seller');

    expect(app(LoginSecurityService::class)->detectNewDevice($seller, '10.0.0.5', 'Browser A'))->toBeFalse()
        ->and(UserDevice::query()->count())->toBe(0);
});

it('signs out a user outside their login hours', function () {
    Carbon\Carbon::setTestNow(Carbon\Carbon::parse('2026-12-12 20:00:00', 'America/Los_Angeles'));

    $user = userWithRole('cashier', [
        'login_hours_start' => '08:00:00',
        'login_hours_end' => '17:00:00',
    ]);

    $this->actingAs($user)->get('/pos')->assertRedirect();

    expect(auth('web')->check())->toBeFalse();

    Carbon\Carbon::setTestNow();
});

it('allows a user inside their login hours and IP range', function () {
    Carbon\Carbon::setTestNow(Carbon\Carbon::parse('2026-12-12 10:00:00', 'America/Los_Angeles'));

    $user = userWithRole('cashier', [
        'login_hours_start' => '08:00:00',
        'login_hours_end' => '17:00:00',
        'allowed_ip_ranges' => ['10.0.0.0/8'],
    ]);

    $this->actingAs($user)
        ->withServerVariables(['REMOTE_ADDR' => '10.1.2.3'])
        ->get('/pos')
        ->assertOk();

    Carbon\Carbon::setTestNow();
});

it('signs out a user from an address outside their allowed ranges', function () {
    Carbon\Carbon::setTestNow(Carbon\Carbon::parse('2026-12-12 10:00:00', 'America/Los_Angeles'));

    $user = userWithRole('cashier', ['allowed_ip_ranges' => ['10.0.0.0/8']]);

    $this->actingAs($user)
        ->withServerVariables(['REMOTE_ADDR' => '192.168.1.9'])
        ->get('/pos')
        ->assertRedirect();

    expect(auth('web')->check())->toBeFalse();

    Carbon\Carbon::setTestNow();
});

it('signs in with email and password only, with no verification code step', function () {
    $owner = ownerUser();

    Livewire::test(Login::class)
        ->fillForm(['email' => $owner->email, 'password' => 'password'])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect();

    expect(auth()->id())->toBe($owner->id)
        ->and(Schema::hasColumns('users', ['app_authentication_secret', 'app_authentication_recovery_codes', 'has_email_authentication']))->toBeFalse();
});
