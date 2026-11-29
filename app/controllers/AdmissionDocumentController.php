<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\ErrorHandler;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Request;
use App\Response;
use App\Services\AdmissionDocumentService;
use App\Services\UploadService;
use RuntimeException;

/**
 * Nizam -- the admissions workspace: checklist, stage trail and decision.
 *
 * Separate from AdmissionsController so the pipeline list and application form
 * stay short; this controller is only about working an application once it
 * exists.
 */
final class AdmissionDocumentController extends Controller
{
    public function __construct(
        private readonly AdmissionDocumentService $service = new AdmissionDocumentService(),
        private readonly UploadService $uploads = new UploadService(),
    ) {
    }

    /** POST /admissions/{id}/documents */
    public function receive(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/admissions');
            return;
        }
        $kind = (string) ($request->post('kind', '') ?? '');
        $notes = trim((string) ($request->post('notes', '') ?? '')) ?: null;

        $stored = null;
        $file = $request->file('file');
        if ($file !== null) {
            try {
                $stored = $this->uploads->storeDocument($file, 'admissions_documents');
            } catch (RuntimeException $e) {
                Flash::error($this->uploadMessage($e));
                Response::redirect('/admissions/' . $id . '#documents');
                return;
            }
        }

        try {
            $this->service->receiveDocument($id, $kind, $stored, $this->actorId(), $notes);
        } catch (RuntimeException $e) {
            $this->fail($e, '/admissions/' . $id . '#documents');
            return;
        }

        Flash::success(__('admissions.document_received'));
        Response::redirect('/admissions/' . $id . '#documents');
    }

    /** POST /admissions/{id}/documents/clear */
    public function clear(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/admissions');
            return;
        }
        $kind = (string) ($request->post('kind', '') ?? '');
        try {
            $this->service->unpreceiveDocument($id, $kind);
        } catch (RuntimeException $e) {
            $this->fail($e, '/admissions/' . $id . '#documents');
            return;
        }
        Flash::success(__('admissions.document_outstanding'));
        Response::redirect('/admissions/' . $id . '#documents');
    }

    /** GET /admissions/{id}/documents/{documentId} -- stream the stored scan. */
    public function download(Request $request): void
    {
        $id = $request->paramInt('id');
        $documentId = $request->paramInt('documentId');
        if ($id === null || $documentId === null) {
            ErrorHandler::renderNotFound();
            return;
        }
        $document = $this->service->findDocument($documentId);
        // The document must belong to the application in the URL: otherwise any
        // valid application id would unlock every family's paperwork.
        if ($document === null || (int) $document['application_id'] !== $id || $document['stored_name'] === null) {
            ErrorHandler::renderNotFound();
            return;
        }
        $bytes = UploadService::retrieve((string) $document['stored_name']);
        if ($bytes === null) {
            ErrorHandler::renderNotFound();
            return;
        }
        Response::downloadFile($bytes, (string) $document['original_name'], (string) $document['mime_type']);
    }

    /** POST /admissions/{id}/stage */
    public function stage(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/admissions');
            return;
        }
        $status = (string) ($request->post('status', '') ?? '');
        $note = trim((string) ($request->post('note', '') ?? '')) ?: null;

        try {
            $this->service->moveStage($id, $status, $note, $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/admissions/' . $id);
            return;
        }
        Flash::success(__('admissions.stage_updated'));
        Response::redirect('/admissions/' . $id);
    }

    /** POST /admissions/{id}/decide -- accept, waitlist or reject. */
    public function decide(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/admissions');
            return;
        }
        $decision = (string) ($request->post('decision', '') ?? '');
        $note = trim((string) ($request->post('decision_notes', '') ?? '')) ?: null;

        try {
            $this->service->decide($id, $decision, $note, $this->actorId());
        } catch (RuntimeException $e) {
            $this->fail($e, '/admissions/' . $id);
            return;
        }
        Flash::success(__('admissions.decision_recorded'));
        Response::redirect('/admissions/' . $id);
    }

    /** GET /admissions/waiting -- who has been waiting, and for how long. */
    public function waiting(Request $request): void
    {
        $yearId = AcademicYearContext::activeYearId();
        $this->view('admissions/waiting', [
            'hasActiveYear' => $yearId !== null,
            'report' => $yearId === null ? null : $this->service->waitingReport($yearId),
            'canManage' => hasPermission('admissions.manage'),
        ]);
    }

    private function actorId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    private function fail(RuntimeException $e, string $back): void
    {
        $key = 'admissions.err_' . $e->getMessage();        $message = __($key);
        Flash::error($message === $key ? __('admissions.err_generic') : $message);
        Response::redirect($back);
    }

    private function uploadMessage(RuntimeException $e): string
    {
        $key = 'admissions.err_' . match ($e->getMessage()) {
            'no_file' => 'no_file',
            'upload_error' => 'upload_error',
            'too_large' => 'too_large',
            'invalid_type' => 'invalid_type',
            default => 'attachment',
        };
        $message = __($key);

        return $message === $key ? __('admissions.err_attachment') : $message;
    }
}
