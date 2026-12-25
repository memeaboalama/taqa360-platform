<?php

namespace App\Application\Ecommerce\Controllers;

use App\Application\Marketplace\Enums\MerchantOrderHistoryStatuses;
use App\Application\Marketplace\Enums\MerchantOrderStatuses;
use App\Application\Educational\Enums\EducationalRequestStatus;
use Domain\EducationalRequest\Models\EducationalRequest;
use App\Domain\MarketPlace\Models\MerchantOrder;
use App\Domain\MarketPlace\Services\OrderPaymentLedger;
use App\Application\Ecommerce\Requests\AddressLocation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use App\Http\Controllers\Controller;
use App\Domain\AppBase\Models\Location\Country;
use App\Domain\AppBase\Models\Location\City;
use App\Domain\AppBase\Models\Location\Region;
use App\Domain\AppBase\Models\Location\Distract;
use App\Domain\MarketPlace\Models\MerchantOrderHistory;
use Domain\Project\Services\AssignmentFinanceService;
use Illuminate\Validation\Rule;

class AccountController extends Controller
{
    public function index()
    {
        return $this->profile();
    }

    public function staticIndex(Request $request)
    {
        $user = Auth::user();
        $section = $request->get('section', 'profile');
        $data = compact('user', 'section');

        if ($section === 'orders') {
            $data['orders'] = $user->orders()->latest()->paginate(10)->appends($request->query());
        } elseif ($section === 'service_requests') {
            $data['serviceRequests'] = $this->getServiceRequests($user, $request);
        } elseif ($section === 'addresses') {
            $data['addresses'] = $user->addresses()->with(['country', 'city.region', 'distract'])->get();
        } else {
            $data['section'] = 'profile';
        }

        return view('ecommerce::pages.account.account-section-page', $data);

    }

    public function profile()
    {
        $user = Auth::user();
        if (request()->header('X-Up-Target') == '.dashboard-content') {
            return view('ecommerce::pages.account._profile', compact('user'));
        }
        return view('ecommerce::pages.account.dashboard', ['page' => 'profile', 'user' => $user]);
    }

    public function orders()
    {
        $user = Auth::user();
        $orders = $user->orders()->latest()->paginate(10);
        if (request()->header('X-Up-Target') == '.dashboard-content') {
            return view('ecommerce::pages.account._orders', compact('orders'));
        }
        return view('ecommerce::pages.account.account-section-page', [
            'section' => 'orders',
            'user' => $user,
            'orders' => $orders,
        ]);
    }

    public function order($id)
    {
        $user = Auth::user();
        $order = $user->orders()->with(['orderItems', 'address.city', 'address.country', 'address.distract'])->findOrFail($id);
        $paymentLedger = app(OrderPaymentLedger::class)->forOrder($order);

        if (request()->header('X-Up-Target') == '.dashboard-content') {
            return view('ecommerce::pages.account._order_details', compact('order', 'paymentLedger'));
        }
        return view('ecommerce::pages.account.account-section-page', [
            'section' => 'order_details',
            'user' => $user,
            'order' => $order,
            'paymentLedger' => $paymentLedger,
        ]);
    }

    public function cancelOrder(Request $request, $id)
    {
        $user = Auth::user();
        $order = $user->orders()->findOrFail($id);
        $statusVal = $order->displayStatus()?->value;

        $forbiddenStatuses = [
            MerchantOrderStatuses::READY->value,
            MerchantOrderStatuses::CANCELLED->value,
            MerchantOrderStatuses::ON_WAY->value,
            MerchantOrderStatuses::EXPIRED->value,
            MerchantOrderStatuses::PREVIOUS->value,
            MerchantOrderStatuses::CURRENT->value
        ];

        if ($statusVal === null || in_array($statusVal, $forbiddenStatuses, true)) {
            return back()->with('error', __('ecommerce::ecommerce.cannot_cancel_order_in_progress'));
        }

        $order->update(['status' => MerchantOrderStatuses::CANCELLED->value]);

        if ($order->orderItems) {
            foreach ($order->orderItems as $orderItem) {
                if ($orderItem->item && !is_null($orderItem->item->stock)) {
                    $orderItem->item->increment('stock', $orderItem->qty);
                }
            }
        }

        $cancelReason = $request->input('cancellation_reason') ?: __('ecommerce::ecommerce.user_cancelled_reason');

        MerchantOrderHistory::create([
            'order_id' => $order->id,
            'action' => MerchantOrderHistoryStatuses::USER_CANCELLED->value,
            'reason' => $cancelReason,
            'changeable_type' => get_class($user),
            'changeable_id' => $user->id,
        ]);

        return back()->with('success', __('ecommerce::ecommerce.order_cancelled_successfully'));
    }

    public function serviceRequests(Request $request)
    {
        $user = Auth::user();
        $serviceRequests = $this->getServiceRequests($user, $request);

        return view('ecommerce::pages.account.account-section-page', [
            'section' => 'service_requests',
            'user' => $user,
            'serviceRequests' => $serviceRequests,
        ]);
    }

    private function getServiceRequests($user, Request $request)
    {
        $query = EducationalRequest::where('requester_id', $user->id)
            ->with('service')
            ->withCount('attachments')
            ->when($search = trim((string) $request->query('search', '')), function ($query) use ($search) {
                $requestNumber = ltrim($search, '#');
                $query->where(function ($query) use ($search, $requestNumber) {
                    $query->where('title', 'like', '%' . $search . '%');
                    if (ctype_digit($requestNumber)) {
                        $query->orWhere('id', (int) $requestNumber);
                    }
                });
            });

        if (config('app.brand') === 'taqa360') {
            $query->with('service');
        }

        if (config('app.brand') === 'huloolcom') {
            $query->with('academicMajor');
        }

        $status = $request->query('status');
        if (in_array($status, EducationalRequestStatus::values(), true)) {
            $query->where('status', $status);
        }

        return $query->latest()->paginate(10)->appends($request->query());
    }

    public function serviceRequest($id)
    {
        $user = Auth::user();
        $relations = [
                'attachments',
                'project.tasks.attachments',
                'project.tasks.acceptedAssignments.educator',
                'project.tasks.assignments',
            ];
        if (config('app.brand') === 'taqa360') {
            array_unshift($relations, 'service');
        }
        if (config('app.brand') === 'huloolcom') {
            array_unshift($relations, 'academicMajor');
        }

        $serviceRequest = EducationalRequest::where('requester_id', $user->id)
            ->with($relations)
            ->findOrFail($id);

        if ($serviceRequest->project && Schema::hasTable('finance_agreements')) {
            $financeOverview = app(AssignmentFinanceService::class)->requestOverview((int) $serviceRequest->id);
            $assignments = $serviceRequest->project->tasks
                ->flatMap(fn ($task) => $task->assignments)
                ->values();

            $finalAgreements = collect($financeOverview['agreements'])
                ->map(function (array $agreement): object {
                    $agreementObject = (object) $agreement;
                    $agreementObject->amount_cents = $agreement['amountCents'];
                    $agreementObject->commission_amount_cents = $agreement['commissionAmountCents'];
                    $agreementObject->commission_rate = $agreement['commissionRate'];
                    $agreementObject->provider_net_cents = $agreement['providerNetCents'];
                    $agreementObject->deadline_past = $agreement['deadlinePast'];
                    $agreementObject->acceptance_reference = $agreement['acceptanceReference'];
                    $agreementObject->accepted_at = $agreement['acceptedAt'];
                    $agreementObject->stages = collect($agreement['stages'])->map(function (array $stage): object {
                        return (object) [
                            'title' => $stage['title'],
                            'amount_cents' => $stage['amountCents'],
                            'confirmed_cents' => $stage['confirmedCents'],
                            'remaining_cents' => $stage['remainingCents'],
                            'commission_cents' => $stage['commissionCents'],
                            'provider_net_cents' => $stage['providerNetCents'],
                            'due_date' => $stage['dueDate'],
                        ];
                    });

                    return $agreementObject;
                })
                ->keyBy('assignmentId');

            foreach ($assignments as $assignment) {
                $assignment->setAttribute('finalAgreement', $finalAgreements->get((int) $assignment->id));
            }

            if ($financeOverview['summary']) {
                $serviceRequest->setAttribute('finance_agreed_amount', (float) $financeOverview['summary']['agreed']);
                $serviceRequest->setAttribute('finance_paid_amount', (float) $financeOverview['summary']['confirmed']);
                $serviceRequest->setAttribute('finance_remaining_amount', (float) $financeOverview['summary']['remaining']);
                $serviceRequest->setAttribute('finance_payment_status', $financeOverview['summary']['paymentStatus']);
            }
        }

        if (Schema::hasTable('request_activity_logs')) {
            $serviceRequest->load('activityLog');
        } else {
            $serviceRequest->setRelation('activityLog', collect());
        }

        if ($serviceRequest->project) {
            $project = $serviceRequest->project;

            if (Schema::hasTable('project_activity_logs')) {
                $project->load([
                    'activityLog' => fn ($query) => $query->orderByDesc('timestamp'),
                ]);
            } else {
                $project->setRelation('activityLog', collect());
            }

            if (Schema::hasTable('task_activity_logs')) {
                $project->tasks->load([
                    'activityLog' => fn ($query) => $query->orderByDesc('timestamp'),
                ]);
            } else {
                $project->tasks->each(fn ($task) => $task->setRelation('activityLog', collect()));
            }
        }

        return view('ecommerce::pages.account.account-section-page', [
            'section' => 'service_request_details',
            'user' => $user,
            'serviceRequest' => $serviceRequest,
        ]);
    }

    public function addresses()
    {
        $user = Auth::user();
        $addresses = $user->addresses()->with(['country', 'city.region', 'distract'])->get();
        if (request()->header('X-Up-Target') == '.dashboard-content') {
            return view('ecommerce::pages.account._addresses', compact('addresses'));
        }
        return view('ecommerce::pages.account.account-section-page', [
            'section' => 'addresses',
            'user' => $user,
            'addresses' => $addresses,
        ]);
    }

    public function editProfile()
    {
        $user = Auth::user();
        if (request()->header('X-Up-Target') == '.dashboard-content') {
            return view('ecommerce::pages.account._edit_profile', compact('user'));
        }
        return view('ecommerce::pages.account.account-section-page', [
            'section' => 'edit_profile',
            'user' => $user,
        ]);
    }

    public function updateProfile(Request $request)
    {
        $user = Auth::user();

        $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'nullable|string|max:20',
            'date_of_birth' => 'nullable|date',
        ]);

        $user->update([
            'name' => $request->name,
            'phone' => $request->phone,
            'date_of_birth' => $request->date_of_birth,
        ]);

        if ($request->filled('current_password')) {
            $request->validate([
                'current_password' => 'required',
                'password' => 'required|string|min:8|confirmed',
            ]);

            if (!\Hash::check($request->current_password, $user->password)) {
                return back()->withErrors(['current_password' => __('ecommerce::ecommerce.current_password_incorrect')]);
            }

            $user->update(['password' => \Hash::make($request->password)]);
        }

        if (request()->header('X-Up-Target') == '.dashboard-content') {
            return view('ecommerce::pages.account._profile', compact('user'))
                ->with('success', __('ecommerce::ecommerce.profile_updated'));
        }

        return redirect()->route('account.index')->with('success', __('ecommerce::ecommerce.profile_updated'));
    }

    public function updatePassword(Request $request)
    {
        $validator = \Validator::make($request->all(), [
            'current_password' => 'required|string',
            'password' => 'required|string|min:8',
            'password_confirmation' => 'required|string|same:password',
        ]);

        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            return redirect()->route('account.edit-profile')->withErrors($validator);
        }

        $user = Auth::user();
        if (!\Hash::check($request->current_password, $user->password)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'errors' => [
                        'current_password' => [__('ecommerce::ecommerce.current_password_incorrect')],
                    ],
                ], 422);
            }

            return redirect()->route('account.edit-profile')->withErrors([
                'current_password' => __('ecommerce::ecommerce.current_password_incorrect'),
            ]);
        }

        $user->update(['password' => \Hash::make($request->password)]);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('ecommerce::ecommerce.password_updated'),
                'redirect_url' => route('auth.login'),
            ]);
        }

        return redirect()->route('auth.login')->with('success', __('ecommerce::ecommerce.password_updated'));
    }

    public function createAddress()
    {
        $user = Auth::user();
        $countries = Country::all();
        $citiesByCountry = $this->citiesByCountry();
        $regionsByCountry = $this->regionsByCountry();
        $citiesByRegion = $this->citiesByRegion();
        $districtsByCity = $this->districtsByCity();
        $viewData = compact('user', 'countries', 'citiesByCountry', 'regionsByCountry', 'citiesByRegion', 'districtsByCity');

        if (request()->header('X-Address-Modal') === 'true') {
            return view('ecommerce::pages.account._create_address', $viewData + [
                'useNewAccountLayout' => true,
                'insideModal' => true,
            ]);
        }

        if (request()->header('X-Up-Target') == '.dashboard-content') {
            return view('ecommerce::pages.account._create_address', $viewData);
        }
        return view('ecommerce::pages.account.account-section-page', array_merge($viewData, [
            'section' => 'create_address',
            'useNewAccountLayout' => true,
        ]));
    }

    private function regionsByCountry(): array
    {
        return Region::where('status', 'active')
            ->get()
            ->groupBy('country_id')
            ->map(fn ($regions) => $regions->map(fn (Region $region) => [
                'id' => $region->id,
                'title' => $region->title,
            ])->values())
            ->all();
    }

    private function citiesByRegion(): array
    {
        return City::where('status', 'active')
            ->get()
            ->groupBy('region_id')
            ->map(fn ($cities) => $cities->map(fn (City $city) => [
                'id' => $city->id,
                'title' => $city->title,
            ])->values())
            ->all();
    }

    private function districtsByCity(): array
    {
        return Distract::where('status', 'active')
            ->get()
            ->groupBy('city_id')
            ->map(fn ($districts) => $districts->map(fn (Distract $district) => [
                'id' => $district->id,
                'title' => $district->title,
            ])->values())
            ->all();
    }

    private function citiesByCountry(): array
    {
        return City::where('status', 'active')
            ->get()
            ->groupBy('country_id')
            ->map(function ($cities) {
                return $cities->map(function (City $city) {
                    return ['id' => $city->id, 'title' => $city->title];
                })->values();
            })
            ->all();
    }

    public function storeAddress(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'country_id' => 'required|exists:countries,id',
            'region_id' => [
                'required',
                Rule::exists('regions', 'id')
                    ->where('country_id', $request->input('country_id'))
                    ->where('status', 'active'),
            ],
            'city_id' => [
                'required',
                Rule::exists('cities', 'id')
                    ->where('country_id', $request->input('country_id'))
                    ->where('region_id', $request->input('region_id'))
                    ->where('status', 'active'),
            ],
            'distract_id' => [
                'nullable',
                Rule::exists('distracts', 'id')
                    ->where('city_id', $request->input('city_id'))
                    ->where('status', 'active'),
            ],
            'address' => 'required|string',
            ...AddressLocation::rules($request->input('longitude')),
        ], [
            'latitude.required' => __('ecommerce::ecommerce.location_selection_required'),
            'longitude.required' => __('ecommerce::ecommerce.location_selection_required'),
        ]);

        $user = Auth::user();

        if ($request->is_default) {
            $user->addresses()->update(['is_default' => false]);
        }

        $user->addresses()->create([
            'title' => $request->title,
            'country_id' => $request->country_id,
            'city_id' => $request->city_id,
            'distract_id' => $request->input('distract_id'),
            'district_name' => null,
            'address' => $request->address,
            'latitude' => $request->input('latitude'),
            'longitude' => $request->input('longitude'),
            'is_default' => $request->is_default ?? false,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'redirect_url' => route('account.index', ['section' => 'addresses']),
                'message' => __('ecommerce::ecommerce.address_added'),
            ]);
        }

        $addresses = $user->addresses;

        if (request()->header('X-Up-Target') == '.dashboard-content') {
            return view('ecommerce::pages.account._addresses', compact('addresses'))
                ->with('success', __('ecommerce::ecommerce.address_added'));
        }

        return redirect()->route('account.index', ['section' => 'addresses'])
            ->with('success', __('ecommerce::ecommerce.address_added'));
    }

    public function editAddress($id)
    {
        $user = Auth::user();
        $address = $user->addresses()->findOrFail($id);
        $countries = Country::all();
        $citiesByCountry = $this->citiesByCountry();
        $regionsByCountry = $this->regionsByCountry();
        $citiesByRegion = $this->citiesByRegion();
        $districtsByCity = $this->districtsByCity();
        $viewData = compact('address', 'user', 'countries', 'citiesByCountry', 'regionsByCountry', 'citiesByRegion', 'districtsByCity');

        if (request()->header('X-Address-Modal') === 'true') {
            return view('ecommerce::pages.account._edit_address', $viewData + [
                'useNewAccountLayout' => true,
                'insideModal' => true,
            ]);
        }

        if (request()->header('X-Up-Target') == '.dashboard-content') {
            return view('ecommerce::pages.account._edit_address', $viewData);
        }

        return view('ecommerce::pages.account.account-section-page', array_merge($viewData, [
            'section' => 'edit_address',
            'useNewAccountLayout' => true,
        ]));
    }

    public function updateAddress(Request $request, $id)
    {
        $user = Auth::user();
        $address = $user->addresses()->findOrFail($id);

        $request->validate([
            'title' => 'required|string|max:255',
            'country_id' => 'required|exists:countries,id',
            'region_id' => [
                'required',
                Rule::exists('regions', 'id')
                    ->where('country_id', $request->input('country_id'))
                    ->where('status', 'active'),
            ],
            'city_id' => [
                'required',
                Rule::exists('cities', 'id')
                    ->where('country_id', $request->input('country_id'))
                    ->where('region_id', $request->input('region_id'))
                    ->where('status', 'active'),
            ],
            'distract_id' => [
                'nullable',
                Rule::exists('distracts', 'id')
                    ->where('city_id', $request->input('city_id'))
                    ->where('status', 'active'),
            ],
            'address' => 'required|string',
            ...AddressLocation::rules($request->input('longitude')),
        ], [
            'latitude.required' => __('ecommerce::ecommerce.location_selection_required'),
            'longitude.required' => __('ecommerce::ecommerce.location_selection_required'),
        ]);

        if ($request->is_default) {
            $user->addresses()->update(['is_default' => false]);
        }

        $address->update([
            'title' => $request->title,
            'country_id' => $request->country_id,
            'city_id' => $request->city_id,
            'distract_id' => $request->input('distract_id'),
            'district_name' => null,
            'address' => $request->address,
            'latitude' => $request->input('latitude'),
            'longitude' => $request->input('longitude'),
            'is_default' => $request->is_default ?? false,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'redirect_url' => route('account.index', ['section' => 'addresses']),
                'message' => __('ecommerce::ecommerce.address_updated'),
            ]);
        }

        $addresses = $user->addresses;

        if (request()->header('X-Up-Target') === '.dashboard-content') {
            return view('ecommerce::pages.account._addresses', compact('addresses'))
                ->with('success', __('ecommerce::ecommerce.address_updated'));
        }

        return redirect()->route('account.index', ['section' => 'addresses'])
            ->with('success', __('ecommerce::ecommerce.address_updated'));
    }

    public function deleteAddress($id)
    {
        $user = Auth::user();
        $address = $user->addresses()->findOrFail($id);

        if ($address->is_default && $user->addresses()->count() > 1) {
            $user->addresses()->where('id', '!=', $id)->first()->update(['is_default' => true]);
        }

        $address->delete();

        if (request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'redirect_url' => route('account.index', ['section' => 'addresses']),
                'message' => __('ecommerce::ecommerce.address_deleted'),
            ]);
        }

        $addresses = $user->addresses;

        if (request()->hasHeader('X-Up-Target')) {
            return view('ecommerce::pages.account._addresses', compact('addresses'))
                ->with('success', __('ecommerce::ecommerce.address_deleted'));
        }

        return redirect()->route('account.addresses')->with('success', __('ecommerce::ecommerce.address_deleted'));
    }
}
