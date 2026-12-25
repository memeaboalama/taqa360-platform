<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('educational_requests')) {
            return;
        }

        $agreementsByRequest = DB::table('finance_agreements')
            ->join('assignments', 'assignments.id', '=', 'finance_agreements.assignment_id')
            ->join('tasks', 'tasks.id', '=', 'assignments.task_id')
            ->join('projects', 'projects.id', '=', 'tasks.project_id')
            ->whereNotNull('projects.educational_request_id')
            ->where('finance_agreements.status', 'accepted')
            ->groupBy('projects.educational_request_id')
            ->orderBy('projects.educational_request_id')
            ->selectRaw('projects.educational_request_id as request_id, SUM(finance_agreements.amount_cents) as agreed_cents')
            ->get();

        foreach ($agreementsByRequest as $summary) {
            $confirmedCents = (int) DB::table('finance_payments')
                ->join('finance_stages', 'finance_stages.id', '=', 'finance_payments.stage_id')
                ->join('finance_agreements', 'finance_agreements.id', '=', 'finance_stages.agreement_id')
                ->join('assignments', 'assignments.id', '=', 'finance_agreements.assignment_id')
                ->join('tasks', 'tasks.id', '=', 'assignments.task_id')
                ->join('projects', 'projects.id', '=', 'tasks.project_id')
                ->where('projects.educational_request_id', $summary->request_id)
                ->where('finance_agreements.status', 'accepted')
                ->where('finance_payments.status', 'confirmed')
                ->sum('finance_payments.amount_cents');
            $agreedCents = (int) $summary->agreed_cents;
            $paymentStatus = $confirmedCents >= $agreedCents
                ? 'paid'
                : ($confirmedCents > 0 ? 'partially_paid' : 'unpaid');

            DB::table('educational_requests')->where('id', $summary->request_id)->update([
                'agreed_amount' => number_format($agreedCents / 100, 2, '.', ''),
                'payment_status' => $paymentStatus,
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
    }
};
