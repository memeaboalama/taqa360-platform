<?php

namespace Domain\Project\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AssignmentFinanceService
{
    private const ACTIVE_SETTLEMENTS = ['review', 'approved', 'processing'];

    public function adminOverview(): array
    {
        $agreements = DB::table('finance_agreements')->orderByDesc('id')->get()
            ->map(fn (object $agreement): array => $this->agreementData($agreement))
            ->all();

        $assignments = DB::table('assignments')
            ->join('tasks', 'tasks.id', '=', 'assignments.task_id')
            ->join('projects', 'projects.id', '=', 'tasks.project_id')
            ->leftJoin('educators', 'educators.id', '=', 'assignments.assigned_to')
            ->leftJoin('educational_requests', 'educational_requests.id', '=', 'projects.educational_request_id')
            ->leftJoin('users', 'users.id', '=', 'educational_requests.requester_id')
            ->whereIn('assignments.status', ['accepted', 'in_progress', 'completed', 'ACCEPTED', 'IN_PROGRESS', 'COMPLETED'])
            ->whereNull('assignments.deleted_at')
            ->whereNotNull('assignments.assigned_to')
            ->whereNotIn('assignments.id', DB::table('finance_agreements')->select('assignment_id'))
            ->orderByDesc('assignments.id')
            ->limit(200)
            ->get([
                'assignments.id',
                'assignments.uuid',
                'assignments.amount',
                'tasks.budget as expected_budget',
                'tasks.title as task_title',
                'projects.title as project_title',
                'educators.name as educator_name',
                'users.name as requester_name',
            ])
            ->map(static fn (object $assignment): array => [
                'id' => (int) $assignment->id,
                'uuid' => (string) $assignment->uuid,
                'amount' => (string) $assignment->amount,
                'expected_budget' => $assignment->expected_budget === null ? null : (string) $assignment->expected_budget,
                'task_title' => (string) $assignment->task_title,
                'project_title' => (string) $assignment->project_title,
                'educator_name' => (string) ($assignment->educator_name ?? ''),
                'requester_name' => (string) ($assignment->requester_name ?? ''),
            ])
            ->all();

        $settlements = DB::table('finance_settlements')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (object $settlement): array => $this->settlementData($settlement))
            ->all();

        return [
            'assignments' => $assignments,
            'agreements' => $agreements,
            'settlements' => $settlements,
            'summary' => [
                'collected' => $this->money(DB::table('finance_payments')->where('status', 'confirmed')->sum('amount_cents')),
                'available' => $this->money(array_sum(array_map(
                    static fn (array $agreement): int => (int) round((float) $agreement['summary']['available'] * 100),
                    $agreements
                ))),
                'reserved' => $this->money(DB::table('finance_settlements')->whereIn('status', self::ACTIVE_SETTLEMENTS)->sum('amount_cents')),
                'transferred' => $this->money(DB::table('finance_settlements')->where('status', 'paid')->sum('amount_cents')),
            ],
        ];
    }

    public function educatorOverview(int $educatorId): array
    {
        $agreements = DB::table('finance_agreements')
            ->where('educator_id', $educatorId)
            ->orderByDesc('id')
            ->get()
            ->map(fn (object $agreement): array => $this->agreementData($agreement))
            ->all();

        $settlements = DB::table('finance_settlements')
            ->where('educator_id', $educatorId)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (object $settlement): array => $this->settlementData($settlement))
            ->all();

        $credits = (int) DB::table('finance_ledger_entries')->where('educator_id', $educatorId)->sum('credit_cents');
        $debits = (int) DB::table('finance_ledger_entries')->where('educator_id', $educatorId)->sum('debit_cents');
        $reserved = (int) DB::table('finance_settlements')
            ->where('educator_id', $educatorId)
            ->whereIn('status', self::ACTIVE_SETTLEMENTS)
            ->sum('amount_cents');
        $eligible = (int) DB::table('finance_ledger_entries')->where('educator_id', $educatorId)->where('type', 'accrual')->sum('credit_cents');
        $unearned = 0;
        foreach ($agreements as $agreement) {
            foreach ($agreement['stages'] as $stage) {
                if (!$stage['eligible'] && $agreement['status'] === 'accepted') {
                    $unearned += (int) $stage['net_cents'];
                }
            }
        }

        return [
            'agreements' => $agreements,
            'settlements' => $settlements,
            'ledger' => DB::table('finance_ledger_entries')
                ->where('educator_id', $educatorId)
                ->orderByDesc('id')
                ->limit(200)
                ->get()
                ->map(fn (object $entry): array => [
                    'id' => (int) $entry->id,
                    'type' => (string) $entry->type,
                    'description' => (string) $entry->description,
                    'credit' => $this->money($entry->credit_cents),
                    'debit' => $this->money($entry->debit_cents),
                    'created_at' => (string) $entry->created_at,
                ])
                ->all(),
            'summary' => [
                'earned' => $this->money($credits),
                'eligible' => $this->money($eligible),
                'unearned' => $this->money($unearned),
                'available' => $this->money(max(0, $eligible - $debits - $reserved)),
                'reserved' => $this->money($reserved),
                'transferred' => $this->money($debits),
                'liability' => $this->money(max(0, $eligible - $debits)),
            ],
        ];
    }

    public function requestOverview(int $requestId): array
    {
        if (
            !Schema::hasTable('finance_agreements')
            || !Schema::hasTable('finance_stages')
            || !Schema::hasTable('finance_payments')
        ) {
            return ['agreements' => [], 'summary' => null];
        }

        $hasServiceAgreements = Schema::hasTable('service_agreements');
        $agreementsQuery = DB::table('finance_agreements')
            ->join('assignments', 'assignments.id', '=', 'finance_agreements.assignment_id')
            ->join('tasks', 'tasks.id', '=', 'assignments.task_id')
            ->join('projects', 'projects.id', '=', 'tasks.project_id')
            ->leftJoin('educators', 'educators.id', '=', 'finance_agreements.educator_id')
            ->where('projects.educational_request_id', $requestId);

        if ($hasServiceAgreements) {
            $agreementsQuery->leftJoin('service_agreements', 'service_agreements.finance_agreement_id', '=', 'finance_agreements.id');
        }

        $agreements = $agreementsQuery
            ->orderBy('finance_agreements.id')
            ->get([
                'finance_agreements.id',
                'finance_agreements.assignment_id',
                'finance_agreements.amount_cents',
                'finance_agreements.commission_bps',
                'finance_agreements.status',
                'finance_agreements.acceptance_reference',
                'finance_agreements.accepted_at',
                'finance_agreements.scope as legacy_scope',
                'tasks.title as task_title',
                'educators.name as educator_name',
                ...($hasServiceAgreements ? [
                    'service_agreements.scope',
                    'service_agreements.deliverables',
                    'service_agreements.deadline',
                    'service_agreements.exclusions',
                ] : []),
            ]);

        if ($agreements->isEmpty()) {
            return ['agreements' => [], 'summary' => null];
        }

        $agreementIds = $agreements->pluck('id');
        $stages = DB::table('finance_stages')
            ->whereIn('agreement_id', $agreementIds)
            ->orderBy('position')
            ->get();
        $payments = DB::table('finance_payments')
            ->whereIn('stage_id', $stages->pluck('id'))
            ->get(['stage_id', 'amount_cents', 'status'])
            ->groupBy('stage_id');

        $stagesByAgreement = $stages->groupBy('agreement_id');
        $confirmedByAgreement = [];
        $requestAgreements = $agreements->map(function (object $agreement) use ($payments, $stagesByAgreement, &$confirmedByAgreement): array {
            $agreementStages = $stagesByAgreement->get($agreement->id, collect())
                ->map(function (object $stage) use ($agreement, $payments, &$confirmedByAgreement): array {
                    $stagePayments = $payments->get($stage->id, collect());
                    $confirmedCents = (int) $stagePayments->where('status', 'confirmed')->sum('amount_cents');
                    $pendingCents = (int) $stagePayments->where('status', 'pending')->sum('amount_cents');
                    $commissionCents = intdiv(((int) $stage->amount_cents * (int) $agreement->commission_bps) + 5000, 10000);
                    $confirmedByAgreement[$agreement->id] = ($confirmedByAgreement[$agreement->id] ?? 0) + $confirmedCents;

                    return [
                        'id' => (int) $stage->id,
                        'title' => (string) $stage->title,
                        'amountCents' => (int) $stage->amount_cents,
                        'amount' => $this->money($stage->amount_cents),
                        'commissionCents' => $commissionCents,
                        'commission' => $this->money($commissionCents),
                        'providerNetCents' => (int) $stage->amount_cents - $commissionCents,
                        'providerNet' => $this->money((int) $stage->amount_cents - $commissionCents),
                        'confirmedCents' => $confirmedCents,
                        'confirmed' => $this->money($confirmedCents),
                        'pending' => $this->money($pendingCents),
                        'remainingCents' => max(0, (int) $stage->amount_cents - $confirmedCents),
                        'remaining' => $this->money(max(0, (int) $stage->amount_cents - $confirmedCents)),
                        'dueDate' => $stage->due_date,
                        'workStatus' => (string) $stage->work_status,
                    ];
                })
                ->values()
                ->all();
            $agreementCommissionCents = array_sum(array_column($agreementStages, 'commissionCents'));
            $agreementProviderNetCents = array_sum(array_column($agreementStages, 'providerNetCents'));
            $agreementDeadline = $agreement->deadline ?: collect($agreementStages)
                ->pluck('dueDate')
                ->filter()
                ->sort()
                ->last();

            return [
                'id' => (int) $agreement->id,
                'assignmentId' => (int) $agreement->assignment_id,
                'taskTitle' => (string) $agreement->task_title,
                'educatorName' => (string) ($agreement->educator_name ?? ''),
                'amountCents' => (int) $agreement->amount_cents,
                'amount' => $this->money($agreement->amount_cents),
                'commissionAmountCents' => $agreementCommissionCents,
                'commissionAmount' => $this->money($agreementCommissionCents),
                'providerNetCents' => $agreementProviderNetCents,
                'providerNet' => $this->money($agreementProviderNetCents),
                'commissionBps' => (int) $agreement->commission_bps,
                'commissionRate' => number_format(((int) $agreement->commission_bps) / 100, 2, '.', ''),
                'status' => (string) $agreement->status,
                'acceptanceReference' => $agreement->acceptance_reference,
                'acceptedAt' => $agreement->accepted_at,
                'scope' => (string) ($agreement->scope ?? $agreement->legacy_scope),
                'deliverables' => $agreement->deliverables ?? null,
                'deadline' => $agreementDeadline,
                'deadlinePast' => $agreementDeadline !== null && $agreementDeadline < now()->toDateString(),
                'exclusions' => $agreement->exclusions ?? null,
                'stages' => $agreementStages,
            ];
        })->all();

        $acceptedAgreements = $agreements->where('status', 'accepted');
        if ($acceptedAgreements->isEmpty()) {
            return ['agreements' => $requestAgreements, 'summary' => null];
        }

        $agreedCents = (int) $acceptedAgreements->sum('amount_cents');
        $confirmedCents = (int) $acceptedAgreements->sum(
            fn (object $agreement): int => $confirmedByAgreement[$agreement->id] ?? 0
        );

        return [
            'agreements' => $requestAgreements,
            'summary' => [
                'agreed' => $this->money($agreedCents),
                'confirmed' => $this->money($confirmedCents),
                'remaining' => $this->money(max(0, $agreedCents - $confirmedCents)),
                'paymentStatus' => $confirmedCents >= $agreedCents
                    ? 'paid'
                    : ($confirmedCents > 0 ? 'partially_paid' : 'unpaid'),
            ],
        ];
    }

    public function createAgreement(array $data, int $adminId): array
    {
        return DB::transaction(function () use ($data, $adminId): array {
            $assignment = DB::table('assignments')
                ->where('uuid', $data['assignment_id'])
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first();

            if (!$assignment || !$assignment->assigned_to || !in_array(strtolower((string) $assignment->status), ['accepted', 'in_progress', 'completed'], true)) {
                $this->invalid('assignment_id', 'التعيين غير موجود أو غير مؤهل لإنشاء اتفاق مالي.');
            }
            if (DB::table('finance_agreements')->where('assignment_id', $assignment->id)->exists()) {
                $this->invalid('assignment_id', 'يوجد اتفاق مالي لهذا التعيين بالفعل.');
            }

            $totalCents = $this->toCents($data['amount']);
            if ($totalCents <= 0) {
                $this->invalid('amount', 'قيمة الاتفاق يجب أن تكون أكبر من صفر.');
            }
            $count = (int) $data['stage_count'];
            $firstStageCents = $count === 1 ? $totalCents : intdiv($totalCents, 2);
            $now = now();
            $agreementId = DB::table('finance_agreements')->insertGetId([
                'assignment_id' => $assignment->id,
                'educator_id' => $assignment->assigned_to,
                'amount_cents' => $totalCents,
                'commission_bps' => (int) $data['commission_bps'],
                'scope' => trim($data['scope']),
                'status' => 'pending_acceptance',
                'created_by' => $adminId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('service_agreements')->insert([
                'finance_agreement_id' => $agreementId,
                'scope' => trim($data['scope']),
                'deliverables' => trim($data['deliverables']),
                'deadline' => $data['due_date'],
                'exclusions' => trim($data['exclusions']),
                'created_by' => $adminId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $stageRows = [[
                'agreement_id' => $agreementId,
                'title' => $count === 1 ? 'تنفيذ الخدمة' : 'المرحلة الأولى',
                'amount_cents' => $firstStageCents,
                'position' => 1,
                'due_date' => $data['due_date'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ]];
            if ($count === 2) {
                $stageRows[] = [
                    'agreement_id' => $agreementId,
                    'title' => 'المرحلة الثانية',
                    'amount_cents' => $totalCents - $firstStageCents,
                    'position' => 2,
                    'due_date' => $data['due_date'] ?? null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            DB::table('finance_stages')->insert($stageRows);

            return $this->agreementData((object) ['id' => $agreementId]);
        });
    }

    public function acceptAgreement(int $agreementId, string $reference, int $adminId): array
    {
        return DB::transaction(function () use ($agreementId, $reference, $adminId): array {
            $agreement = DB::table('finance_agreements')->where('id', $agreementId)->lockForUpdate()->first();
            if (!$agreement || $agreement->status !== 'pending_acceptance') {
                $this->invalid('agreement', 'الاتفاق غير موجود أو تمت معالجته مسبقًا.');
            }
            DB::table('finance_agreements')->where('id', $agreementId)->update([
                'status' => 'accepted',
                'acceptance_reference' => trim($reference),
                'accepted_at' => now(),
                'updated_at' => now(),
            ]);
            $this->syncRequestPaymentSummary((int) $agreement->assignment_id);

            return $this->agreementData((object) ['id' => $agreementId]);
        });
    }

    public function createPayment(int $agreementId, int $stageId, array $data): array
    {
        return DB::transaction(function () use ($agreementId, $stageId, $data): array {
            $stage = DB::table('finance_stages')
                ->where('id', $stageId)
                ->where('agreement_id', $agreementId)
                ->lockForUpdate()
                ->first();
            $agreement = DB::table('finance_agreements')->where('id', $agreementId)->first();
            if (!$stage || !$agreement || $agreement->status !== 'accepted') {
                $this->invalid('stage', 'المرحلة غير موجودة أو لم يعتمد الاتفاق بعد.');
            }

            $amountCents = $this->toCents($data['amount']);
            $accounted = (int) DB::table('finance_payments')
                ->where('stage_id', $stageId)
                ->whereIn('status', ['pending', 'confirmed'])
                ->sum('amount_cents');
            if ($amountCents <= 0 || $amountCents > (int) $stage->amount_cents - $accounted) {
                $this->invalid('amount', 'مبلغ الدفعة يتجاوز المتبقي على هذه المرحلة.');
            }
            $reference = trim($data['reference']);
            if (DB::table('finance_payments')->whereRaw('LOWER(reference) = ?', [mb_strtolower($reference)])->exists()) {
                $this->invalid('reference', 'مرجع الدفعة مستخدم من قبل.');
            }
            $id = DB::table('finance_payments')->insertGetId([
                'stage_id' => $stageId,
                'amount_cents' => $amountCents,
                'reference' => $reference,
                'method' => $data['method'],
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ['id' => $id, 'status' => 'pending'];
        });
    }

    public function verifyPayment(int $paymentId, string $decision, int $adminId): array
    {
        return DB::transaction(function () use ($paymentId, $decision, $adminId): array {
            $payment = DB::table('finance_payments')->where('id', $paymentId)->lockForUpdate()->first();
            if (!$payment || $payment->status !== 'pending') {
                $this->invalid('payment', 'الدفعة غير موجودة أو تمت معالجتها مسبقًا.');
            }
            DB::table('finance_payments')->where('id', $paymentId)->update([
                'status' => $decision,
                'verified_by' => $adminId,
                'verified_at' => now(),
                'updated_at' => now(),
            ]);
            if ($decision === 'confirmed') {
                $this->accrueIfEligible((int) $payment->stage_id);
                $stage = DB::table('finance_stages')->where('id', $payment->stage_id)->first();
                if ($stage) {
                    $agreement = DB::table('finance_agreements')->where('id', $stage->agreement_id)->first();
                    if ($agreement) {
                        $this->syncRequestPaymentSummary((int) $agreement->assignment_id);
                    }
                }
            }

            return ['id' => $paymentId, 'status' => $decision];
        });
    }

    public function updateStageWork(int $stageId, int $educatorId, string $action, ?string $note = null): array
    {
        return DB::transaction(function () use ($stageId, $educatorId, $action, $note): array {
            $stage = DB::table('finance_stages')->where('id', $stageId)->lockForUpdate()->first();
            if (!$stage) {
                abort(404);
            }
            $agreement = DB::table('finance_agreements')->where('id', $stage->agreement_id)->first();
            if (!$agreement || (int) $agreement->educator_id !== $educatorId || $agreement->status !== 'accepted') {
                abort(404);
            }
            if ($action === 'start') {
                if ($stage->work_status !== 'pending') {
                    $this->invalid('stage', 'لا يمكن بدء هذه المرحلة بحالتها الحالية.');
                }
                DB::table('finance_stages')->where('id', $stageId)->update([
                    'work_status' => 'in_progress',
                    'updated_at' => now(),
                ]);
            } else {
                if ($stage->work_status !== 'in_progress') {
                    $this->invalid('stage', 'يجب بدء التنفيذ قبل إرسال الإنجاز.');
                }
                DB::table('finance_stages')->where('id', $stageId)->update([
                    'work_status' => 'submitted',
                    'delivery_note' => trim((string) $note),
                    'submitted_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return ['id' => $stageId, 'work_status' => $action === 'start' ? 'in_progress' : 'submitted'];
        });
    }

    public function reviewStage(int $stageId, string $decision, ?string $note, int $adminId): array
    {
        return DB::transaction(function () use ($stageId, $decision, $note, $adminId): array {
            $stage = DB::table('finance_stages')->where('id', $stageId)->lockForUpdate()->first();
            if (!$stage || $stage->work_status !== 'submitted') {
                $this->invalid('stage', 'لا توجد مرحلة مرسلة بانتظار المراجعة.');
            }
            $approved = $decision === 'approved';
            DB::table('finance_stages')->where('id', $stageId)->update([
                'work_status' => $approved ? 'approved' : 'in_progress',
                'review_note' => $note ? trim($note) : null,
                'approved_at' => $approved ? now() : null,
                'updated_at' => now(),
            ]);
            if ($approved) {
                $this->accrueIfEligible($stageId);
            }

            return ['id' => $stageId, 'work_status' => $approved ? 'approved' : 'in_progress'];
        });
    }

    public function createSettlement(array $stageIds, int $adminId): array
    {
        return DB::transaction(function () use ($stageIds, $adminId): array {
            $stageIds = array_values(array_unique(array_map('intval', $stageIds)));
            if (!$stageIds) {
                $this->invalid('stage_ids', 'اختر مستحقًا واحدًا على الأقل.');
            }

            $items = [];
            $educatorId = null;
            $totalCents = 0;
            foreach ($stageIds as $stageId) {
                $stage = DB::table('finance_stages')->where('id', $stageId)->lockForUpdate()->first();
                if (!$stage) {
                    $this->invalid('stage_ids', 'إحدى المراحل المحددة غير موجودة.');
                }
                $agreement = DB::table('finance_agreements')->where('id', $stage->agreement_id)->first();
                if (!$agreement || $agreement->status !== 'accepted') {
                    $this->invalid('stage_ids', 'كل البنود يجب أن تخص اتفاقات مقبولة.');
                }
                if ($educatorId !== null && $educatorId !== (int) $agreement->educator_id) {
                    $this->invalid('stage_ids', 'يجب أن تخص التسوية مزودًا واحدًا.');
                }
                $educatorId = (int) $agreement->educator_id;
                $financials = $this->stageFinancials($stageId);
                if (!$financials['eligible'] || $financials['available_cents'] <= 0) {
                    $this->invalid('stage_ids', 'إحدى المراحل لا تملك مبلغًا متاحًا للتسوية.');
                }
                $items[] = ['stage_id' => $stageId, 'amount_cents' => $financials['available_cents']];
                $totalCents += $financials['available_cents'];
            }

            $now = now();
            $settlementId = DB::table('finance_settlements')->insertGetId([
                'educator_id' => $educatorId,
                'amount_cents' => $totalCents,
                'status' => 'review',
                'created_by' => $adminId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            foreach ($items as $item) {
                DB::table('finance_settlement_items')->insert([
                    'settlement_id' => $settlementId,
                    'stage_id' => $item['stage_id'],
                    'amount_cents' => $item['amount_cents'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return $this->settlementData((object) ['id' => $settlementId]);
        });
    }

    public function updateSettlement(int $settlementId, string $action, array $data, int $adminId): array
    {
        return DB::transaction(function () use ($settlementId, $action, $data, $adminId): array {
            $settlement = DB::table('finance_settlements')->where('id', $settlementId)->lockForUpdate()->first();
            if (!$settlement) {
                abort(404);
            }

            $updates = ['updated_at' => now()];
            switch ($action) {
                case 'approve':
                    if ($settlement->status !== 'review') {
                        $this->invalid('settlement', 'التسوية ليست بانتظار الاعتماد.');
                    }
                    $updates += ['status' => 'approved', 'approved_at' => now()];
                    break;
                case 'start':
                    if ($settlement->status !== 'approved') {
                        $this->invalid('settlement', 'يجب اعتماد التسوية قبل بدء التحويل.');
                    }
                    $updates += ['status' => 'processing', 'sent_at' => now()];
                    break;
                case 'confirm':
                    if ($settlement->status !== 'processing') {
                        $this->invalid('settlement', 'التحويل ليس قيد المعالجة.');
                    }
                    $reference = trim($data['reference']);
                    if (DB::table('finance_settlements')->whereRaw('LOWER(reference) = ?', [mb_strtolower($reference)])->exists()) {
                        $this->invalid('reference', 'مرجع التحويل مستخدم من قبل.');
                    }
                    $updates += ['status' => 'paid', 'reference' => $reference, 'paid_at' => now()];
                    break;
                case 'fail':
                    if ($settlement->status !== 'processing') {
                        $this->invalid('settlement', 'لا يمكن تسجيل فشل نهائي إلا لتحويل قيد المعالجة.');
                    }
                    $updates += ['status' => 'failed', 'reason' => trim($data['reason'])];
                    break;
                case 'cancel':
                    if (!in_array($settlement->status, ['review', 'approved'], true)) {
                        $this->invalid('settlement', 'لا يمكن إلغاء تسوية بدأ تحويلها.');
                    }
                    $updates += ['status' => 'cancelled', 'reason' => trim($data['reason'])];
                    break;
                default:
                    $this->invalid('action', 'الإجراء غير مدعوم.');
            }

            DB::table('finance_settlements')->where('id', $settlementId)->update($updates);
            if ($action === 'confirm') {
                $items = DB::table('finance_settlement_items')->where('settlement_id', $settlementId)->get();
                foreach ($items as $item) {
                    $stage = DB::table('finance_stages')->where('id', $item->stage_id)->first();
                    DB::table('finance_ledger_entries')->insert([
                        'educator_id' => $settlement->educator_id,
                        'stage_id' => $item->stage_id,
                        'settlement_id' => $settlementId,
                        'entry_key' => 'payout:' . $settlementId . ':' . $item->stage_id,
                        'type' => 'payout',
                        'credit_cents' => 0,
                        'debit_cents' => $item->amount_cents,
                        'description' => 'تحويل مؤكد للتسوية #' . $settlementId . ' — ' . ($stage?->title ?? ''),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            return $this->settlementData((object) ['id' => $settlementId]);
        });
    }

    private function agreementData(object $agreement): array
    {
        $agreement = DB::table('finance_agreements')->where('finance_agreements.id', $agreement->id)
            ->join('assignments', 'assignments.id', '=', 'finance_agreements.assignment_id')
            ->join('tasks', 'tasks.id', '=', 'assignments.task_id')
            ->join('projects', 'projects.id', '=', 'tasks.project_id')
            ->leftJoin('educators', 'educators.id', '=', 'finance_agreements.educator_id')
            ->leftJoin('educational_requests', 'educational_requests.id', '=', 'projects.educational_request_id')
            ->leftJoin('users', 'users.id', '=', 'educational_requests.requester_id')
            ->select([
                'finance_agreements.*',
                'assignments.uuid as assignment_uuid',
                'tasks.title as task_title',
                'projects.title as project_title',
                'educators.name as educator_name',
                'users.name as requester_name',
            ])->first();

        if (!$agreement) {
            abort(404);
        }
        $serviceAgreement = DB::table('service_agreements')
            ->where('finance_agreement_id', $agreement->id)
            ->first();

        $stages = DB::table('finance_stages')
            ->where('agreement_id', $agreement->id)
            ->orderBy('position')
            ->get()
            ->map(fn (object $stage): array => $this->stageData($stage, $agreement))
            ->all();

        $eligibleCents = array_sum(array_map(
            static fn (array $stage): int => $stage['eligible'] ? $stage['net_cents'] : 0,
            $stages
        ));
        $availableCents = array_sum(array_map(static fn (array $stage): int => $stage['available_cents'], $stages));
        $reservedCents = array_sum(array_map(static fn (array $stage): int => $stage['reserved_cents'], $stages));
        $transferredCents = array_sum(array_map(static fn (array $stage): int => $stage['transferred_cents'], $stages));

        return [
            'id' => (int) $agreement->id,
            'assignment_id' => (string) $agreement->assignment_uuid,
            'task_title' => (string) $agreement->task_title,
            'project_title' => (string) $agreement->project_title,
            'educator_id' => (int) $agreement->educator_id,
            'educator_name' => (string) ($agreement->educator_name ?? ''),
            'requester_name' => (string) ($agreement->requester_name ?? ''),
            'amount' => $this->money($agreement->amount_cents),
            'commission_bps' => (int) $agreement->commission_bps,
            'commission_rate' => number_format(((int) $agreement->commission_bps) / 100, 2, '.', ''),
            'scope' => (string) ($serviceAgreement->scope ?? $agreement->scope),
            'deliverables' => $serviceAgreement->deliverables ?? null,
            'deadline' => $serviceAgreement->deadline ?? null,
            'deadline_past' => $serviceAgreement->deadline !== null
                && $serviceAgreement->deadline < now()->toDateString(),
            'exclusions' => $serviceAgreement->exclusions ?? null,
            'status' => (string) $agreement->status,
            'acceptance_reference' => $agreement->acceptance_reference,
            'accepted_at' => $agreement->accepted_at,
            'stages' => $stages,
            'summary' => [
                'eligible' => $this->money($eligibleCents),
                'available' => $this->money($availableCents),
                'reserved' => $this->money($reservedCents),
                'transferred' => $this->money($transferredCents),
            ],
        ];
    }

    private function stageData(object $stage, object $agreement): array
    {
        $payments = DB::table('finance_payments')->where('stage_id', $stage->id)->orderBy('id')->get();
        $confirmedCents = (int) $payments->where('status', 'confirmed')->sum('amount_cents');
        $pendingCents = (int) $payments->where('status', 'pending')->sum('amount_cents');
        $settlementItems = DB::table('finance_settlement_items')
            ->join('finance_settlements', 'finance_settlements.id', '=', 'finance_settlement_items.settlement_id')
            ->where('finance_settlement_items.stage_id', $stage->id)
            ->get(['finance_settlement_items.amount_cents', 'finance_settlements.status']);
        $reservedCents = (int) $settlementItems->whereIn('status', self::ACTIVE_SETTLEMENTS)->sum('amount_cents');
        $transferredCents = (int) $settlementItems->where('status', 'paid')->sum('amount_cents');
        $commissionCents = intdiv(((int) $stage->amount_cents * (int) $agreement->commission_bps) + 5000, 10000);
        $netCents = (int) $stage->amount_cents - $commissionCents;
        $eligible = $agreement->status === 'accepted'
            && $stage->work_status === 'approved'
            && $confirmedCents >= (int) $stage->amount_cents;
        $eligibleCents = $eligible ? $netCents : 0;

        return [
            'id' => (int) $stage->id,
            'title' => (string) $stage->title,
            'amount' => $this->money($stage->amount_cents),
            'amount_cents' => (int) $stage->amount_cents,
            'commission' => $this->money($commissionCents),
            'net' => $this->money($netCents),
            'net_cents' => $netCents,
            'confirmed' => $this->money($confirmedCents),
            'pending' => $this->money($pendingCents),
            'remaining' => $this->money(max(0, (int) $stage->amount_cents - $confirmedCents)),
            'recordable' => $this->money(max(0, (int) $stage->amount_cents - $confirmedCents - $pendingCents)),
            'eligible' => $eligible,
            'available' => $this->money(max(0, $eligibleCents - $reservedCents - $transferredCents)),
            'available_cents' => max(0, $eligibleCents - $reservedCents - $transferredCents),
            'reserved' => $this->money($reservedCents),
            'reserved_cents' => $reservedCents,
            'transferred' => $this->money($transferredCents),
            'transferred_cents' => $transferredCents,
            'work_status' => (string) $stage->work_status,
            'delivery_note' => $stage->delivery_note,
            'review_note' => $stage->review_note,
            'due_date' => $stage->due_date,
            'payments' => $payments->map(fn (object $payment): array => [
                'id' => (int) $payment->id,
                'amount' => $this->money($payment->amount_cents),
                'reference' => (string) $payment->reference,
                'method' => (string) $payment->method,
                'status' => (string) $payment->status,
                'created_at' => (string) $payment->created_at,
            ])->all(),
        ];
    }

    private function stageFinancials(int $stageId): array
    {
        $stage = DB::table('finance_stages')->where('id', $stageId)->first();
        $agreement = $stage ? DB::table('finance_agreements')->where('id', $stage->agreement_id)->first() : null;
        if (!$stage || !$agreement) {
            return ['eligible' => false, 'available_cents' => 0];
        }
        $data = $this->stageData($stage, $agreement);

        return ['eligible' => $data['eligible'], 'available_cents' => $data['available_cents']];
    }

    private function accrueIfEligible(int $stageId): void
    {
        $stage = DB::table('finance_stages')->where('id', $stageId)->lockForUpdate()->first();
        if (!$stage || $stage->work_status !== 'approved') {
            return;
        }
        $agreement = DB::table('finance_agreements')->where('id', $stage->agreement_id)->first();
        if (!$agreement || $agreement->status !== 'accepted') {
            return;
        }
        $paidCents = (int) DB::table('finance_payments')
            ->where('stage_id', $stageId)
            ->where('status', 'confirmed')
            ->sum('amount_cents');
        if ($paidCents < (int) $stage->amount_cents) {
            return;
        }

        $commissionCents = intdiv(((int) $stage->amount_cents * (int) $agreement->commission_bps) + 5000, 10000);
        $netCents = (int) $stage->amount_cents - $commissionCents;
        DB::table('finance_ledger_entries')->insertOrIgnore([
            'educator_id' => $agreement->educator_id,
            'stage_id' => $stageId,
            'entry_key' => 'accrual:' . $stageId,
            'type' => 'accrual',
            'credit_cents' => $netCents,
            'debit_cents' => 0,
            'description' => 'استحقاق صافي المرحلة: ' . $stage->title,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function syncRequestPaymentSummary(int $assignmentId): void
    {
        $requestId = DB::table('assignments')
            ->join('tasks', 'tasks.id', '=', 'assignments.task_id')
            ->join('projects', 'projects.id', '=', 'tasks.project_id')
            ->where('assignments.id', $assignmentId)
            ->value('projects.educational_request_id');

        if (!$requestId) {
            return;
        }

        $agreements = DB::table('finance_agreements')
            ->join('assignments', 'assignments.id', '=', 'finance_agreements.assignment_id')
            ->join('tasks', 'tasks.id', '=', 'assignments.task_id')
            ->join('projects', 'projects.id', '=', 'tasks.project_id')
            ->where('projects.educational_request_id', $requestId)
            ->where('finance_agreements.status', 'accepted')
            ->get(['finance_agreements.id', 'finance_agreements.amount_cents']);

        if ($agreements->isEmpty()) {
            return;
        }

        $agreementIds = $agreements->pluck('id');
        $agreedCents = (int) $agreements->sum('amount_cents');
        $confirmedCents = (int) DB::table('finance_payments')
            ->join('finance_stages', 'finance_stages.id', '=', 'finance_payments.stage_id')
            ->whereIn('finance_stages.agreement_id', $agreementIds)
            ->where('finance_payments.status', 'confirmed')
            ->sum('finance_payments.amount_cents');
        $paymentStatus = $confirmedCents >= $agreedCents
            ? 'paid'
            : ($confirmedCents > 0 ? 'partially_paid' : 'unpaid');

        DB::table('educational_requests')->where('id', $requestId)->update([
            'agreed_amount' => number_format($agreedCents / 100, 2, '.', ''),
            'payment_status' => $paymentStatus,
            'updated_at' => now(),
        ]);
    }

    private function settlementData(object $settlement): array
    {
        $settlement = DB::table('finance_settlements')
            ->leftJoin('educators', 'educators.id', '=', 'finance_settlements.educator_id')
            ->where('finance_settlements.id', $settlement->id)
            ->select(['finance_settlements.*', 'educators.name as educator_name'])
            ->first();
        if (!$settlement) {
            abort(404);
        }
        $items = DB::table('finance_settlement_items')
            ->join('finance_stages', 'finance_stages.id', '=', 'finance_settlement_items.stage_id')
            ->join('finance_agreements', 'finance_agreements.id', '=', 'finance_stages.agreement_id')
            ->join('assignments', 'assignments.id', '=', 'finance_agreements.assignment_id')
            ->join('tasks', 'tasks.id', '=', 'assignments.task_id')
            ->where('finance_settlement_items.settlement_id', $settlement->id)
            ->get([
                'finance_settlement_items.stage_id',
                'finance_settlement_items.amount_cents',
                'finance_stages.title as stage_title',
                'tasks.title as task_title',
            ])
            ->map(fn (object $item): array => [
                'stage_id' => (int) $item->stage_id,
                'stage_title' => (string) $item->stage_title,
                'task_title' => (string) $item->task_title,
                'amount' => $this->money($item->amount_cents),
            ])->all();

        return [
            'id' => (int) $settlement->id,
            'educator_id' => (int) $settlement->educator_id,
            'educator_name' => (string) ($settlement->educator_name ?? ''),
            'amount' => $this->money($settlement->amount_cents),
            'status' => (string) $settlement->status,
            'reference' => $settlement->reference,
            'reason' => $settlement->reason,
            'created_at' => (string) $settlement->created_at,
            'approved_at' => $settlement->approved_at,
            'sent_at' => $settlement->sent_at,
            'paid_at' => $settlement->paid_at,
            'items' => $items,
        ];
    }

    private function toCents(mixed $amount): int
    {
        $formatted = number_format((float) $amount, 2, '.', '');
        [$whole, $fraction] = array_pad(explode('.', $formatted, 2), 2, '00');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    private function money(mixed $cents): string
    {
        return number_format(((int) $cents) / 100, 2, '.', '');
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
