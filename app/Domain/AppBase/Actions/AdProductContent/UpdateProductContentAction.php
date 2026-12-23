<?php

namespace App\Domain\AppBase\Actions\AdProductContent;

use App\Domain\AppBase\Models\AdProductContent;
use App\Domain\AppBase\Repositories\AdProductContentRepository;
use Illuminate\Support\Facades\DB;

class UpdateProductContentAction
{
    public function handle(int $id, array $data): AdProductContent
    {
        DB::beginTransaction();

        try {
            $repository = new AdProductContentRepository(new AdProductContent());
            $productContent = $repository->findById($id);

            if (!$productContent) {
                throw new \Exception('Product content not found');
            }

            $productContent->update($data);

            DB::commit();

            AdProductContent::forgetStorefrontCachesForPlacement((int) $productContent->placement_id);

            return $productContent->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }
}
