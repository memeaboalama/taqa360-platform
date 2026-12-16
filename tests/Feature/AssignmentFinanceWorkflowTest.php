<?php

namespace Tests\Feature;

use Domain\Project\Services\AssignmentFinanceService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class AssignmentFinanceWorkflowTest extends TestCase
{
    private AssignmentFinanceService $finance;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'assignment_finance_test',
            'database.connections.assignment_finance_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
        ]);
        DB::purge('assignment_finance_test');

        Schema::create('educators', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });
        Schema::create('educational_requests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('requester_id')->nullable();
        });
        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->unsignedBigInteger('educational_request_id')->nullable();
        });
        Schema::create('tasks', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->unsignedBigInteger('project_id');
        });
        Schema::create('assignments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->unsignedBigInteger('task_id');
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->string('status');
            $table->decimal('amount', 10, 2)->default(0);
            $table->timestamp('deleted_at')->nullable();
        });

        $migration = require app_path('Domain/Project/Migrations/2026_12_13_000001_create_assignment_finance_tables.php');
        $migration->up();
        $this->finance = app(AssignmentFinanceService::class);
        $this->createAssignment();
    }

    public function test_stage_earns_only_after_full_confirmed_collection_and_approved_work(): void
    {
        $agreement = $this->createAcceptedAgreement();
        $stageId = $agreement['stages'][0]['id'];

        $payment = $this->finance->createPayment($agreement['id'], $stageId, [
            'amount' => '25.00',
            'reference' => 'COLLECTION-1',
            'method' => 'bank',
        ]);
        $this->finance->verifyPayment($payment['id'], 'confirmed', 1);
        $this->finance->updateStageWork($stageId, 7, 'start');
        $this->finance->updateStageWork($stageId, 7, 'submit', 'تم إنجاز نصف العمل.');
        $this->finance->reviewStage($stageId, 'approved', null, 1);

        $overview = $this->finance->educatorOverview(7);
        $this->assertSame('0.00', $overview['summary']['eligible']);
        $this->assertSame('approved', $overview['agreements'][0]['stages'][0]['work_status']);
        $this->assertSame(0, DB::table('finance_ledger_entries')->count());

        $secondPayment = $this->finance->createPayment($agreement['id'], $stageId, [
            'amount' => '25.00',
            'reference' => 'COLLECTION-2',
            'method' => 'bank',
        ]);
        $this->finance->verifyPayment($secondPayment['id'], 'confirmed', 1);

        $overview = $this->finance->educatorOverview(7);
        $stage = $overview['agreements'][0]['stages'][0];
        $this->assertSame('45.00', $stage['available']);
        $this->assertTrue($stage['eligible']);
        $this->assertSame('45.00', $overview['summary']['eligible']);
        $this->assertSame(1, DB::table('finance_ledger_entries')->where('type', 'accrual')->count());
    }

    public function test_settlement_reserves_once_and_debits_only_after_confirmed_transfer(): void
    {
        $agreement = $this->createAcceptedAgreement();
        $stageId = $agreement['stages'][0]['id'];
        $this->finance->updateStageWork($stageId, 7, 'start');
        $this->finance->updateStageWork($stageId, 7, 'submit', 'تم إنجاز المرحلة بالكامل.');
        $this->finance->reviewStage($stageId, 'approved', null, 1);
        $payment = $this->finance->createPayment($agreement['id'], $stageId, [
            'amount' => '50.00',
            'reference' => 'FULL-COLLECTION',
            'method' => 'bank',
        ]);
        $this->finance->verifyPayment($payment['id'], 'confirmed', 1);

        $settlement = $this->finance->createSettlement([$stageId], 1);
        $overview = $this->finance->educatorOverview(7);
        $this->assertSame('0.00', $overview['summary']['available']);
        $this->assertSame('45.00', $overview['summary']['reserved']);

        $this->expectException(ValidationException::class);
        $this->finance->createSettlement([$stageId], 1);
    }

    public function test_transfer_confirmation_creates_a_single_ledger_debit(): void
    {
        $agreement = $this->createAcceptedAgreement();
        $stageId = $agreement['stages'][0]['id'];
        $this->finance->updateStageWork($stageId, 7, 'start');
        $this->finance->updateStageWork($stageId, 7, 'submit', 'تم إنجاز المرحلة بالكامل.');
        $this->finance->reviewStage($stageId, 'approved', null, 1);
        $payment = $this->finance->createPayment($agreement['id'], $stageId, [
            'amount' => '50.00',
            'reference' => 'PAYMENT-FULL',
            'method' => 'bank',
        ]);
        $this->finance->verifyPayment($payment['id'], 'confirmed', 1);

        $settlement = $this->finance->createSettlement([$stageId], 1);
        $this->finance->updateSettlement($settlement['id'], 'approve', [], 1);
        $this->finance->updateSettlement($settlement['id'], 'start', [], 1);
        $this->finance->updateSettlement($settlement['id'], 'confirm', ['reference' => 'TRANSFER-001'], 1);

        $overview = $this->finance->educatorOverview(7);
        $this->assertSame('0.00', $overview['summary']['available']);
        $this->assertSame('45.00', $overview['summary']['transferred']);
        $this->assertSame(1, DB::table('finance_ledger_entries')->where('type', 'payout')->count());
    }

    public function test_provider_cannot_update_another_educators_stage(): void
    {
        $agreement = $this->createAcceptedAgreement();

        $this->expectException(NotFoundHttpException::class);
        $this->finance->updateStageWork($agreement['stages'][0]['id'], 8, 'start');
    }

    private function createAssignment(): void
    {
        DB::table('educators')->insert(['id' => 7, 'name' => 'مزود تجريبي']);
        DB::table('users')->insert(['id' => 3, 'name' => 'عميل تجريبي']);
        DB::table('educational_requests')->insert(['id' => 5, 'requester_id' => 3]);
        DB::table('projects')->insert(['id' => 10, 'title' => 'مشروع تجريبي', 'educational_request_id' => 5]);
        DB::table('tasks')->insert(['id' => 20, 'title' => 'مهمة تجريبية', 'project_id' => 10]);
        DB::table('assignments')->insert([
            'id' => 30,
            'uuid' => '8a9e8233-44a4-4dfa-9001-a81d2a3d8931',
            'task_id' => 20,
            'assigned_to' => 7,
            'status' => 'accepted',
            'amount' => '50.00',
        ]);
    }

    private function createAcceptedAgreement(): array
    {
        $agreement = $this->finance->createAgreement([
            'assignment_id' => '8a9e8233-44a4-4dfa-9001-a81d2a3d8931',
            'amount' => '100.00',
            'commission_bps' => 1000,
            'stage_count' => 2,
            'scope' => 'تنفيذ الخدمة على مرحلتين',
            'due_date' => '2026-12-31',
        ], 1);
        $agreement = $this->finance->acceptAgreement($agreement['id'], 'CLIENT-ACCEPT-01', 1);

        return $agreement;
    }
}
