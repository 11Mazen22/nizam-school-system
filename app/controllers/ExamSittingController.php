<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Repositories\ExamRepository;
use App\Repositories\ExamSittingRepository;
use App\Request;
use App\Response;
use App\Services\ExamSittingService;
use RuntimeException;

/**
 * Examination sittings (REQ-5.11): schedule, invite, invigilate, publish,
 * record attendance and close. Reading needs exams.view; every write needs
 * exams.manage.
 */
final class ExamSittingController extends Controller
{
    public function __construct(
        private readonly ExamSittingRepository $repo = new ExamSittingRepository(),
        private readonly ExamSittingService $service = new ExamSittingService(),
        private readonly ExamRepository $exams = new ExamRepository(),
    ) {
    }

    public function index(Request $request): void
    {
        $exam = $this->exams->find((int) $request->paramInt('id'));
        if ($exam === null) {
            Flash::error(__('exams.not_found'));
            Response::redirect('/exams');
            return;
        }

        $sittings = $this->service->forExam((int) $exam['id']);
        $this->view('exams/sittings', [
            'exam' => $exam,
            'sittings' => $sittings,
            'rooms' => $this->service->rooms(),
            'classes' => $this->service->classes((int) $exam['academic_year_id']),
            'types' => ExamSittingService::TYPES,
        ]);
    }

    public function show(Request $request): void
    {
        $sitting = $this->service->find((int) $request->paramInt('id'));
        if ($sitting === null) {
            Flash::error(__('exams.sittings.not_found'));
            Response::redirect('/exams');
            return;
        }

        $this->view('exams/sitting', [
            'sitting' => $sitting,
            'candidates' => $this->service->candidates((int) $sitting['id']),
            'invigilators' => $this->service->invigilators((int) $sitting['id']),
            'users' => $this->service->users(),
            'roles' => ExamSittingService::ROLES,
        ]);
    }

    public function store(Request $request): void
    {
        $examId = (int) $request->paramInt('id');
        try {
            $id = $this->service->create(
                $examId,
                (string) ($request->post('sitting_type') ?? 'regular'),
                (string) ($request->post('scheduled_date') ?? ''),
                (string) ($request->post('start_time') ?? ''),
                (string) ($request->post('end_time') ?? ''),
                $this->nullableInt($request->post('room_id')),
                $this->nullableInt($request->post('subject_id')),
                $this->nullableInt($request->post('class_id')),
                $this->nullableInt($request->post('capacity')),
                (string) ($request->post('notes') ?? ''),
                $this->actorId()
            );
            Flash::success(__('exams.sittings.created'));
            Response::redirect('/exam-sittings/' . $id);
        } catch (RuntimeException $e) {
            $this->fail($e, '/exams/' . $examId . '/sittings');
        }
    }

    public function publish(Request $request): void
    {
        $sitting = $this->load((int) $request->paramInt('id'));
        try {
            $this->service->publish($sitting, $this->actorId());
            Flash::success(__('exams.sittings.published'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/exam-sittings/' . (int) $sitting['id']);
        }
        Response::redirect('/exam-sittings/' . (int) $sitting['id']);
    }

    public function complete(Request $request): void
    {
        $sitting = $this->load((int) $request->paramInt('id'));
        try {
            $this->service->complete($sitting, $this->actorId());
            Flash::success(__('exams.sittings.completed'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/exam-sittings/' . (int) $sitting['id']);
        }
        Response::redirect('/exam-sittings/' . (int) $sitting['id']);
    }

    public function cancel(Request $request): void
    {
        $sitting = $this->load((int) $request->paramInt('id'));
        try {
            $this->service->cancel($sitting, (string) ($request->post('reason') ?? ''), $this->actorId());
            Flash::success(__('exams.sittings.cancelled'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/exam-sittings/' . (int) $sitting['id']);
        }
        Response::redirect('/exam-sittings/' . (int) $sitting['id']);
    }

    public function addCandidate(Request $request): void
    {
        $sitting = $this->load((int) $request->paramInt('id'));
        try {
            $this->service->addCandidate(
                $sitting,
                (string) ($request->post('student_code') ?? ''),
                (string) ($request->post('authorization_reference') ?? ''),
                (string) ($request->post('notes') ?? ''),
                $this->actorId()
            );
            Flash::success(__('exams.sittings.candidate_added'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/exam-sittings/' . (int) $sitting['id']);
        }
        Response::redirect('/exam-sittings/' . (int) $sitting['id']);
    }

    public function markCandidate(Request $request): void
    {
        $sitting = $this->load((int) $request->paramInt('id'));
        $candidate = $this->repo->findCandidate((int) $request->paramInt('candidateId'));
        if ($candidate === null) {
            Flash::error(__('exams.sittings.candidate_not_found'));
            Response::redirect('/exam-sittings/' . (int) $sitting['id']);
            return;
        }

        try {
            $this->service->markCandidate(
                $sitting,
                $candidate,
                (string) ($request->post('status') ?? ''),
                $this->actorId()
            );
            Flash::success(__('exams.sittings.candidate_updated'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/exam-sittings/' . (int) $sitting['id']);
        }
        Response::redirect('/exam-sittings/' . (int) $sitting['id']);
    }

    public function addInvigilator(Request $request): void
    {
        $sitting = $this->load((int) $request->paramInt('id'));
        try {
            $this->service->addInvigilator(
                $sitting,
                (int) ($request->post('user_id') ?? 0),
                (string) ($request->post('role') ?? 'assistant'),
                $this->actorId()
            );
            Flash::success(__('exams.sittings.invigilator_added'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/exam-sittings/' . (int) $sitting['id']);
        }
        Response::redirect('/exam-sittings/' . (int) $sitting['id']);
    }

    public function removeInvigilator(Request $request): void
    {
        $sitting = $this->load((int) $request->paramInt('id'));
        $invigilator = $this->repo->findInvigilator((int) $request->paramInt('invigilatorId'));
        if ($invigilator === null) {
            Flash::error(__('exams.sittings.invigilator_not_found'));
            Response::redirect('/exam-sittings/' . (int) $sitting['id']);
            return;
        }

        try {
            $this->service->removeInvigilator($sitting, $invigilator, $this->actorId());
            Flash::success(__('exams.sittings.invigilator_removed'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/exam-sittings/' . (int) $sitting['id']);
        }
        Response::redirect('/exam-sittings/' . (int) $sitting['id']);
    }

    /** @return array<string,mixed> */
    private function load(int $id): array
    {
        $sitting = $this->service->find($id);
        if ($sitting === null) {
            Flash::error(__('exams.sittings.not_found'));
            Response::redirect('/exams');
            exit;
        }

        return $sitting;
    }

    private function nullableInt(?string $value): ?int
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $int = (int) $value;

        return $int > 0 ? $int : null;
    }

    private function actorId(): ?int
    {
        $id = (int) ($_SESSION['user_id'] ?? 0);

        return $id > 0 ? $id : null;
    }

    private function fail(RuntimeException $e, string $redirect): void
    {
        $key = 'exams.sittings.error.' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('exams.sittings.error.generic') : $message);
        Response::redirect($redirect);
    }
}
