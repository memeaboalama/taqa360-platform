<?php

namespace App\Application\Admin\Controllers\Api\User;

use App\Domain\AppBase\Models\Location\City;
use App\Domain\User\Models\User;
use App\Domain\User\Repositories\UserRepository;
use App\Http\Controllers\Controller;
use App\Support\Traits\Api\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    use ApiResponseTrait;

    private function findUser(string $id): ?User
    {
        if (ctype_digit($id)) {
            return User::find($id);
        }

        return User::where('uuid', $id)->first();
    }

    public function index(Request $request, UserRepository $userRepository): JsonResponse
    {
        try {
            $perPage = $request->input('per_page', 20);
            $status = $request->input('status');
            $search = $request->input('search');

            $query = $userRepository->filter(compact('status'))
                ->whereHas('educationalRequests');

            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('email', 'like', "%{$search}%")
                      ->orWhere('phone', 'like', "%{$search}%");
                });
            }

            $users = $query
                ->withCount(['educationalRequests as request_count'])
                ->latest()
                ->orderByDesc('id')
                ->paginate((int) $perPage);

            $response = $this->responseData(data: [
                'users' => \Illuminate\Http\Resources\Json\JsonResource::collection($users),
            ]);
            return $response->withHeaders([
                'Cache-Control' => 'no-store, private',
                'Pragma' => 'no-cache',
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch users: ' . $e->getMessage());
            return $this->responseError(msg: __('Failed to fetch users.'), code: 500);
        }
    }

    public function stats(): JsonResponse
    {
        $statusCounts = collect(DB::table('users')
            ->whereNull('deleted_at')
            ->whereExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('educational_requests')
                    ->whereNull('educational_requests.deleted_at')
                    ->whereColumn('educational_requests.requester_id', 'users.id');
            })
            ->pluck('status'))
            ->map(fn ($status) => strtolower(trim((string) $status)))
            ->countBy();

        $knownStatuses = ['active', 'inactive', 'suspended', 'banned'];
        $other = $statusCounts->reject(fn ($count, $status) => in_array($status, $knownStatuses, true))
            ->sum();

        $response = $this->responseData(data: [
            'stats' => [
                'total' => (int) $statusCounts->sum(),
                'active' => (int) ($statusCounts['active'] ?? 0),
                'inactive' => (int) ($statusCounts['inactive'] ?? 0),
                'suspended' => (int) ($statusCounts['suspended'] ?? 0),
                'banned' => (int) ($statusCounts['banned'] ?? 0),
                'other' => (int) $other,
            ],
        ]);
        return $response->withHeaders([
            'Cache-Control' => 'no-store, private',
            'Pragma' => 'no-cache',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $phone = trim((string) $request->input('phone', ''));
        $city = trim((string) $request->input('city', ''));
        $address = trim((string) $request->input('address', ''));
        $request->merge([
            'name' => trim((string) $request->input('name', '')),
            'email' => trim((string) $request->input('email', '')),
            'phone' => $phone !== '' ? $phone : null,
            'city' => $city !== '' ? $city : null,
            'address' => $address !== '' ? $address : null,
        ]);

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'phone' => 'nullable|string|max:20|unique:users,phone',
            'city' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:500',
            'password' => 'required|string|min:8',
        ]);

        if ($validator->fails()) {
            return $this->responseError($validator->errors()->toArray(), 422, $validator->errors()->first());
        }

        try {
            $validated = $validator->validated();
            $validated['password'] = Hash::make($validated['password']);
            $validated['status'] = 'active';
            $user = User::create($validated);

            return $this->responseData(data: [
                'user' => $user,
            ], code: 201, msg: __('User created successfully.'));
        } catch (\Exception $e) {
            Log::error('Failed to create user: ' . $e->getMessage());
            return $this->responseError(msg: __('Failed to create user.'), code: 500);
        }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $user = $this->findUser($id);
            if (!$user) {
                return $this->responseError(msg: __('User not found.'), code: 404);
            }

            $address = $user->addresses()
                ->with('city')
                ->where(function ($query) {
                    $query->whereNotNull('city_id')
                        ->orWhere(function ($query) {
                            $query->whereNotNull('address')
                                ->where('address', '!=', '');
                        });
                })
                ->orderByDesc('is_default')
                ->orderByDesc('id')
                ->first();
            $phone = $user->phones()
                ->whereNotNull('phone')
                ->where('phone', '!=', '')
                ->orderByDesc('is_default')
                ->orderByDesc('id')
                ->first();
            $addressCity = $address?->getRelation('city');
            $addressCityTitle = $addressCity instanceof City
                ? $addressCity->getAttribute('title')
                : null;

            $user->setAttribute('city', $user->getAttribute('city') ?: $addressCityTitle);
            $user->setAttribute('address', $user->getAttribute('address') ?: $address?->getAttribute('address'));
            $user->setAttribute('phone', $user->getAttribute('phone') ?: $phone?->getAttribute('phone'));
            $user->setAttribute('dialcode', $user->getAttribute('dialcode') ?: $phone?->getAttribute('dialcode'));

            return $this->responseData(data: [
                'user' => $user,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch user: ' . $e->getMessage());
            return $this->responseError(msg: __('Failed to fetch user.'), code: 500);
        }
    }

    public function update(Request $request, string $id): JsonResponse
    {
        try {
            $user = $this->findUser($id);
            if (!$user) {
                return $this->responseError(msg: __('User not found.'), code: 404);
            }

            $validated = $request->validate([
                'name' => 'nullable|string|max:255',
                'email' => 'nullable|email|max:255|unique:users,email,' . $user->id,
                'phone' => 'nullable|string|max:20',
                'city' => 'nullable|string|max:255',
                'address' => 'nullable|string|max:500',
                'password' => 'nullable|string|min:8',
            ]);

            $data = array_filter($validated, fn($value) => $value !== null && $value !== '');
            if (isset($data['password'])) {
                $data['password'] = Hash::make($data['password']);
            }

            $user->update($data);

            return $this->responseData(data: [
                'user' => $user->fresh(),
            ], msg: __('User updated successfully.'));
        } catch (\Exception $e) {
            Log::error('Failed to update user: ' . $e->getMessage());
            return $this->responseError(msg: __('Failed to update user.'), code: 500);
        }
    }

    public function updateStatus(Request $request, string $id): JsonResponse
    {
        try {
            $user = $this->findUser($id);
            if (!$user) {
                return $this->responseError(msg: __('User not found.'), code: 404);
            }

            $validated = $request->validate([
                'status' => 'required|string|in:ACTIVE,SUSPENDED,BANNED,active,suspended,banned',
                'reason' => 'nullable|string|max:500',
            ]);

            $user->update([
                'status' => strtolower($validated['status']),
            ]);

            return $this->responseData(data: [
                'user' => $user->fresh(),
            ], msg: __('User status updated successfully.'));
        } catch (\Exception $e) {
            Log::error('Failed to update user status: ' . $e->getMessage());
            return $this->responseError(msg: __('Failed to update user status.'), code: 500);
        }
    }

    public function destroy(string $id): JsonResponse
    {
        try {
            $user = $this->findUser($id);
            if (!$user) {
                return $this->responseError(msg: __('User not found.'), code: 404);
            }
            $user->delete();
            return $this->responseData(msg: __('User deleted successfully.'));
        } catch (\Exception $e) {
            Log::error('Failed to delete user: ' . $e->getMessage());
            return $this->responseError(msg: __('Failed to delete user.'), code: 500);
        }
    }
}
