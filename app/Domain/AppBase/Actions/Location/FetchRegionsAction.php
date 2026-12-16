<?php

namespace App\Domain\AppBase\Actions\Location;

use App\Domain\AppBase\Repositories\RegionRepository;
use App\Support\Enum\StatusEnum;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class FetchRegionsAction
{
    private RegionRepository $regionRepository;

    public function __construct(RegionRepository $regionRepository)
    {
        $this->regionRepository = $regionRepository;
    }

    /**
     * @param array $data
     * @return LengthAwarePaginator|Collection
     */
    public function handle(array $data = []): LengthAwarePaginator|Collection
    {
        $relations = isset($data['with']) ? [$data['with'] . ":id,title,region_id"] : [];

        if(isset($data['paginated']))
        {
            $perPage = max(1, (int) ($data['per_page'] ?? 10));
            $page = isset($data['page']) ? max(1, (int) $data['page']) : null;
            $pageName = $data['page_name'] ?? 'page';
            $query = $this->regionRepository->builder(
                cols: ['id', 'title'],
                relations: $relations,
                condition: ['status' => StatusEnum::ACTIVE->value]
            );

            $search = trim((string) ($data['search'] ?? ''));
            if ($search !== '') {
                $locales = array_unique([app()->getLocale(), 'ar', 'en']);
                $query->where(function ($query) use ($locales, $search) {
                    foreach ($locales as $locale) {
                        $query->orWhere('title->' . $locale, 'like', '%' . $search . '%');
                    }
                });
            }

            return $query->paginate($perPage, ['*'], $pageName, $page);
        }
        return $this->regionRepository->all(cols: ['id','title'],relations:$relations, condition: ['status'=>StatusEnum::ACTIVE]);
    }
}
