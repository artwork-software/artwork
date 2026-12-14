<?php

namespace Artwork\Modules\User\Repositories;

use Artwork\Modules\User\Models\UserContract;
use Illuminate\Support\Facades\DB;

class UserContractRepository
{
    public function getAll(): \Illuminate\Database\Eloquent\Collection
    {
        return UserContract::all();
    }

    /**
     * Vorlagen für die Einstellungsliste: users_count = Personen mit einem Vertragszeitraum aus dieser
     * Vorlage, shift_rules_count = zugeordnete Schichtregeln.
     */
    public function getAllWithUsage(): \Illuminate\Database\Eloquent\Collection
    {
        return UserContract::query()
            ->withCount([
                'userContractAssigns as users_count' => static function ($query): void {
                    $query->select(DB::raw('count(distinct user_id)'));
                },
                'shiftRules',
            ])
            ->orderBy('name')
            ->get();
    }

    public function create(array $data): UserContract
    {
        return UserContract::create($data);
    }

    public function update(UserContract $userContract, array $data): UserContract
    {
        $userContract->update($data);
        return $userContract;
    }

    public function delete(UserContract $userContract): bool
    {
        return $userContract->delete();
    }
}
