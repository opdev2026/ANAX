<?php

use App\Enums\ApprovalRuleKey;
use App\Enums\UserStatus;
use App\Http\Middleware\EnsureUserIsActive;
use App\Models\User;
use App\Models\UserApprovalLimit;
use App\Notifications\UserInvitationNotification;
use App\Policies\UserPolicy;
use App\Services\Users\UserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;

it('invites a user with roles and limits and sends the password setup link', function () {
    Notification::fake();

    $user = app(UserService::class)->invite(
        ['name' => 'New Seller', 'email' => 'new.seller@example.test'],
        ['seller'],
        [['rule_key' => ApprovalRuleKey::DiscountOverLimit, 'max_percent' => 10]],
    );

    expect($user->status)->toBe(UserStatus::Invited)
        ->and($user->password)->toBeNull()
        ->and($user->hasRole('seller'))->toBeTrue()
        ->and(UserApprovalLimit::query()->where('user_id', $user->id)->value('max_percent'))->toEqual(10.0);

    Notification::assertSentTo($user, UserInvitationNotification::class);
});

it('deactivates a user, destroys their sessions and blocks sign-in', function () {
    $user = userWithRole('seller');
    $actor = ownerUser();

    DB::table('sessions')->insert([
        'id' => 'session-of-seller',
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'test',
        'payload' => 'x',
        'last_activity' => now()->timestamp,
    ]);

    app(UserService::class)->deactivate($user, $actor);

    $user->refresh();

    expect($user->status)->toBe(UserStatus::Deactivated)
        ->and($user->deactivated_at)->not->toBeNull()
        ->and($user->deactivated_by)->toBe($actor->id)
        ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
        ->and($user->canAccessPanel(Filament\Facades\Filament::getPanel('admin')))->toBeFalse();
});

it('blocks a deactivated user on their next request', function () {
    $user = userWithRole('seller');
    $this->actingAs($user);

    app(UserService::class)->deactivate($user);

    $this->actingAs($user->fresh())
        ->get('/admin')
        ->assertForbidden();
});

it('reactivates a deactivated user', function () {
    $user = userWithRole('seller', ['status' => UserStatus::Deactivated]);

    app(UserService::class)->reactivate($user, ownerUser());

    expect($user->fresh()->status)->toBe(UserStatus::Active)
        ->and($user->fresh()->deactivated_at)->toBeNull();
});

it('forces a password reset and kills sessions', function () {
    $user = userWithRole('seller');

    DB::table('sessions')->insert([
        'id' => 'session-before-reset',
        'user_id' => $user->id,
        'payload' => 'x',
        'last_activity' => now()->timestamp,
    ]);

    app(UserService::class)->forcePasswordReset($user, ownerUser());

    expect($user->fresh()->must_reset_password)->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse();
});

it('redirects a user who must reset their password to their profile', function () {
    $user = userWithRole('seller', ['must_reset_password' => true]);

    $this->actingAs($user)
        ->get('/admin')
        ->assertRedirect('/admin/profile');
});

it('clears the reset flag when the password changes', function () {
    $user = userWithRole('seller', ['must_reset_password' => true]);

    $user->update(['password' => 'a-brand-new-password']);

    expect($user->fresh()->must_reset_password)->toBeFalse();
});

it('never allows deleting a user, even for the owner', function () {
    $user = userWithRole('seller');

    expect((new UserPolicy)->delete(ownerUser(), $user))->toBeFalse()
        ->and(Gate::forUser(ownerUser())->denies('delete', $user))->toBeTrue();
});

it('lets the seller only see the users list when they hold view_any_user', function () {
    $seller = userWithRole('seller');

    $this->actingAs($seller)
        ->get('/admin/users')
        ->assertForbidden();
});

it('signs out inactive users through the middleware', function () {
    $user = User::factory()->create(['status' => UserStatus::Invited]);
    $request = Request::create('/admin', 'GET');
    $request->setUserResolver(fn () => $user);
    $request->setLaravelSession(app('session')->driver());

    $response = app(EnsureUserIsActive::class)->handle($request, fn () => response('ok'));

    expect($response->getStatusCode())->toBe(302);
});
