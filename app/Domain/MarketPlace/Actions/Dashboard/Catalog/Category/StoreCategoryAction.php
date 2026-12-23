<?php

namespace App\Domain\MarketPlace\Actions\Dashboard\Catalog\Category;

use App\Domain\MarketPlace\Repositories\Catalog\CategoryRepository;
use App\Support\Services\ImagesServices\ImageService;

class StoreCategoryAction
{
    protected CategoryRepository $categoryRepository;
    protected ImageService $imageService;

    public function __construct(CategoryRepository $categoryRepository, ImageService $imageService)
    {
        $this->categoryRepository = $categoryRepository;
        $this->imageService = $imageService;
    }

    public function handle(array $data = []): ?\Illuminate\Database\Eloquent\Model
    {
        $storedImagePath = null;

        try {
            if (isset($data['image']) && is_object($data['image'])) {
                $file = $data['image'];
                $image = $this->imageService->storeImage($file, 'upload/catalogs/categories', \App\Support\Enum\FileTypesEnum::LOGO);
                $storedImagePath = $image['path'];
                $data['image'] = $storedImagePath;
            }

            $category = $this->categoryRepository->store($data);
            if ($category === null && $storedImagePath !== null) {
                $this->imageService->destroyImg($storedImagePath);
            }

            return $category;
        } catch (\Throwable $exception) {
            if ($storedImagePath !== null) {
                $this->imageService->destroyImg($storedImagePath);
            }

            throw $exception;
        }
    }
}
