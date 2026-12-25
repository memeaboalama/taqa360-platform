<?php

namespace App\Application\Admin\Controllers\Api;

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
        return $this->responseData(['finance' => $this->finance->adminOverview()]);
    }

    public function createAgreement(Request $request): JsonResponse
    {
        $data = $request->validate([
            'assignment_id' => ['required', 'string', 'max:80'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999.99'],
            'commission_bps' => ['required', 'integer', 'between:0,10000'],
            'stage_count' => ['required', 'integer', 'in:1,2'],
            'scope' => ['required', 'string', 'min:5', 'max:1500'],
            'deliverables' => ['required', 'string', 'min:5', 'max:1500'],
            'exclusions' => ['required', 'string', 'min:3', 'max:1500'],
            'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        return $this->responseData([
            'agreement' => $this->finance->createAgreement($data, auth('admin-api')->id()),
        ], 201, 'تم إنشاء الاتفاق المالي بانتظار إثبات موافقة العميل.');
    }

    public function acceptAgreement(Request $request, int $agreementId): JsonResponse
    {
        $data = $request->validate([
            'acceptance_reference' => ['required', 'string', 'min:5', 'max:120'],
        ]);

        return $this->responseData([
            'agreement' => $this->finance->acceptAgreement(
                $agreementId,
                $data['acceptance_reference'],
                auth('admin-api')->id()
            ),
        ]);
    }

    public function createPayment(Request $request, int $agreementId, int $stageId): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999.99'],
            'reference' => ['required', 'string', 'min:3', 'max:120'],
            'method' => ['required', 'in:bank,gateway,cash'],
        ]);

        return $this->responseData([
            'payment' => $this->finance->createPayment($agreementId, $stageId, $data),
        ], 201);
    }

    public function verifyPayment(Request $request, int $paymentId): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:confirmed,rejected'],
        ]);

        return $this->responseData([
            'payment' => $this->finance->verifyPayment(
                $paymentId,
                $data['decision'],
                auth('admin-api')->id()
            ),
        ]);
    }

    public function reviewStage(Request $request, int $stageId): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,returned'],
            'note' => ['required_if:decision,returned', 'nullable', 'string', 'min:5', 'max:1500'],
        ]);

        return $this->responseData([
            'stage' => $this->finance->reviewStage(
                $stageId,
                $data['decision'],
                $data['note'] ?? null,
                auth('admin-api')->id()
            ),
        ]);
    }

    public function createSettlement(Request $request): JsonResponse
    {
        $data = $request->validate([
            'stage_ids' => ['required', 'array', 'min:1', 'max:100'],
            'stage_ids.*' => ['required', 'integer', 'distinct'],
        ]);

        return $this->responseData([
            'settlement' => $this->finance->createSettlement(
                $data['stage_ids'],
                auth('admin-api')->id()
            ),
        ], 201);
    }

    public function updateSettlement(Request $request, int $settlementId, string $action): JsonResponse
    {
        $rules = match ($action) {
            'confirm' => ['reference' => ['required', 'string', 'min:3', 'max:120']],
            'fail', 'cancel' => ['reason' => ['required', 'string', 'min:5', 'max:1000']],
            default => [],
        };
        $data = $request->validate($rules);

        return $this->responseData([
            'settlement' => $this->finance->updateSettlement(
                $settlementId,
                $action,
                $data,
                auth('admin-api')->id()
            ),
        ]);
    }
}
