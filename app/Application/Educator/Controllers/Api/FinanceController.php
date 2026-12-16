<?php

namespace App\Application\Educator\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Traits\Api\ApiResponseTrait;
use Domain\Project\Services\AssignmentFinanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinanceController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private AssignmentFinanceService $finance)
    {
    }

    public function index(): JsonResponse
    {
        return $this->responseData([
            'finance' => $this->finance->educatorOverview((int) auth('educator-api')->id()),
        ]);
    }

    public function startStage(int $stageId): JsonResponse
    {
        return $this->responseData([
            'stage' => $this->finance->updateStageWork(
                $stageId,
                (int) auth('educator-api')->id(),
                'start'
            ),
        ]);
    }

    public function submitStage(Request $request, int $stageId): JsonResponse
    {
        $data = $request->validate([
            'note' => ['required', 'string', 'min:5', 'max:1500'],
        ]);

        return $this->responseData([
            'stage' => $this->finance->updateStageWork(
                $stageId,
                (int) auth('educator-api')->id(),
                'submit',
                $data['note']
            ),
        ]);
    }
}
