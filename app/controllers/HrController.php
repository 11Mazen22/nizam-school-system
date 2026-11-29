<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Request;
use App\Response;
use App\Repositories\EmploymentContractRepository;
use App\Repositories\HrRepository;
use App\Repositories\TeacherRepository;
use App\Services\EmploymentContractService;
use App\Services\LeaveService;
use RuntimeException;

final class HrController extends Controller
{
    private HrRepository $repository;
    private LeaveService $leaves;
    private EmploymentContractService $contracts;

    public function __construct(
        ?HrRepository $repository = null,
        ?LeaveService $leaves = null,
        ?EmploymentContractService $contracts = null
    ) {
        $this->repository = $repository ?? new HrRepository();
        $this->leaves = $leaves ?? new LeaveService();
        $this->contracts = $contracts ?? new EmploymentContractService();
    }

    public function index(Request $request): void
    {
        $departments = $this->repository->allDepartments();
        $designations = $this->repository->allDesignations();
        $leaves = $this->repository->allLeaves();
        $teachers = (new TeacherRepository())->all();

        $this->view('hr/index', [
            'departments'  => $departments,
            'designations' => $designations,
            'leaves'       => $leaves,
            'teachers'     => $teachers,
        ]);
    }

    public function leaves(Request $request): void
    {
        $status = $request->query('status');
        $leaves = $this->repository->allLeaves($status ? (string) $status : null);
        $teachers = (new TeacherRepository())->all();
        $yearId = AcademicYearContext::activeYearId();
        $balances = $yearId === null ? [] : $this->leaves->matrix($yearId, $teachers);

        $this->view('hr/leaves', [
            'leaves'       => $leaves,
            'teachers'     => $teachers,
            'activeStatus' => $status,
            'balances'     => $balances,
            'yearId'       => $yearId,
        ]);
    }

    public function storeLeave(Request $request): void
    {
        $teacherId = (int) $request->post('teacher_id');
        $type = (string) $request->post('leave_type', 'annual');
        $start = (string) $request->post('start_date');
        $end = (string) $request->post('end_date');
        $reason = trim((string) $request->post('reason'));
        $userId = (int) ($_SESSION['user_id'] ?? 0);

        try {
            $this->leaves->request($teacherId, $type, $start, $end, $reason, $userId ?: null);
            Flash::success(__('hr.leave_requested_success'));
        } catch (RuntimeException $e) {
            $key = match ($e->getMessage()) {
                'overlapping_leave' => 'hr.leave_overlap',
                'invalid_range' => 'hr.leave_invalid_range',
                'no_active_year' => 'students.no_active_year',
                default => 'hr.missing_leave_fields',
            };
            Flash::error(__($key));
        }
        Response::redirect('/hr/leaves');
    }

    public function actionLeave(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/hr/leaves');
            return;
        }
        $status = (string) $request->post('status'); // approved or rejected
        $notes = trim((string) $request->post('action_notes')) ?: null;
        $userId = (int) ($_SESSION['user_id'] ?? 1);

        try {
            $this->leaves->decide((int) $id, $status, $userId, $notes);
            Flash::success(__('hr.leave_status_updated'));
        } catch (RuntimeException $e) {
            $key = match ($e->getMessage()) {
                'insufficient_balance' => 'hr.leave_insufficient_balance',
                'not_pending' => 'hr.leave_not_pending',
                default => 'hr.leave_not_pending',
            };
            Flash::error(__($key));
        }
        Response::redirect('/hr/leaves');
    }

    public function storeEntitlement(Request $request): void
    {
        $teacherId = (int) $request->post('teacher_id');
        $type = (string) $request->post('leave_type', 'annual');
        $days = (float) $request->post('entitled_days', '0');
        $yearId = AcademicYearContext::activeYearId();
        $userId = (int) ($_SESSION['user_id'] ?? 0);

        if ($yearId === null) {
            Flash::error(__('students.no_active_year'));
            Response::redirect('/hr/leaves');
            return;
        }
        try {
            $this->leaves->setEntitlement($teacherId, $yearId, $type, $days, $userId ?: null);
            Flash::success(__('hr.entitlement_saved'));
        } catch (RuntimeException) {
            Flash::error(__('hr.entitlement_invalid'));
        }
        Response::redirect('/hr/leaves');
    }

    public function storeDepartment(Request $request): void
    {
        $code = trim((string) $request->post('code'));
        $nameEn = trim((string) $request->post('name_en'));
        $nameAr = trim((string) $request->post('name_ar'));

        if ($code === '' || $nameEn === '' || $nameAr === '') {
            Flash::error(__('hr.missing_dept_fields'));
            Response::redirect('/hr');
            return;
        }

        $this->repository->createDepartment($code, $nameEn, $nameAr);
        Flash::success(__('hr.department_created_success'));
        Response::redirect('/hr');
    }

    // ------------------------------------------------ employment contracts
    // REQ-9.4 / REQ-K.1: the employment record behind the teaching record.

    public function contracts(Request $request): void
    {
        $teacherFilter = (int) ($request->query('teacher') ?? 0);
        $all = $this->contracts->all();
        $contracts = $teacherFilter > 0
            ? array_values(array_filter($all, static fn (array $c): bool => (int) $c['teacher_id'] === $teacherFilter))
            : $all;

        $this->view('hr/contracts', [
            'contracts' => $contracts,
            'teachers' => (new TeacherRepository())->all(),
            'types' => EmploymentContractRepository::TYPES,
            'summary' => $this->contracts->summary(),
            'teacherFilter' => $teacherFilter,
        ]);
    }

    public function storeContract(Request $request): void
    {
        try {
            $this->contracts->create(
                (int) ($request->post('teacher_id') ?? 0),
                (string) ($request->post('contract_number') ?? ''),
                (string) ($request->post('contract_type') ?? ''),
                (string) ($request->post('start_date') ?? ''),
                $request->post('end_date'),
                $request->post('job_title'),
                $request->post('signed_on'),
                $request->post('notes'),
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null
            );
            Flash::success(__('hr.contract_created'));
        } catch (RuntimeException $e) {
            $this->contractError($e);
            return;
        }
        Response::redirect('/hr/contracts');
    }

    public function activateContract(Request $request): void
    {
        try {
            $this->contracts->activate(
                (int) $request->paramInt('id'),
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null
            );
            Flash::success(__('hr.contract_activated'));
        } catch (RuntimeException $e) {
            $this->contractError($e);
            return;
        }
        Response::redirect('/hr/contracts');
    }

    public function closeContract(Request $request): void
    {
        try {
            $this->contracts->close(
                (int) $request->paramInt('id'),
                (string) ($request->post('ended_on') ?? ''),
                (string) ($request->post('reason') ?? ''),
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
                (string) ($request->post('mode') ?? 'end') === 'terminate'
            );
            Flash::success(__('hr.contract_closed'));
        } catch (RuntimeException $e) {
            $this->contractError($e);
            return;
        }
        Response::redirect('/hr/contracts');
    }

    private function contractError(RuntimeException $e): void
    {
        $key = 'hr.contract_error.' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('hr.contract_error.generic') : $message);
        Response::redirect('/hr/contracts');
    }
}
