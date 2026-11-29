<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Database;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Request;
use App\Response;
use App\Repositories\FinanceRepository;
use App\Repositories\FinanceGovernanceRepository;
use App\Repositories\GradeRepository;
use App\Repositories\StudentRepository;
use App\Services\FeeApplicabilityService;
use App\Services\FinanceGovernanceService;
use RuntimeException;

final class FinanceController extends Controller
{
    private FinanceRepository $repository;

    public function __construct(?FinanceRepository $repository = null)
    {
        $this->repository = $repository ?? new FinanceRepository();
    }

    public function index(Request $request): void
    {
        $activeYearId = AcademicYearContext::activeYearId();
        $summary = $this->repository->getSummary($activeYearId);
        $recentInvoices = $this->repository->allInvoices($activeYearId);
        $this->view('finance/index', [
            'summary'  => $summary,
            'invoices' => array_slice($recentInvoices, 0, 10),
        ]);
    }

    public function invoices(Request $request): void
    {
        $activeYearId = AcademicYearContext::activeYearId();
        $status = $request->query('status');
        $invoices = $this->repository->allInvoices($activeYearId, null, $status ? (string) $status : null);
        $this->view('finance/invoices', ['invoices' => $invoices, 'activeStatus' => $status]);
    }

    public function showInvoice(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/finance/invoices');
            return;
        }
        $invoice = $this->repository->findInvoice($id);
        if ($invoice === null) {
            Flash::error(__('finance.invoice_not_found'));
            Response::redirect('/finance/invoices');
            return;
        }

        $payments = $this->repository->getPayments((int) $id);
        $governance = new FinanceGovernanceRepository();
        $this->view('finance/show_invoice', [
            'invoice' => $invoice,
            'payments' => $payments,
            'waivers' => $governance->waiversForInvoice((int) $id),
            'canRequestWaiver' => hasPermission('finance.manage'),
            'canApproveWaiver' => hasPermission('finance.approve'),
        ]);
    }

    public function createInvoice(Request $request): void
    {
        $activeYearId = AcademicYearContext::activeYearId();
        $students = (new StudentRepository())->all();
        $this->view('finance/create_invoice', [
            'students'       => $students,
            'academicYearId' => $activeYearId,
        ]);
    }

    public function storeInvoice(Request $request): void
    {
        $activeYearId = AcademicYearContext::activeYearId();
        if ($activeYearId === null) {
            Flash::error(__('finance.no_active_year'));
            Response::redirect('/finance');
            return;
        }

        $studentId = (int) $request->post('student_id');
        $title = trim((string) $request->post('title'));
        $amount = (float) $request->post('total_amount', 0.0);
        $discount = (float) $request->post('discount_amount', 0.0);
        $dueDate = (string) $request->post('due_date', date('Y-m-d', strtotime('+30 days')));

        if ($studentId <= 0 || $title === '' || $amount <= 0) {
            Flash::error(__('finance.invalid_invoice_data'));
            Response::redirect('/finance/invoices/create');
            return;
        }

        try {
            (new FinanceGovernanceService())->authorizeDiscount((string) $discount, $this->actorId());
        } catch (RuntimeException $e) {
            $this->governanceError($e, '/finance/invoices/create');
            return;
        }

        $invoiceNumber = 'INV-' . date('Y') . '-' . str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT);

        $id = $this->repository->createInvoice([
            'invoice_number'   => $invoiceNumber,
            'student_id'       => $studentId,
            'academic_year_id' => $activeYearId,
            'title'            => $title,
            'total_amount'     => $amount,
            'discount_amount'  => $discount,
            'due_date'         => $dueDate,
            'notes'            => trim((string) $request->post('notes')) ?: null,
        ]);

        Flash::success(__('finance.invoice_created', ['number' => $invoiceNumber]));
        Response::redirect('/finance/invoices/' . $id);
    }

    public function recordPayment(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/finance/invoices');
            return;
        }
        $amount = (float) $request->post('amount', 0.0);
        if ($amount <= 0) {
            Flash::error(__('finance.invalid_payment_amount'));
            Response::redirect('/finance/invoices/' . $id);
            return;
        }

        $receiptNumber = 'REC-' . date('Y') . '-' . str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT);

        try {
            $this->repository->recordPayment([
                'invoice_id'       => (int) $id,
                'receipt_number'   => $receiptNumber,
                'amount'           => $amount,
                'payment_date'     => (string) $request->post('payment_date', date('Y-m-d')),
                'payment_method'   => (string) $request->post('payment_method', 'cash'),
                'reference_number' => trim((string) $request->post('reference_number')) ?: null,
                'notes'            => trim((string) $request->post('notes')) ?: null,
                'recorded_by'      => $_SESSION['user_id'] ?? null,
            ]);
        } catch (\RuntimeException $e) {
            // The repository refuses an overpayment, a cancelled invoice and an
            // already-settled one by throwing a stable code. Without this catch
            // the cashier got the generic 500 error page instead of the reason.
            $key = 'finance.' . $e->getMessage();
            $message = __($key);
            Flash::error($message === $key ? __('finance.invalid_payment_amount') : $message);
            Response::redirect('/finance/invoices/' . $id);
            return;
        }

        Flash::success(__('finance.payment_recorded', ['receipt' => $receiptNumber]));
        Response::redirect('/finance/invoices/' . $id);
    }

    public function structures(Request $request): void
    {
        $activeYearId = AcademicYearContext::activeYearId();
        $categories = $this->repository->allCategories();
        $service = new FeeApplicabilityService($this->repository);
        $structures = $activeYearId !== null ? $service->reach($activeYearId) : [];
        $grades = (new GradeRepository())->all();
        $classes = $activeYearId !== null
            ? Database::connection()
                ->prepare('SELECT id, grade_id, name FROM classes WHERE academic_year_id = :y AND is_active = 1 ORDER BY name')
            : null;
        $classRows = [];
        if ($classes !== null) {
            $classes->execute(['y' => $activeYearId]);
            $classRows = $classes->fetchAll() ?: [];
        }

        $this->view('finance/structures', [
            'categories' => $categories,
            'structures' => $structures,
            'grades'     => $grades,
            'classes'    => $classRows,
        ]);
    }

    public function storeStructure(Request $request): void
    {
        $activeYearId = AcademicYearContext::activeYearId();
        if ($activeYearId === null) {
            Flash::error(__('finance.no_active_year'));
            Response::redirect('/finance/structures');
            return;
        }

        try {
            (new FeeApplicabilityService($this->repository))->saveStructure($activeYearId, [
                'grade_id'        => (int) $request->post('grade_id'),
                'class_id'        => (string) ($request->post('class_id', '') ?? ''),
                'student_id'      => (string) ($request->post('student_id', '') ?? ''),
                'fee_category_id' => (int) $request->post('fee_category_id'),
                'name_en'         => (string) ($request->post('name_en', '') ?? ''),
                'name_ar'         => (string) ($request->post('name_ar', '') ?? ''),
                'amount'          => (string) ($request->post('amount', '') ?? ''),
                'due_date'        => (string) ($request->post('due_date', '') ?? ''),
            ], $_SESSION['user_id'] ?? null);
        } catch (RuntimeException $e) {
            $key = 'finance.err_structure_' . $e->getMessage();
            $message = __($key);
            Flash::error($message === $key ? __('finance.invalid_structure_data') : $message);
            Response::redirect('/finance/structures');
            return;
        }

        Flash::success(__('finance.structure_created'));
        Response::redirect('/finance/structures');
    }

    /** GET /finance/billing -- who each fee reaches, and a safe preview. */
    public function billing(Request $request): void
    {
        $activeYearId = AcademicYearContext::activeYearId();
        $service = new FeeApplicabilityService($this->repository);
        $this->view('finance/billing', [
            'hasActiveYear' => $activeYearId !== null,
            'structures'    => $activeYearId === null ? [] : $service->reach($activeYearId),
            'preview'       => $activeYearId === null ? null : $service->run($activeYearId, true, null),
        ]);
    }

    /** POST /finance/billing -- create the invoices a preview described. */
    public function runBilling(Request $request): void
    {
        $activeYearId = AcademicYearContext::activeYearId();
        if ($activeYearId === null) {
            Flash::error(__('finance.no_active_year'));
            Response::redirect('/finance/billing');
            return;
        }

        $result = (new FeeApplicabilityService($this->repository))->run($activeYearId, false, $_SESSION['user_id'] ?? null);

        if ($result['created'] === 0) {
            Flash::info(__('finance.billing_nothing', ['skipped' => (string) $result['skipped']]));
        } else {
            Flash::success(__('finance.billing_created', [
                'created' => (string) $result['created'],
                'total' => $result['total'],
            ]));
        }
        Response::redirect('/finance/billing');
    }

    // ---------------------------------------------------- governance screens

    /** GET /finance/governance -- periods, approval limits and pending waivers. */
    public function governance(Request $request): void
    {
        $repo = new FinanceGovernanceRepository();
        $this->view('finance/governance', [
            'periods' => $repo->periods(),
            'limits' => $repo->limits(),
            'users' => $repo->activeUsers(),
            'pending' => $repo->pendingWaivers(),
        ]);
    }

    /** POST /finance/periods */
    public function storePeriod(Request $request): void
    {
        try {
            (new FinanceGovernanceService())->createPeriod(
                (string) ($request->post('label') ?? ''),
                (string) ($request->post('starts_on') ?? ''),
                (string) ($request->post('ends_on') ?? ''),
                $this->actorId()
            );
            Flash::success(__('finance.gov.period_created'));
        } catch (RuntimeException $e) {
            $this->governanceError($e, '/finance/governance#periods');
            return;
        }
        Response::redirect('/finance/governance#periods');
    }

    /** POST /finance/periods/{id}/close */
    public function closePeriod(Request $request): void
    {
        $repo = new FinanceGovernanceRepository();
        $period = $repo->findPeriod((int) $request->paramInt('id'));
        if ($period === null) {
            Flash::error(__('finance.gov.period_not_found'));
            Response::redirect('/finance/governance#periods');
            return;
        }
        try {
            (new FinanceGovernanceService())->closePeriod($period, (string) ($request->post('reason') ?? ''), $this->actorId());
            Flash::success(__('finance.gov.period_closed'));
        } catch (RuntimeException $e) {
            $this->governanceError($e, '/finance/governance#periods');
            return;
        }
        Response::redirect('/finance/governance#periods');
    }

    /** POST /finance/limits */
    public function storeLimit(Request $request): void
    {
        try {
            (new FinanceGovernanceService())->setLimit(
                (int) $request->post('user_id', 0),
                (string) ($request->post('max_amount') ?? ''),
                $this->actorId()
            );
            Flash::success(__('finance.gov.limit_saved'));
        } catch (RuntimeException $e) {
            $this->governanceError($e, '/finance/governance#limits');
            return;
        }
        Response::redirect('/finance/governance#limits');
    }

    /** POST /finance/invoices/{id}/waivers */
    public function requestWaiver(Request $request): void
    {
        $id = (int) $request->paramInt('id');
        $invoice = $this->repository->findInvoice($id);
        if ($invoice === null) {
            Flash::error(__('finance.invoice_not_found'));
            Response::redirect('/finance/invoices');
            return;
        }
        try {
            (new FinanceGovernanceService())->requestWaiver(
                $invoice,
                (string) ($request->post('amount') ?? ''),
                (string) ($request->post('reason') ?? ''),
                $this->actorId()
            );
            Flash::success(__('finance.gov.waiver_requested'));
        } catch (RuntimeException $e) {
            $this->governanceError($e, '/finance/invoices/' . $id . '#waivers');
            return;
        }
        Response::redirect('/finance/invoices/' . $id . '#waivers');
    }

    /** POST /finance/waivers/{id}/approve */
    public function approveWaiver(Request $request): void
    {
        $this->decideWaiver($request, true);
    }

    /** POST /finance/waivers/{id}/reject */
    public function rejectWaiver(Request $request): void
    {
        $this->decideWaiver($request, false);
    }

    private function decideWaiver(Request $request, bool $approve): void
    {
        $repo = new FinanceGovernanceRepository();
        $waiver = $repo->findWaiver((int) $request->paramInt('id'));
        if ($waiver === null) {
            Flash::error(__('finance.gov.waiver_not_found'));
            Response::redirect('/finance/governance#waivers');
            return;
        }
        $back = '/finance/invoices/' . (int) $waiver['invoice_id'] . '#waivers';
        try {
            $service = new FinanceGovernanceService();
            if ($approve) {
                $service->approveWaiver($waiver, $request->post('note'), $this->actorId());
                Flash::success(__('finance.gov.waiver_approved'));
            } else {
                $service->rejectWaiver($waiver, (string) ($request->post('note') ?? ''), $this->actorId());
                Flash::success(__('finance.gov.waiver_rejected'));
            }
        } catch (RuntimeException $e) {
            $this->governanceError($e, $back);
            return;
        }
        Response::redirect($back);
    }

    private function governanceError(RuntimeException $e, string $back): void
    {
        $key = 'finance.gov.' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('finance.gov.generic') : $message);
        Response::redirect($back);
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }
}
