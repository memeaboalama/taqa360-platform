<?php

namespace App\Application\Api\Controllers\Driver\Order;


use App\Application\Api\Requests\Driver\Order\DetailsOrderRequest;
use App\Application\Api\Requests\Driver\Order\UpdateOrderRequest;
use App\Application\Marketplace\Enums\MerchantOrderHistoryStatuses;
use App\Application\Marketplace\Enums\MerchantOrderStatuses;

use App\Domain\Driver\Jobs\SearchForDriverJob;
use App\Domain\Driver\Resources\Order\OrderResource;
use App\Domain\ElmApp\Actions\Order\UpdateOrderStatusAction;
use App\Domain\Employee\Actions\Order\UpdateElmStatusAction;
use App\Domain\MarketPlace\Actions\Api\Order\LogOrderHistoryAction;
use App\Domain\MarketPlace\Models\MerchantOrder;
use App\Domain\MarketPlace\Services\CollectionFailureWorkflow;
use App\Domain\MarketPlace\Services\OrderPaymentLedger;
use App\Domain\MarketPlace\Models\MerchantOrderHistory;

use App\Domain\Notification\Notifications\Driver\OrderAssigned;
use App\Domain\Notification\Jobs\User\SendNotifyOrderToUser;
use App\Http\Controllers\Controller;
use App\Support\Enum\Elm\ElmOrderStatuses;
use App\Support\Enum\StatusEnum;
use App\Support\Traits\Api\ApiResponseTrait;
use Domain\Driver\Models\Driver;
use Domain\MarketPlace\Models\TempOrder;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;


class OrderController extends Controller
{
    use ApiResponseTrait;

    private LogOrderHistoryAction $logOrderHistoryAction;

    public function __construct(LogOrderHistoryAction $logOrderHistoryAction)
    {
        $this->logOrderHistoryAction = $logOrderHistoryAction;
    }
    /**
     * Display a listing of the resource.
     */


    public function index(): \Illuminate\Http\JsonResponse
    {

        $driver_auth_user = auth()->user();
        $driver_auth_id = $driver_auth_user?->id ?? auth()->id();
        // Log::channel('console')->error("driver : " . json_encode($driver_auth_user) . "rejected ");
        // $driver_auth_user = auth('sanctum')->guard('driver-api')->user();
        // $driver_auth_id = $driver_auth_user?->id ?? auth('sanctum')->guard('driver-api')->id();
        // $driver_auth_id = auth('sanctum')->guard('driver-api')->id();
        $temp_order = TempOrder::query()
            ->where('driver_id', $driver_auth_id)
            ->where('has_accept', false)
            ->pluck('order_id')->toArray();
        ////////

        $order = MerchantOrder::query()
            ->where("driver_id", $driver_auth_id)
            // ->where('status', MerchantOrderStatuses::UPCOMING->value)
            ->orWhere(function ($q) use ($temp_order) {
                $q->whereNull('driver_id')->whereIn('id', $temp_order);
                //->where('status', MerchantOrderStatuses::UPCOMING->value)
            })
            ->with(['orders_history' => fn ($history) => $history->whereIn('action', [
                MerchantOrderHistoryStatuses::DRIVER_ACCEPT->value,
                MerchantOrderHistoryStatuses::DRIVER_ASSIGNED_MANUALLY->value,
            ])])
            ->orderBy('created_at', 'DESC')->get();
        // Log::channel('console')->error("driver : " . json_encode($temp_order) . "rejected ");
        // Log::channel('console')->error("driver : " . json_encode($order) . "rejected ");
        return $this->responseData(["order" => OrderResource::collection($order)]);
    }


    public function show(DetailsOrderRequest $request): \Illuminate\Http\JsonResponse
    {
        $data = $request->validated();
        $driver = auth()->user();
        abort_unless($driver instanceof Driver, 403);
        $order = MerchantOrder::whereKey($data['order_id'])->where(function ($q) use ($driver) {
            $q->where('driver_id', $driver->id)->orWhere(fn ($offer) => $offer->whereNull('driver_id')
                ->whereHas('temp_orders', fn ($temp) => $temp->where('driver_id', $driver->id)->where('has_accept', false)));
        })->firstOrFail();

        return $this->responseData(['order' => new OrderResource($order)]);
    }

    public function reportDeliveryFailure(Request $request, CollectionFailureWorkflow $workflow): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'exists:merchant_orders,id'],
            'reason' => ['required', Rule::in(CollectionFailureWorkflow::DELIVERY_REASONS)],
            'note' => ['required_if:reason,other', 'nullable', 'string', 'max:2000'],
        ]);
        $driver = auth('driver-api')->user();
        if (!$driver instanceof Driver) {
            return $this->errorResponse(401, 'authorized driver');
        }

        $report = $workflow->reportDeliveryFailure(
            (int) $validated['order_id'],
            (int) $driver->id,
            $validated['reason'],
            $validated['note'] ?? null,
            $driver
        );

        return $this->responseData([
            'report' => [
                'id' => $report->id,
                'order_id' => $report->order_id,
                'failure_type' => $report->failure_type,
                'reason' => $report->reason,
                'status' => $report->status,
                'created_at' => $report->created_at,
            ],
        ], 201, 'تم تسجيل بلاغ تعذر التسليم. يمكنك متابعة طلباتك الأخرى.');
    }

    public function reportCollectionFailure(Request $request, CollectionFailureWorkflow $workflow): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'exists:merchant_orders,id'],
            'reason' => ['required', Rule::in(CollectionFailureWorkflow::REASONS)],
            'note' => ['required_if:reason,other', 'nullable', 'string', 'max:2000'],
        ]);
        $driver = auth('driver-api')->user();
        if (!$driver instanceof Driver) {
            return $this->errorResponse(401, 'authorized driver');
        }

        $report = $workflow->report(
            (int) $validated['order_id'],
            (int) $driver->id,
            $validated['reason'],
            $validated['note'] ?? null,
            $driver
        );

        return $this->responseData([
            'report' => [
                'id' => $report->id,
                'order_id' => $report->order_id,
                'failure_type' => $report->failure_type,
                'reason' => $report->reason,
                'status' => $report->status,
                'created_at' => $report->created_at,
            ],
        ], 201, 'تم تسجيل بلاغ تعذر التحصيل. يمكنك متابعة طلباتك الأخرى.');
    }

    public function confirmCollectionRetry(Request $request, CollectionFailureWorkflow $workflow): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'report_id' => ['required', 'integer', 'exists:driver_collection_failure_reports,id'],
        ]);
        $driver = auth('driver-api')->user();
        if (!$driver instanceof Driver) {
            return $this->errorResponse(401, 'authorized driver');
        }

        $report = $workflow->confirmCollection(
            (int) $validated['report_id'],
            (int) $driver->id,
            $driver
        );

        return $this->responseData([
            'report_id' => $report->id,
            'status' => $report->status,
        ], 200, 'تم تأكيد التحصيل وإغلاق البلاغ.');
    }

    public function reportRetryFailure(Request $request, CollectionFailureWorkflow $workflow): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'report_id' => ['required', 'integer', 'exists:driver_collection_failure_reports,id'],
            'note' => ['required', 'string', 'max:2000'],
        ]);
        $driver = auth('driver-api')->user();
        if (!$driver instanceof Driver) {
            return $this->errorResponse(401, 'authorized driver');
        }

        $report = $workflow->retryFailed(
            (int) $validated['report_id'],
            (int) $driver->id,
            $validated['note'],
            $driver
        );

        return $this->responseData([
            'report_id' => $report->id,
            'status' => $report->status,
        ], 200, 'تم تسجيل نتيجة المحاولة وإعادة البلاغ للإدارة.');
    }

    public function confirmReturn(Request $request, CollectionFailureWorkflow $workflow): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'report_id' => ['required', 'integer', 'exists:driver_collection_failure_reports,id'],
        ]);
        $driver = auth('driver-api')->user();
        if (!$driver instanceof Driver) {
            return $this->errorResponse(401, 'authorized driver');
        }

        $report = $workflow->confirmReturn(
            (int) $validated['report_id'],
            (int) $driver->id,
            $driver
        );

        return $this->responseData([
            'report_id' => $report->id,
            'status' => $report->status,
        ], 200, 'تم تسجيل تسليم المرتجع للتاجر. يبقى الإرجاع بانتظار تأكيد استلام التاجر.');
    }

    public function update(UpdateOrderRequest $request, UpdateOrderStatusAction $updateOrderStatusAction): \Illuminate\Http\JsonResponse
    {
        // Log::info("Driver OrderController UpdateOrderRequest ");
        // Log::info($request);
        $data = $request->validated();
        $driver_auth_user = auth()->user();
        $driver_auth_id = $driver_auth_user?->id ?? auth()->id();
        // $driver_auth_user = auth('sanctum')->guard('driver-api')->user();
        // $driver_auth_id = $driver_auth_user?->id ?? auth('sanctum')->guard('driver-api')->id();
        if (!($driver_auth_user && $driver_auth_user instanceof \Domain\Driver\Models\Driver))
            return $this->errorResponse('401', 'authorized driver');

        // Log::info(auth()->id());
        $order = MerchantOrder::find($data["order_id"]);
        if (!$order || ($order->driver_id && (int) $order->driver_id !== (int) $driver_auth_id)) {
            return $this->errorResponse('403', 'Order is no longer assigned to you');
        }
        if ($data['status'] === 'reject' && $order->driver_id) {
            return $this->errorResponse('400', 'Order already assigned');
        }

        if ($data['status'] === 'accept') {
            $order = app(\App\Domain\MarketPlace\Services\DriverAssignment::class)->accept($order->id, $driver_auth_user, true);
            if (!$order) {
                return $this->errorResponse('400', 'Order is no longer available');
            }
            if ($order->elmOrder) {
                $order->elmOrder->update(['elm_upload_status' => ElmOrderStatuses::DRIVER_ASSIGNED->value]);
            }
            try {
                $this->notifyBranchEmployees($order);
                // $this->notifyEmployees($order);
                // $this->notifyBranchManager($order);
            } catch (\Exception $exception) {
                Log::error($exception);
            }
        }

        if ($order->driver_id == $driver_auth_id) {

            if (
                ($data["status"] == MerchantOrderStatuses::ON_WAY->value)

                && ($order->status != MerchantOrderStatuses::READY)
            ) {
                return $this->errorResponse('400', 'can not update this order not ready');
            } else if ($data["status"] == MerchantOrderStatuses::ON_WAY->value && $order->status == MerchantOrderStatuses::READY) {
                if (!app(\App\Domain\MarketPlace\Services\DriverAssignment::class)->start($order->id, $driver_auth_user)) {
                    return $this->errorResponse('400', 'Accept the assigned order before starting delivery');
                }
                $order->refresh();
                dispatch_sync(new SendNotifyOrderToUser("طلب قيد التوصيل", "لقد تم الانتهاء من تجهيز طلبك من المتجر وجاري التوصيل", $order, $order->user));
            }

            if ($data["status"] == MerchantOrderStatuses::PREVIOUS->value && $order->status == MerchantOrderStatuses::ON_WAY) {

                unset($data['order_id']);

                if (MerchantOrder::isCashOnDeliveryMethod($order->payment_method)) {
                    if (!$request->boolean('delivery_acknowledged') || !$request->boolean('collection_acknowledged')) {
                        return $this->errorResponse(422, 'يجب تأكيد تسليم الطلب وتحصيل المبلغ كاملًا قبل إكمال الطلب.');
                    }

                    $order = app(CollectionFailureWorkflow::class)->completeDeliveryAndCollection(
                        $order->id,
                        (int) $driver_auth_id,
                        $driver_auth_user,
                        true,
                        true
                    );
                } elseif (app(OrderPaymentLedger::class)->forOrder($order)['payment_status'] === 'paid') {
                    if (!$request->boolean('delivery_acknowledged')) {
                        return $this->errorResponse(422, 'يجب تأكيد تسليم الطلب المدفوع مسبقًا قبل إكماله.');
                    }

                    $order = app(CollectionFailureWorkflow::class)->completePrepaidDelivery(
                        $order->id,
                        (int) $driver_auth_id,
                        $driver_auth_user,
                        true
                    );
                } else {
                    $order = $updateOrderStatusAction->handle($order->id, $data, $driver_auth_user, "Driver order completed");
                }
                // $order->update(['status' => $data["status"]]);
                TempOrder::query()
                    ->where('driver_id', $driver_auth_id)
                    ->where('order_id', $order->id)
                    ->where('has_accept', true)->update(['status' => $data["status"]]);


                // $reason = 'Driver order completed';
                // $this->logOrderHistoryAction->handle(
                //     $order->id,
                //     MerchantOrderHistoryStatuses::COMPLETED->value,
                //     $reason,
                //     $driver_auth_user
                // );

                dispatch_sync(new SendNotifyOrderToUser("طلب مكتمل", "تم توصيل الطلب", $order, $order->user));
            }
        } else {
            return $this->errorResponse(408, 'can not change order status');
        }
        //$order->setSalesAgentCommission();
        return $this->responseData(["order" => new OrderResource($order)]);
    }

    protected function notifyEmployees(MerchantOrder $order): void
    {
        $employees = $order->branch->employees()->where('status', StatusEnum::ACTIVE->value)->get();
        try {
            dispatch(new \App\Domain\Notification\Jobs\Merchant\SendNotifyDriverOrderV2($order, $employees))->afterResponse();
        } catch (\Exception $exception) {
            dd($exception->getMessage());
            Log::error($exception);
        }
        // foreach ($employees as $employee)
        // {
        //     dispatch_sync(new SendNotifyDriverOrder($order,$employee));
        // }
    }

    protected function notifyBranchManager(MerchantOrder $order): void
    {
        $manager = $order->branch->manager()->first();
        try {
            dispatch(new \App\Domain\Notification\Jobs\Merchant\SendNotifyDriverOrderV2($order, $manager))->afterResponse();
        } catch (\Exception $exception) {
            dd($exception->getMessage());
            Log::error($exception);
        }
        // if ($manager)
        // {
        //     dispatch_sync(new SendNotifyDriverOrder($order,$manager));
        // }
    }
    public function test(): void
    {
        $order = MerchantOrder::query()->whereNull("driver_id")
            ->whereStatus(MerchantOrderStatuses::UPCOMING)->find(111);

        try {
            dispatch(new SearchForDriverJob($order));
        } catch (\Exception $exception) {
            dd($exception->getMessage());
            Log::error($exception);
        }
    }

    public function ready()
    {
        $order = MerchantOrder::find(111);
        $order->update(['status' => MerchantOrderStatuses::READY]);
        try {
            // dispatch(new \App\Domain\Notification\Jobs\Driver\SendNotifyChangeOrderStatusV2($order, $order?->driver))->afterResponse();
            dispatch(new \App\Domain\Notification\Jobs\Driver\SendNotifyChangeOrderStatusV2($order?->driver_id))->afterResponse();
        } catch (\Exception $exception) {
            dd($exception->getMessage());
            Log::error($exception);
        }
        // try {
        //     NewOrderEvent::dispatch($order?->driver, $order);
        //     dispatch_sync(new SendNotifyChangeOrderStatus($order, $order?->driver));
        // } catch (\Exception $exception) {

        //     dd($exception->getMessage());
        // }
    }
    protected function notifyBranchEmployees(MerchantOrder $order): void
    {
        try {
            dispatch(new \App\Domain\Notification\Jobs\Merchant\V1\SendNotifyOrderV3($order->id))->afterResponse();
        } catch (\Exception $exception) {
            dd($exception->getMessage());
            Log::error($exception);
        }
    }
}
