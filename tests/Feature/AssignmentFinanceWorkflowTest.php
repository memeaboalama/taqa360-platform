<?php

namespace Tests\Feature;

use Domain\Project\Services\AssignmentFinanceService;
use App\Application\Admin\Controllers\Api\FinanceController;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class AssignmentFinanceWorkflowTest extends TestCase
{
    private AssignmentFinanceService $finance;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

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
            $table->decimal('agreed_amount', 10, 2)->nullable();
            $table->string('payment_status')->default('unpaid');
            $table->timestamps();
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
            $table->decimal('budget', 10, 2)->nullable();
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
        $serviceAgreementMigration = require app_path('Domain/Project/Migrations/2026_12_13_000002_create_service_agreements_table.php');
        $serviceAgreementMigration->up();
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

    public function test_pending_collection_is_not_paid_and_example_financial_totals_are_exact(): void
    {
        Carbon::setTestNow('2026-12-24 12:00:00');
        DB::table('tasks')->where('id', 20)->update(['budget' => '600.00']);
        DB::table('assignments')->where('id', 30)->update(['amount' => '500.00']);
        $assignment = $this->finance->adminOverview()['assignments'][0];
        $this->assertSame('600', $assignment['expected_budget']);
        $this->assertSame('500', $assignment['amount']);

        $agreement = $this->finance->createAgreement([
            'assignment_id' => '8a9e8233-44a4-4dfa-9001-a81d2a3d8931',
            'amount' => '500.00',
            'commission_bps' => 1000,
            'stage_count' => 1,
            'scope' => 'تنفيذ الخدمة حسب النطاق المتفق عليه',
            'deliverables' => 'تسليم الملف النهائي بصيغة PDF',
            'exclusions' => 'لا يشمل إعداد عرض تقديمي',
            'due_date' => '2026-12-31',
        ], 1);
        DB::table('service_agreements')->where('finance_agreement_id', $agreement['id'])->update(['deadline' => null]);
        $overview = $this->finance->requestOverview(5);
        $this->assertNull($overview['summary']);
        $this->assertSame('pending_acceptance', $overview['agreements'][0]['status']);
        $this->assertSame('50.00', $overview['agreements'][0]['commissionAmount']);
        $this->assertSame('450.00', $overview['agreements'][0]['providerNet']);
        $this->assertSame('2026-12-31', $overview['agreements'][0]['deadline']);
        $this->assertFalse($overview['agreements'][0]['deadlinePast']);
        DB::table('service_agreements')
            ->where('finance_agreement_id', $agreement['id'])
            ->update(['deadline' => '2025-11-30']);
        $this->assertTrue($this->finance->requestOverview(5)['agreements'][0]['deadlinePast']);
        DB::table('service_agreements')
            ->where('finance_agreement_id', $agreement['id'])
            ->update(['deadline' => null]);
        $this->assertSame('تسليم الملف النهائي بصيغة PDF', $agreement['deliverables']);
        $this->assertSame('لا يشمل إعداد عرض تقديمي', $agreement['exclusions']);
        $agreement = $this->finance->acceptAgreement($agreement['id'], 'CLIENT-APPROVAL-01', 1);
        $stageId = $agreement['stages'][0]['id'];
        $requestSummaryMigration = require app_path('Domain/Project/Migrations/2026_12_13_000003_sync_request_payment_status_from_finance.php');
        $requestSummaryMigration->up();

        $this->finance->updateStageWork($stageId, 7, 'start');
        $this->finance->updateStageWork($stageId, 7, 'submit', 'تم إنجاز الخدمة كاملة.');
        $this->finance->reviewStage($stageId, 'approved', null, 1);
        $payment = $this->finance->createPayment($agreement['id'], $stageId, [
            'amount' => '250.00',
            'reference' => 'SAMPLE-PAYMENT-250-A',
            'method' => 'bank',
        ]);

        $overview = $this->finance->educatorOverview(7);
        $stage = $overview['agreements'][0]['stages'][0];
        $this->assertSame('0.00', $stage['confirmed']);
        $this->assertSame('250.00', $stage['pending']);
        $this->assertSame('500.00', $stage['remaining']);
        $this->assertSame('250.00', $stage['recordable']);
        $requestOverview = $this->finance->requestOverview(5);
        $this->assertSame('500.00', $requestOverview['summary']['agreed']);
        $this->assertSame('0.00', $requestOverview['summary']['confirmed']);
        $this->assertSame('500.00', $requestOverview['summary']['remaining']);
        $this->assertFalse($stage['eligible']);
        $this->assertSame('0.00', $overview['summary']['eligible']);
        $this->assertSame('0.00', $this->finance->adminOverview()['summary']['collected']);
        $request = DB::table('educational_requests')->where('id', 5)->first();
        $this->assertSame('unpaid', $request->payment_status);
        $this->assertSame(500, (int) $request->agreed_amount);

        $this->finance->verifyPayment($payment['id'], 'confirmed', 1);

        $overview = $this->finance->educatorOverview(7);
        $stage = $overview['agreements'][0]['stages'][0];
        $this->assertSame('250.00', $stage['confirmed']);
        $this->assertSame('250.00', $stage['remaining']);
        $requestOverview = $this->finance->requestOverview(5);
        $this->assertSame('250.00', $requestOverview['summary']['confirmed']);
        $this->assertSame('250.00', $requestOverview['summary']['remaining']);
        $this->assertSame('partially_paid', $requestOverview['summary']['paymentStatus']);
        $this->assertFalse($stage['eligible']);
        $request = DB::table('educational_requests')->where('id', 5)->first();
        $this->assertSame('partially_paid', $request->payment_status);
        $this->assertSame(500, (int) $request->agreed_amount);

        $secondPayment = $this->finance->createPayment($agreement['id'], $stageId, [
            'amount' => '250.00',
            'reference' => 'SAMPLE-PAYMENT-250-B',
            'method' => 'bank',
        ]);
        $overview = $this->finance->educatorOverview(7);
        $stage = $overview['agreements'][0]['stages'][0];
        $this->assertSame('250.00', $stage['pending']);
        $this->assertSame('250.00', $stage['remaining']);
        $this->assertSame('0.00', $stage['recordable']);
        $this->assertSame('250.00', $this->finance->adminOverview()['summary']['collected']);
        $request = DB::table('educational_requests')->where('id', 5)->first();
        $this->assertSame('partially_paid', $request->payment_status);
        $this->assertSame(500, (int) $request->agreed_amount);

        $this->finance->verifyPayment($secondPayment['id'], 'confirmed', 1);

        $overview = $this->finance->educatorOverview(7);
        $stage = $overview['agreements'][0]['stages'][0];
        $this->assertSame('500.00', $stage['confirmed']);
        $this->assertSame('0.00', $stage['remaining']);
        $this->assertSame('50.00', $stage['commission']);
        $this->assertSame('450.00', $stage['net']);
        $requestOverview = $this->finance->requestOverview(5);
        $this->assertSame('500.00', $requestOverview['summary']['agreed']);
        $this->assertSame('500.00', $requestOverview['summary']['confirmed']);
        $this->assertSame('0.00', $requestOverview['summary']['remaining']);
        $this->assertSame('paid', $requestOverview['summary']['paymentStatus']);
        $this->assertSame('50.00', $requestOverview['agreements'][0]['stages'][0]['commission']);
        $this->assertSame('450.00', $requestOverview['agreements'][0]['stages'][0]['providerNet']);
        $this->assertSame('50.00', $requestOverview['agreements'][0]['commissionAmount']);
        $this->assertSame('450.00', $requestOverview['agreements'][0]['providerNet']);
        $this->assertTrue($stage['eligible']);
        $this->assertSame('450.00', $stage['available']);
        $this->assertSame('450.00', $overview['summary']['eligible']);
        $this->assertSame('500.00', $this->finance->adminOverview()['summary']['collected']);
        $request = DB::table('educational_requests')->where('id', 5)->first();
        $this->assertSame('paid', $request->payment_status);
        $this->assertSame(500, (int) $request->agreed_amount);
    }

    public function test_financial_agreement_rejects_past_deadlines(): void
    {
        Carbon::setTestNow('2026-12-24 12:00:00');
        $controller = new FinanceController($this->finance);

        $this->expectException(ValidationException::class);
        $controller->createAgreement(Request::create('/finance/agreements', 'POST', [
            'assignment_id' => '8a9e8233-44a4-4dfa-9001-a81d2a3d8931',
            'amount' => '500.00',
            'commission_bps' => 1000,
            'stage_count' => 1,
            'scope' => 'تنفيذ الخدمة حسب النطاق المتفق عليه',
            'deliverables' => 'تسليم الملف النهائي بصيغة PDF',
            'exclusions' => 'لا يشمل إعداد عرض تقديمي',
            'due_date' => '2025-11-30',
        ]));
    }

    private function createAssignment(): void
    {
        DB::table('educators')->insert(['id' => 7, 'name' => 'مزود تجريبي']);
        DB::table('users')->insert(['id' => 3, 'name' => 'عميل تجريبي']);
        DB::table('educational_requests')->insert(['id' => 5, 'requester_id' => 3]);
        DB::table('projects')->insert(['id' => 10, 'title' => 'مشروع تجريبي', 'educational_request_id' => 5]);
        DB::table('tasks')->insert(['id' => 20, 'title' => 'مهمة تجريبية', 'project_id' => 10, 'budget' => null]);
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
            'deliverables' => 'تسليم مخرجات المرحلتين',
            'exclusions' => 'لا يشمل أعمالًا إضافية',
            'due_date' => '2026-12-31',
        ], 1);
        $agreement = $this->finance->acceptAgreement($agreement['id'], 'CLIENT-ACCEPT-01', 1);

        return $agreement;
    }
}
