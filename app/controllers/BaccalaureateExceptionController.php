<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Repositories\StudentRepository;
use App\Request;
use App\Response;
use App\Services\BaccalaureateExceptionService;
use RuntimeException;

/**
 * Decision 150/2026, Article 10 -- exceptional absence, illness and the free
 * second opportunity. The case file is the authoritative basis a human
 * decision points at; recording it never rewrites a mark by itself.
 */
final class BaccalaureateExceptionController extends Controller
{
    public function __construct(
        private readonly BaccalaureateExceptionService $service = new BaccalaureateExceptionService(),
        private readonly StudentRepository $students = new StudentRepository(),
    ) {
    }

    /** GET /students/{id}/exceptions */
    public function show(Request $request): void
    {
        $studentId = $request->paramInt('id');
        $yearId = AcademicYearContext::activeYearId();
        if ($studentId === null || $yearId === null) {
            Response::redirect('/students');
            return;
        }
        $student = $this->students->find($studentId);
        if ($student === null) {
            Flash::error(__('students.not_found'));
            Response::redirect('/students');
            return;
        }

        $this->view('students/exceptions', [
            'student' => $student,
            'studentId' => $studentId,
            'summary' => $this->service->summary($studentId, $yearId),
        ]);
    }

    /** POST /students/{id}/exceptions */
    public function store(Request $request): void
    {
        $studentId = $request->paramInt('id');
        $yearId = AcademicYearContext::activeYearId();
        if ($studentId === null || $yearId === null) {
            Response::redirect('/students');
            return;
        }

        try {
            $this->service->record(
                $studentId,
                $yearId,
                (string) ($request->post('case_type') ?? ''),
                (string) ($request->post('from_date') ?? ''),
                (string) ($request->post('to_date') ?? '') === '' ? null : (string) $request->post('to_date'),
                (string) ($request->post('report_reference') ?? ''),
                (string) ($request->post('report_issuer') ?? ''),
                $request->post('second_opportunity') === '1',
                (string) ($request->post('notes') ?? ''),
                isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null
            );
        } catch (RuntimeException $e) {
            $this->fail($studentId, $e);
            return;
        }

        Flash::success(__('article10.recorded'));
        Response::redirect('/students/' . $studentId . '/exceptions');
    }

    /** POST /students/{id}/exceptions/{caseId}/approve */
    public function approve(Request $request): void
    {
        $this->decide($request, 'approve');
    }

    /** POST /students/{id}/exceptions/{caseId}/reject */
    public function reject(Request $request): void
    {
        $this->decide($request, 'reject');
    }

    /** POST /students/{id}/exceptions/{caseId}/second-opportunity */
    public function useSecondOpportunity(Request $request): void
    {
        $studentId = $request->paramInt('id');
        $caseId = $request->paramInt('caseId');
        if ($studentId === null || $caseId === null) {
            Response::redirect('/students');
            return;
        }
        try {
            $this->service->useSecondOpportunity($caseId, (string) ($request->post('used_on') ?? date('Y-m-d')), $this->actor());
        } catch (RuntimeException $e) {
            $this->fail($studentId, $e);
            return;
        }
        Flash::success(__('article10.second_used'));
        Response::redirect('/students/' . $studentId . '/exceptions');
    }

    private function decide(Request $request, string $decision): void
    {
        $studentId = $request->paramInt('id');
        $caseId = $request->paramInt('caseId');
        if ($studentId === null || $caseId === null) {
            Response::redirect('/students');
            return;
        }
        try {
            if ($decision === 'approve') {
                $this->service->approve($caseId, $this->actor());
            } else {
                $this->service->reject($caseId, $this->actor(), (string) ($request->post('reason') ?? ''));
            }
        } catch (RuntimeException $e) {
            $this->fail($studentId, $e);
            return;
        }
        Flash::success(__($decision === 'approve' ? 'article10.approved' : 'article10.rejected'));
        Response::redirect('/students/' . $studentId . '/exceptions');
    }

    private function actor(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    private function fail(int $studentId, RuntimeException $e): void
    {
        $key = 'article10.err_' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('article10.err_generic') : $message);
        Response::redirect('/students/' . $studentId . '/exceptions');
    }
}
