<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Database;
use App\ErrorHandler;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Request;
use App\Response;
use App\Services\HomeworkService;
use App\Services\UploadService;
use RuntimeException;

/**
 * Nizam -- homework.
 *
 * Lifecycle: draft -> published -> closed. A draft belongs to the teacher
 * alone; publishing makes it the class's work; closing stops further review
 * but keeps every recorded outcome. Recording is separate from marking so a
 * homework never quietly becomes a subject grade.
 *
 * Every route is permission-gated (homework.view / homework.manage), every
 * write is validated by the service, and every change is audited there.
 */
final class HomeworkController extends Controller
{
    private HomeworkService $homework;

    public function __construct(?HomeworkService $homework = null)
    {
        $this->homework = $homework ?? new HomeworkService();
    }

    public function index(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        $classId = (int) ($request->query('class_id') ?? 0) ?: null;
        $subjectId = (int) ($request->query('subject_id') ?? 0) ?: null;
        $status = (string) ($request->query('status') ?? '');
        if (!in_array($status, HomeworkService::FILTER_STATUSES, true)) {
            $status = '';
        }

        $records = $yearId === null ? [] : $this->homework->listForYear($yearId, $classId, $subjectId, $status ?: null);

        $counts = ['draft' => 0, 'published' => 0, 'closed' => 0];
        foreach ($records as $record) {
            $key = (string) $record['status'];
            if (isset($counts[$key])) {
                $counts[$key]++;
            }
        }

        $this->view('homework/index', [
            'records' => $records,
            'hasActiveYear' => $yearId !== null,
            'classes' => $yearId === null ? [] : $this->homework->classesForYear($yearId),
            'subjects' => $this->homework->subjects(),
            'activeClass' => $classId,
            'activeSubject' => $subjectId,
            'activeStatus' => $status,
            'counts' => $counts,
            'attention' => $yearId === null ? [] : $this->homework->attention($yearId),
            'workload' => $yearId === null ? [] : $this->homework->workloadConcerns($yearId),
            'workloadWeeks' => 6,
        ]);
    }

    public function create(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('homework.err_no_year'));
            Response::redirect('/homework');
            return;
        }

        $this->view('homework/form', [
            'classes' => $this->homework->classesForYear($yearId),
            'subjects' => $this->homework->subjects(),
            'terms' => $this->terms($yearId),
            'types' => HomeworkService::TYPES,
            'preselectClass' => (int) ($request->query('class_id') ?? 0),
        ]);
    }

    public function store(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        if ($yearId === null) {
            Flash::error(__('homework.err_no_year'));
            Response::redirect('/homework');
            return;
        }

        try {
            $id = $this->homework->create($yearId, [
                'class_id' => $request->post('class_id'),
                'subject_id' => $request->post('subject_id'),
                'term_id' => $request->post('term_id'),
                'title' => $request->post('title'),
                'homework_type' => $request->post('homework_type', 'written'),
                'assigned_on' => $request->post('assigned_on'),
                'due_on' => $request->post('due_on'),
                'max_score' => $request->post('max_score'),
                'learning_outcomes' => $request->post('learning_outcomes'),
                'instructions' => $request->post('instructions'),
            ], $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/homework/create');
            return;
        }

        Flash::success(__('homework.created'));
        Response::redirect('/homework/' . $id);
    }

    public function show(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/homework');
            return;
        }

        try {
            $sheet = $this->homework->sheet($id);
        } catch (RuntimeException) {
            Flash::error(__('homework.err_not_found'));
            Response::redirect('/homework');
            return;
        }

        $this->view('homework/show', $sheet + ['canManage' => hasPermission('homework.manage')]);
    }

    public function publish(Request $request): void
    {
        $this->transition($request, 'publish', 'homework.published');
    }

    public function close(Request $request): void
    {
        $this->transition($request, 'close', 'homework.closed');
    }

    public function review(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/homework');
            return;
        }

        try {
            $this->homework->saveReview(
                $id,
                $request->postMap('status'),
                $request->postMap('score'),
                $request->postMap('feedback')
            );
        } catch (RuntimeException $e) {
            if ($e->getMessage() === HomeworkService::ERR_NOT_FOUND) {
                Flash::error(__('homework.err_not_found'));
                Response::redirect('/homework');
                return;
            }
            $this->fail($e, '/homework/' . $id);
            return;
        }

        Flash::success(__('homework.review_saved'));
        Response::redirect('/homework/' . $id);
    }

    /** Store one evidence file for a homework, optionally for one student. */
    public function upload(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/homework');
            return;
        }

        $file = $request->file('file');
        if ($file === null) {
            Flash::error(__('homework.err_attachment'));
            Response::redirect('/homework/' . $id . '#evidence');
            return;
        }

        $studentId = (int) ($request->post('student_id') ?? 0) ?: null;
        $note = $request->post('note');

        try {
            $stored = (new UploadService())->storeDocument($file, 'homework_evidence');
            $added = $this->homework->attach($id, $stored, $studentId, $note, $this->actorId());
        } catch (RuntimeException $e) {
            if ($e->getMessage() === HomeworkService::ERR_NOT_FOUND) {
                Flash::error(__('homework.err_not_found'));
                Response::redirect('/homework');
                return;
            }
            if ($e->getMessage() === HomeworkService::ERR_STUDENT) {
                Flash::error(__('homework.err_attachment_student'));
                Response::redirect('/homework/' . $id . '#evidence');
                return;
            }
            Flash::error($this->attachmentMessage($e));
            Response::redirect('/homework/' . $id . '#evidence');
            return;
        }

        Flash::success($added ? __('homework.attachment_uploaded') : __('homework.attachment_already'));
        Response::redirect('/homework/' . $id . '#evidence');
    }

    /** Stream one stored evidence file. Permission is checked before any byte is sent. */
    public function download(Request $request): void
    {
        $id = $request->paramInt('id');
        $attachmentId = $request->paramInt('attachmentId');
        if ($id === null || $attachmentId === null) {
            ErrorHandler::renderNotFound();
            return;
        }

        $attachment = $this->homework->findAttachment($attachmentId);
        if ($attachment === null || (int) $attachment['assignment_id'] !== $id) {
            ErrorHandler::renderNotFound();
            return;
        }

        $bytes = UploadService::retrieve((string) $attachment['stored_name']);
        if ($bytes === null) {
            ErrorHandler::renderNotFound();
            return;
        }

        Response::downloadFile($bytes, (string) $attachment['original_name'], (string) $attachment['mime_type']);
    }

    /** Remove one evidence file. The row goes; the audit entry stays. */
    public function removeAttachment(Request $request): void
    {
        $id = $request->paramInt('id');
        $attachmentId = $request->paramInt('attachmentId');
        if ($id === null || $attachmentId === null) {
            Response::redirect('/homework');
            return;
        }

        $attachment = $this->homework->findAttachment($attachmentId);
        if ($attachment === null || (int) $attachment['assignment_id'] !== $id) {
            Flash::error(__('homework.err_attachment'));
            Response::redirect('/homework/' . $id . '#evidence');
            return;
        }

        $this->homework->removeAttachment($attachmentId, $this->actorId());
        Flash::success(__('homework.attachment_removed'));
        Response::redirect('/homework/' . $id . '#evidence');
    }

    private function attachmentMessage(RuntimeException $e): string
    {
        $key = match ($e->getMessage()) {
            'too_large' => 'homework.err_attachment_size',
            'invalid_type' => 'homework.err_attachment_type',
            'no_file', 'upload_error', 'write_failed' => 'homework.err_attachment',
            default => 'homework.err_attachment',
        };

        return __($key);
    }

    private function transition(Request $request, string $method, string $messageKey): void    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/homework');
            return;
        }

        try {
            $this->homework->{$method}($id);
        } catch (RuntimeException $e) {
            if ($e->getMessage() === HomeworkService::ERR_NOT_FOUND) {
                Flash::error(__('homework.err_not_found'));
                Response::redirect('/homework');
                return;
            }
            $this->fail($e, '/homework/' . $id);
            return;
        }

        Flash::success(__($messageKey));
        Response::redirect('/homework/' . $id);
    }

    /** @return list<array<string,mixed>> */
    private function terms(int $yearId): array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, name_en, name_ar FROM academic_terms WHERE academic_year_id = :year ORDER BY id ASC'
        );
        $stmt->execute(['year' => $yearId]);

        return $stmt->fetchAll() ?: [];
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    private function fail(RuntimeException $e, string $back): void
    {
        $key = 'homework.err_' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('homework.err_generic') : $message);
        Response::redirect($back);
    }
}
