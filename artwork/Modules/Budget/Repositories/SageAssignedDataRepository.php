<?php

namespace Artwork\Modules\Budget\Repositories;

use Artwork\Core\Database\Repository\BaseRepository;
use Artwork\Modules\Budget\Models\SageAssignedData;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as BaseBuilder;

class SageAssignedDataRepository extends BaseRepository
{

    public function __construct(private readonly SageAssignedData $sageAssignedData)
    {
    }

    public function getNewModelInstance(): SageAssignedData
    {
        return $this->sageAssignedData->newInstance();
    }

    public function getNewModelQuery(): BaseBuilder|Builder
    {
        return $this->sageAssignedData->newModelQuery();
    }

    public function findBySageId(int $sageId): SageAssignedData|null
    {
        return SageAssignedData::bySageId($sageId)->first();
    }

    public function findAllBySageIdExcluded(int $sageId, array $excluded): Collection
    {
        return $this->getNewModelQuery()->whereNotIn('id', $excluded)->where('sage_id', '=', $sageId)->get();
    }

    public function findParentBookingBySageIdKtoSollAndKtoHabenTraeger(
        string $sageId,
        string $ktoSoll,
        string $ktoHaben,
        string $kstTraeger
    ): SageAssignedData|null {
        return $this->getNewModelQuery()
            ->where('sage_id', '=', $sageId)
            ->where('kto_soll', '=', $ktoSoll)
            ->where('kto_haben', '=', $ktoHaben)
            ->where('kst_traeger', '=', $kstTraeger)
            ->where('is_collective_booking', '=', true)
            ->first();
    }

    public function findBookingBySageIdKtoSollAndKtoHabenTraeger(
        string $sageId,
        string $ktoSoll,
        string $ktoHaben,
        string $kstTraeger
    ): SageAssignedData|null {
        return $this->getNewModelQuery()
            ->where('sage_id', '=', $sageId)
            ->where('kto_soll', '=', $ktoSoll)
            ->where('kto_haben', '=', $ktoHaben)
            ->where('kst_traeger', '=', $kstTraeger)
            ->where('is_collective_booking', '=', false)
            ->first();
    }

    /**
     * @return Collection<int, SageAssignedData>
     */
    public function findParentlessBookingsByIdentifiers(
        string $sageId,
        string $ktoSoll,
        string $ktoHaben,
        string $kstTraeger
    ): Collection {
        return SageAssignedData::query()
            ->where('sage_id', '=', $sageId)
            ->where('kto_soll', '=', $ktoSoll)
            ->where('kto_haben', '=', $ktoHaben)
            ->where('kst_traeger', '=', $kstTraeger)
            ->whereNull('parent_booking_id')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, SageAssignedData>
     */
    public function findChildBookingsByIdentifiers(
        string $sageId,
        string $ktoSoll,
        string $ktoHaben,
        string $kstTraeger
    ): Collection {
        return SageAssignedData::query()
            ->where('sage_id', '=', $sageId)
            ->where('kto_soll', '=', $ktoSoll)
            ->where('kto_haben', '=', $ktoHaben)
            ->where('kst_traeger', '=', $kstTraeger)
            ->where('is_collective_booking', '=', false)
            ->whereNotNull('parent_booking_id')
            ->get();
    }
}
