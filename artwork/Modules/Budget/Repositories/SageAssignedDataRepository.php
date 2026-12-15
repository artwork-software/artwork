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

    /**
     * Kopien derselben Sage-Zeile in Projektgruppen: gleiche Sage-ID, Konten, Kostenträger, Kostenstelle
     * und gleicher Betrag.
     *
     * @return Collection<int, SageAssignedData>
     */
    public function findGroupCopies(SageAssignedData $sageAssignedData): Collection
    {
        return SageAssignedData::query()
            ->whereKeyNot($sageAssignedData->getKey())
            ->where('is_group_copy', true)
            ->where('sage_id', $sageAssignedData->sage_id)
            ->where('kto_soll', $sageAssignedData->kto_soll)
            ->where('kto_haben', $sageAssignedData->kto_haben)
            ->where('kst_traeger', $sageAssignedData->kst_traeger)
            ->where('kst_stelle', $sageAssignedData->kst_stelle)
            ->get()
            ->filter(
                static fn (SageAssignedData $copy): bool =>
                    abs((float) $copy->buchungsbetrag - (float) $sageAssignedData->buchungsbetrag) < 0.005
            )
            ->values();
    }
}
