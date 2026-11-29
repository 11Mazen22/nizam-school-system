<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Repositories\AttendancePolicyRepository;
use App\Request;
use App\Response;
use App\Services\AttendancePolicyEngine;
use RuntimeException;

/**
 * Attendance requirement configuration and the per-learner explanation
 * (REQ-5.4 / 28.C).
 *
 * Reading needs attendance.view; every change — including approving a rule
 * and authorising a learner override — needs attendance.manage. A rule is
 * advisory until an authenticated approver records the decision.
 */
final class AttendancePolicyController extends Controller
{
    public function __construct(
        private readonly AttendancePolicyRepository $repo = new AttendancePolicyRepository(),
        private readonly AttendancePolicyEngine $engine = new AttendancePolicyEngine(),
    ) {
    }

    public function index(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        $lookupCode = trim((string) ($request->query('student_code') ?? ''));
        $lookupDate = trim((string) ($request->query('date') ?? date('Y-m-d')));

        $lookup = null;
        if ($lookupCode !== '' && $yearId !== null) {
            $student = $this->engine->studentByCode($lookupCode);
            if ($student !== null) {
                $lookup = $this->engine->evaluate((int) $student['id'], $yearId, $lookupDate);
                $lookup['student'] = $student;
            } else {
                Flash::error(__('attendance.policy.error.student_not_found'));
            }
        }

        $summary = null;
        if ($request->query('report') === '1' && $yearId !== null) {
            $summary = $this->engine->summary($yearId, $lookupDate);
        }

        $this->view('attendance/policy', [
            'rules' => $this->engine->rules(),
            'overrides' => $this->engine->overrides(),
            'years' => $this->repo->years(),
            'grades' => $this->repo->grades(),
            'lookup' => $lookup,
            'lookup_code' => $lookupCode,
            'lookup_date' => $lookupDate,
            'summary' => $summary,
            'excused_treatments' => AttendancePolicyEngine::EXCUSED_TREATMENTS,
            'late_treatments' => AttendancePolicyEngine::LATE_TREATMENTS,
            'today' => date('Y-m-d'),
        ]);
    }

    public function storeRule(Request $request): void
    {
        try {
            $this->engine->createRule(
                (string) ($request->post('code') ?? ''),
                (string) ($request->post('name_en') ?? ''),
                (string) ($request->post('name_ar') ?? ''),
                $this->nullableInt($request->post('academic_year_id')),
                $this->nullableInt($request->post('grade_id')),
                (string) ($request->post('track') ?? ''),
                (float) ($request->post('threshold_percent') ?? 0),
                (string) ($request->post('excused_treatment') ?? ''),
                (string) ($request->post('late_treatment') ?? ''),
                (string) ($request->post('effective_from') ?? ''),
                $request->post('effective_to'),
                (string) ($request->post('notes') ?? ''),
                $this->actorId()
            );
            Flash::success(__('attendance.policy.created'));
        } catch (RuntimeException $e) {
            $this->fail($e);
        }
        Response::redirect('/attendance/policy');
    }

    public function approveRule(Request $request): void
    {
        $rule = $this->repo->findRule((int) $request->paramInt('id'));
        if ($rule === null) {
            Flash::error(__('attendance.policy.error.rule_not_found'));
            Response::redirect('/attendance/policy');
            return;
        }

        try {
            $this->engine->approveRule($rule, $this->actorId());
            Flash::success(__('attendance.policy.approved_message'));
        } catch (RuntimeException $e) {
            $this->fail($e);
        }
        Response::redirect('/attendance/policy');
    }

    public function revertRule(Request $request): void
    {
        $rule = $this->repo->findRule((int) $request->paramInt('id'));
        if ($rule === null) {
            Flash::error(__('attendance.policy.error.rule_not_found'));
            Response::redirect('/attendance/policy');
            return;
        }

        try {
            $this->engine->revertRuleToAdvisory($rule, $this->actorId());
            Flash::success(__('attendance.policy.advisory_message'));
        } catch (RuntimeException $e) {
            $this->fail($e);
        }
        Response::redirect('/attendance/policy');
    }

    public function toggleRule(Request $request): void
    {
        $rule = $this->repo->findRule((int) $request->paramInt('id'));
        if ($rule === null) {
            Flash::error(__('attendance.policy.error.rule_not_found'));
            Response::redirect('/attendance/policy');
            return;
        }

        $this->engine->setRuleActive($rule, (int) $rule['is_active'] !== 1, $this->actorId());
        Flash::success(__('attendance.policy.status_changed'));
        Response::redirect('/attendance/policy');
    }

    public function storeOverride(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('attendance.policy.error.year_closed'));
            Response::redirect('/attendance/policy');
            return;
        }

        try {
            $code = trim((string) ($request->post('student_code') ?? ''));
            $student = $this->engine->studentByCode($code);
            if ($student === null) {
                throw new RuntimeException('student_not_found');
            }
            $this->engine->addOverride(
                (int) $student['id'],
                $yearId,
                (float) ($request->post('threshold_percent') ?? 0),
                (string) ($request->post('reason') ?? ''),
                (string) ($request->post('effective_from') ?? ''),
                $request->post('effective_to'),
                $this->actorId()
            );
            Flash::success(__('attendance.policy.override_created'));
        } catch (RuntimeException $e) {
            $this->fail($e);
        }
        Response::redirect('/attendance/policy');
    }

    public function revokeOverride(Request $request): void
    {
        $override = $this->repo->findOverride((int) $request->paramInt('id'));
        if ($override === null) {
            Flash::error(__('attendance.policy.error.override_not_found'));
            Response::redirect('/attendance/policy');
            return;
        }

        try {
            $this->engine->revokeOverride(
                $override,
                (string) ($request->post('reason') ?? ''),
                $this->actorId()
            );
            Flash::success(__('attendance.policy.override_revoked'));
        } catch (RuntimeException $e) {
            $this->fail($e);
        }
        Response::redirect('/attendance/policy');
    }

    private function nullableInt(?string $value): ?int
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $id = (int) $value;

        return $id > 0 ? $id : null;
    }

    private function actorId(): ?int
    {
        $id = (int) ($_SESSION['user_id'] ?? 0);

        return $id > 0 ? $id : null;
    }

    private function fail(RuntimeException $e): void
    {
        $key = 'attendance.policy.error.' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('attendance.policy.error.generic') : $message);
    }
}
