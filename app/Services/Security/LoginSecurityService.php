<?php

namespace App\Services\Security;

use App\Filament\Resources\Users\UserResource;
use App\Models\LoginAttempt;
use App\Models\User;
use App\Models\UserDevice;
use App\Settings\SecuritySettings;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * Failed-login lockout and new-device detection for alerting roles.
 */
class LoginSecurityService
{
    public function __construct(private SecuritySettings $settings) {}

    /**
     * Locked when the email has reached the failure limit within the lockout window.
     */
    public function isLockedOut(string $email): bool
    {
        $failures = LoginAttempt::query()
            ->where('email', $email)
            ->where('succeeded', false)
            ->where('created_at', '>=', now()->subMinutes($this->settings->lockout_minutes))
            ->count();

        return $failures >= $this->settings->max_failed_logins;
    }

    public function recordFailure(string $email, ?User $user, ?string $ip, ?string $userAgent): LoginAttempt
    {
        return LoginAttempt::query()->create([
            'email' => $email,
            'user_id' => $user?->id,
            'ip' => $ip,
            'user_agent' => $userAgent,
            'succeeded' => false,
            'created_at' => now(),
        ]);
    }

    public function recordSuccess(User $user, ?string $ip, ?string $userAgent): LoginAttempt
    {
        // Query builder update: sign-in bookkeeping should not flood the activity log.
        User::query()->whereKey($user->getKey())->update([
            'last_login_at' => now(),
            'last_login_ip' => $ip,
            'updated_at' => now(),
        ]);

        return LoginAttempt::query()->create([
            'email' => $user->email,
            'user_id' => $user->id,
            'ip' => $ip,
            'user_agent' => $userAgent,
            'succeeded' => true,
            'created_at' => now(),
        ]);
    }

    /**
     * Raises a Login security alert to owners and the user when a user in an alerting role signs in from a new device.
     */
    public function detectNewDevice(User $user, ?string $ip, ?string $userAgent): bool
    {
        if (! $user->alertsOnNewDevice()) {
            return false;
        }

        $fingerprint = sha1((string) $userAgent);

        $device = UserDevice::query()
            ->where('user_id', $user->id)
            ->where('fingerprint', $fingerprint)
            ->first();

        if ($device !== null) {
            $device->forceFill(['last_seen_at' => now(), 'ip' => $ip])->save();

            return false;
        }

        UserDevice::query()->create([
            'user_id' => $user->id,
            'fingerprint' => $fingerprint,
            'user_agent' => (string) $userAgent,
            'ip' => $ip,
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ]);

        $body = "New device sign-in for {$user->name} from {$ip}.";

        $recipients = User::query()->active()->withRole('owner')->get()->push($user)->unique('id');

        foreach ($recipients as $recipient) {
            Notification::make()
                ->title('Login security')
                ->body($body)
                ->warning()
                ->actions([
                    Action::make('open')
                        ->label('Open')
                        ->url(UserResource::getUrl('view', ['record' => $user], panel: 'admin')),
                ])
                ->sendToDatabase($recipient);
        }

        return true;
    }
}
