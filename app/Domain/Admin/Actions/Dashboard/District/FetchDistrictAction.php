<?php

namespace App\Domain\Admin\Actions\Dashboard\District;

use App\Domain\AppBase\Repositories\DistractRepository;
use App\Support\Enum\StatusEnum;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class FetchDistrictAction
{
    protected DistractRepository $distractRepository;


    public function __construct(DistractRepository $distractRepository)
    {
        $this->distractRepository = $distractRepository;
    }

    public function all(?int $cityId = null, bool $includeInactive = false): Collection
    {
        if ($cityId !== null) {
            return $this->distractRepository->getByCityId($cityId, $includeInactive);
        }

        $conditions = $includeInactive ? [] : ['status' => StatusEnum::ACTIVE];

        return $this->distractRepository->all(cols: ['id', 'title'], condition: $conditions);
    }


    public function handle(): \Illuminate\Database\Eloquent\Builder
    {
        return $this->distractRepository->all();
    }

}

