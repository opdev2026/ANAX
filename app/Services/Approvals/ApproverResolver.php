<?php

namespace App\Services\Approvals;

use App\Enums\ApprovalRuleKey;
use App\Enums\UserStatus;
use App\Models\ApprovalDelegation;
use App\Models\ApprovalRequest;
use App\Models\ApprovalRule;
use App\Models\User;
use App\Models\UserApprovalLimit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Resolves who may decide an approval request.
 *
 * Every public method runs a fixed number of queries regardless of how many users are candidates:
 * candidate approvers, user limit overrides, role limits, active delegations and delegates.
 */
class ApproverResolver
{
    /**
     * Approvers (permission + limit covering the request) plus active delegates of those approvers.
     * The requester is always excluded.
     *
     * @return Collection<int, User>
     */
    public function resolve(ApprovalRuleKey $rule, ?int $valueCents, ?float $percent, int $requesterId): Collection
    {
        $candidates = User::query()
            ->active()
            ->whereNot('id', $requesterId)
            ->permission($rule->permissionName())
            ->get();

        $limits = $this->limitsForUsers($candidates->modelKeys(), $rule);

        $approvers = $candidates->filter(
            fn (User $approver): bool => ($limits[$approver->id][$rule->value] ?? null)?->covers($valueCents, $percent) ?? true,
        );

        $delegateIds = ApprovalDelegation::query()
            ->active()
            ->forRule($rule->value)
            ->whereIn('delegator_id', $approvers->modelKeys())
            ->pluck('delegate_id');

        $delegates = User::query()
            ->active()
            ->whereNot('id', $requesterId)
            ->whereIn('id', $delegateIds)
            ->get();

        return $approvers->merge($delegates)->unique('id')->values();
    }

    /**
     * Whether this user may decide the request now. Escalated requests are also open to the escalation role.
     *
     * To check many requests, build decisionScopeFor() once and call allows() per request instead.
     */
    public function canDecide(ApprovalRequest $request, User $approver): bool
    {
        return $this->decisionScopeFor($approver)->allows($request);
    }

    /**
     * What this approver may decide: their own approve permissions and limits, the same for each active
     * delegator who delegated to them, and the rules whose escalations go to one of their roles.
     *
     * Fixed query count (about 7, plus 6 when the approver holds delegations), however many requests are then checked.
     */
    public function decisionScopeFor(User $approver): ApproverDecisionScope
    {
        if ($approver->status !== UserStatus::Active) {
            return new ApproverDecisionScope($approver->id, [], []);
        }

        $approver->loadMissing(['roles.permissions', 'permissions']);

        $ownLimits = $this->limitsForUsers([$approver->id])[$approver->id] ?? [];

        $grants = array_map(
            fn (string $ruleKey): ApprovalGrant => new ApprovalGrant($ruleKey, $ownLimits[$ruleKey] ?? null),
            $this->approvableRuleKeys($approver),
        );

        $delegations = ApprovalDelegation::query()
            ->active()
            ->where('delegate_id', $approver->id)
            ->get(['id', 'delegator_id', 'rule_keys']);

        if ($delegations->isNotEmpty()) {
            $delegators = User::query()
                ->active()
                ->whereKey($delegations->pluck('delegator_id')->unique()->all())
                ->with(['roles.permissions', 'permissions'])
                ->get()
                ->keyBy('id');

            $delegatorLimits = $this->limitsForUsers($delegators->modelKeys());

            foreach ($delegations as $delegation) {
                $delegator = $delegators->get($delegation->delegator_id);

                if ($delegator === null) {
                    continue;
                }

                foreach ($this->approvableRuleKeys($delegator) as $ruleKey) {
                    if ($delegation->rule_keys !== null && ! in_array($ruleKey, $delegation->rule_keys, true)) {
                        continue;
                    }

                    $grants[] = new ApprovalGrant($ruleKey, $delegatorLimits[$delegator->id][$ruleKey] ?? null, $delegator->id);
                }
            }
        }

        return new ApproverDecisionScope($approver->id, $grants, $this->escalationRuleKeysFor($approver));
    }

    /**
     * Rule keys this user holds the approve permission for. Needs roles.permissions and permissions loaded.
     *
     * @return list<string>
     */
    private function approvableRuleKeys(User $user): array
    {
        $permissionNames = $user->getAllPermissions()->pluck('name');

        $ruleKeys = [];

        foreach (ApprovalRuleKey::cases() as $rule) {
            if ($permissionNames->contains($rule->permissionName())) {
                $ruleKeys[] = $rule->value;
            }
        }

        return $ruleKeys;
    }

    /**
     * Rule keys whose escalated requests go to a role this user holds (owner when the rule names none).
     *
     * @return list<string>
     */
    private function escalationRuleKeysFor(User $user): array
    {
        $roleNames = $user->roles->pluck('name')->all();

        $escalateTo = ApprovalRule::query()->toBase()->pluck('escalate_to_role', 'key');

        $ruleKeys = [];

        foreach (ApprovalRuleKey::cases() as $rule) {
            if (in_array($escalateTo[$rule->value] ?? 'owner', $roleNames, true)) {
                $ruleKeys[] = $rule->value;
            }
        }

        return $ruleKeys;
    }

    /**
     * Limits for the given users: a user override wins; otherwise the most permissive of their roles' limits.
     * Null on a dimension means unlimited.
     *
     * @param  list<int>  $userIds
     * @return array<int, array<string, ApprovalLimit>> user id => rule value => limit
     */
    public function limitsForUsers(array $userIds, ?ApprovalRuleKey $rule = null): array
    {
        if ($userIds === []) {
            return [];
        }

        $overrides = UserApprovalLimit::query()
            ->whereIn('user_id', $userIds)
            ->when($rule, fn (Builder $query) => $query->where('rule_key', $rule->value))
            ->get();

        $roleRows = DB::table('model_has_roles')
            ->join('role_approval_limits', 'role_approval_limits.role_id', '=', 'model_has_roles.role_id')
            ->join('roles', 'roles.id', '=', 'role_approval_limits.role_id')
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->whereIn('model_has_roles.model_id', $userIds)
            ->whereNull('role_approval_limits.deleted_at')
            ->whereNull('roles.deleted_at')
            ->when($rule, fn (QueryBuilder $query) => $query->where('role_approval_limits.rule_key', $rule->value))
            ->select([
                'model_has_roles.model_id',
                'role_approval_limits.rule_key',
                'role_approval_limits.max_value_cents',
                'role_approval_limits.max_percent',
            ])
            ->get();

        $result = [];

        foreach ($overrides as $override) {
            $result[(int) $override->user_id][$override->rule_key->value] = new ApprovalLimit(
                $override->max_value_cents,
                $override->max_percent === null ? null : (float) $override->max_percent,
            );
        }

        foreach ($roleRows->groupBy('model_id') as $userId => $rowsForUser) {
            foreach ($rowsForUser->groupBy('rule_key') as $ruleValue => $rows) {
                if (isset($result[(int) $userId][$ruleValue])) {
                    continue;
                }

                $result[(int) $userId][$ruleValue] = new ApprovalLimit(
                    $this->mostPermissive($rows->pluck('max_value_cents')->map(fn (mixed $value): ?int => $value === null ? null : (int) $value)),
                    $this->mostPermissive($rows->pluck('max_percent')->map(fn (mixed $value): ?float => $value === null ? null : (float) $value)),
                );
            }
        }

        return $result;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, int|float|null>  $values
     */
    private function mostPermissive(\Illuminate\Support\Collection $values): int|float|null
    {
        if ($values->contains(null)) {
            return null;
        }

        return $values->max();
    }
}
