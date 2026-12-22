<?php

namespace App\Application\Admin\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Traits\Api\ApiResponseTrait;
use Domain\Educator\Models\Educator;
use Domain\Project\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ReportsController extends Controller
{
    use ApiResponseTrait;

    public function summary(): JsonResponse
    {
        $projectsByStatus = Project::query()
            ->selectRaw('UPPER(status) AS report_status, COUNT(*) AS status_count')
            ->groupBy('status')
            ->get()
            ->mapWithKeys(static fn (Project $project): array => [
                (string) $project->report_status => (int) $project->status_count,
            ])
            ->all();

        $topEducators = Educator::query()
            ->orderByDesc('rating')
            ->orderBy('id')
            ->limit(5)
            ->get(['uuid', 'name', 'rating'])
            ->map(static fn (Educator $educator): array => [
                'id' => (string) $educator->uuid,
                'name' => (string) $educator->name,
                'rating' => (float) $educator->rating,
            ])
            ->all();

        $confirmedCents = DB::table('finance_payments')
            ->where('status', 'confirmed')
            ->sum('amount_cents');

        $averageProjectValue = Project::query()
            ->whereNotNull('budget')
            ->avg('budget');

        return $this->responseData([
            'projectsByStatus' => $projectsByStatus,
            'topEducators' => $topEducators,
            'totalConfirmedCollections' => round((int) $confirmedCents / 100, 2),
            'averageProjectValue' => round((float) ($averageProjectValue ?? 0), 2),
        ]);
    }
}
