<?php

namespace Artwork\Modules\User\Services;

use Artwork\Modules\Shift\Services\ShiftRuleRevalidationService;
use Artwork\Modules\User\Models\UserContract;
use Artwork\Modules\User\Repositories\UserContractRepository;
use Illuminate\Support\Facades\DB;

class UserContractService
{
    public function __construct(
        protected UserContractRepository $userContractRepository,
        protected ShiftRuleRevalidationService $shiftRuleRevalidationService,
    ) {
    }

    public function getAll()
    {
        return $this->userContractRepository->getAll();
    }

    /**
     * Vorlagen mit Verwendungszahlen (users_count, shift_rules_count) für die Einstellungsliste.
     */
    public function getAllWithUsage(): \Illuminate\Database\Eloquent\Collection
    {
        return $this->userContractRepository->getAllWithUsage();
    }

    public function create(array $data)
    {
        return $this->userContractRepository->create($data);
    }

    public function update(UserContract $userContract, array $data)
    {
        return $this->userContractRepository->update($userContract, $data);
    }

    /**
     * Vertragsvorlage löschen. Die Verträge der Personen (user_contract_assigns) bleiben mit ihren
     * eigenen Werten und Zeiträumen bestehen und verlieren nur den Verweis auf die Vorlage. Die
     * Regelzuordnungen der Vorlage entfallen mit ihr: Für diese Personen gelten danach keine
     * Schichtregeln mehr, bis sie wieder eine Vorlage erhalten. Deshalb werden sie neu geprüft, damit
     * offene automatische Verstöße nicht bis zum nächsten Prüflauf stehen bleiben.
     */
    public function delete(UserContract $userContract)
    {
        $affectedUserIds = $userContract->userContractAssigns()->pluck('user_id')->unique()->values()->all();

        $deleted = DB::transaction(function () use ($userContract): bool {
            $userContract->userContractAssigns()->update(['user_contract_id' => null]);
            $userContract->shiftRules()->detach();

            return (bool) $this->userContractRepository->delete($userContract);
        });

        $this->shiftRuleRevalidationService->revalidateForUsers($affectedUserIds);

        return $deleted;
    }
}
