<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\Role;
use App\Services\Users\UserService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /**
     * New users are invited, not created with a password: roles and limits go through UserService.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $roleIds = $data['roles'] ?? [];
        $approvalLimits = $data['approvalLimits'] ?? [];

        unset($data['roles'], $data['approvalLimits']);

        $roleNames = Role::query()->whereIn('id', $roleIds)->pluck('name')->all();

        return app(UserService::class)->invite(
            UserResource::normalizeFormData($data),
            $roleNames,
            array_map(fn (array $limit): array => [
                'rule_key' => $limit['rule_key'],
                'max_value_cents' => $limit['max_value_cents'] ?? null,
                'max_percent' => $limit['max_percent'] ?? null,
            ], $approvalLimits),
        );
    }
}
