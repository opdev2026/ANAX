<?php

namespace App\Services\Users;

use App\Enums\ApprovalRuleKey;
use App\Enums\UserStatus;
use App\Models\User;
use App\Models\UserApprovalLimit;
use App\Notifications\UserInvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

/**
 * User lifecycle: invite, deactivate, reactivate, force a password reset. Users are deactivated, never deleted.
 */
class UserService
{
    /**
     * Creates an invited user with roles and optional limits, then sends the password-setup invitation.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $roleNames
     * @param  list<array{rule_key: ApprovalRuleKey|string, max_value_cents?: int|null, max_percent?: float|int|null}>  $approvalLimits
     */
    public function invite(array $attributes, array $roleNames, array $approvalLimits = []): User
    {
        $user = DB::transaction(function () use ($attributes, $roleNames, $approvalLimits): User {
            $user = User::query()->create([
                ...$attributes,
                'status' => UserStatus::Invited,
            ]);

            $user->syncRoles($roleNames);
            $this->syncApprovalLimits($user, $approvalLimits);

            return $user;
        });

        $token = Password::broker()->createToken($user);

        $user->notify(new UserInvitationNotification($token));

        return $user;
    }

    /**
     * Deactivates the user, destroys their sessions immediately and records who did it.
     */
    public function deactivate(User $user, ?User $actor = null): User
    {
        return DB::transaction(function () use ($user, $actor): User {
            $user->forceFill([
                'status' => UserStatus::Deactivated,
                'deactivated_at' => now(),
                'deactivated_by' => $actor?->id,
            ])->save();

            $this->destroySessions($user);

            activity()
                ->performedOn($user)
                ->causedBy($actor)
                ->event('deactivated')
                ->log('User deactivated');

            return $user;
        });
    }

    public function reactivate(User $user, ?User $actor = null): User
    {
        return DB::transaction(function () use ($user, $actor): User {
            $user->forceFill([
                'status' => UserStatus::Active,
                'deactivated_at' => null,
                'deactivated_by' => null,
            ])->save();

            activity()
                ->performedOn($user)
                ->causedBy($actor)
                ->event('reactivated')
                ->log('User reactivated');

            return $user;
        });
    }

    /**
     * Flags the user to set a new password on next sign-in and signs them out everywhere.
     */
    public function forcePasswordReset(User $user, ?User $actor = null): User
    {
        return DB::transaction(function () use ($user, $actor): User {
            $user->forceFill(['must_reset_password' => true])->save();

            $this->destroySessions($user);

            activity()
                ->performedOn($user)
                ->causedBy($actor)
                ->event('password_reset_forced')
                ->log('Password reset forced');

            return $user;
        });
    }

    /**
     * Moves open orders and customers from one user to another. Filled in by Phase 03 and Phase 09.
     *
     * TODO(phase-03, phase-09): move purchase orders, sales orders and customers owned by $from to $to.
     *
     * @return int Number of records reassigned.
     */
    public function reassignRecords(User $from, User $to): int
    {
        return 0;
    }

    /**
     * Replaces the user's approval limit overrides with the given set. Restores trashed rows for reused rules.
     *
     * @param  list<array{rule_key: ApprovalRuleKey|string, max_value_cents?: int|null, max_percent?: float|int|null}>  $limits
     */
    public function syncApprovalLimits(User $user, array $limits): void
    {
        DB::transaction(function () use ($user, $limits): void {
            $keptIds = [];

            foreach ($limits as $limit) {
                $ruleKey = $limit['rule_key'] instanceof ApprovalRuleKey
                    ? $limit['rule_key']
                    : ApprovalRuleKey::from($limit['rule_key']);

                $row = UserApprovalLimit::withTrashed()->firstOrNew([
                    'user_id' => $user->id,
                    'rule_key' => $ruleKey->value,
                ]);

                if ($row->trashed()) {
                    $row->restore();
                }

                $row->fill([
                    'max_value_cents' => $limit['max_value_cents'] ?? null,
                    'max_percent' => $limit['max_percent'] ?? null,
                ])->save();

                $keptIds[] = $row->getKey();
            }

            UserApprovalLimit::query()
                ->where('user_id', $user->id)
                ->whereNotIn('id', $keptIds)
                ->delete();
        });
    }

    private function destroySessions(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
    }
}
