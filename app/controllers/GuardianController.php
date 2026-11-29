<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Request;
use App\Response;
use App\Repositories\GuardianRepository;
use App\Services\GuardianService;
use RuntimeException;

final class GuardianController extends Controller
{
    private GuardianRepository $repository;
    private GuardianService $service;

    public function __construct(?GuardianRepository $repository = null, ?GuardianService $service = null)
    {
        $this->repository = $repository ?? new GuardianRepository();
        $this->service = $service ?? new GuardianService($this->repository);
    }

    public function index(Request $request): void
    {
        $guardians = $this->repository->all();
        $this->view('guardians/index', ['guardians' => $guardians]);
    }

    public function show(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/guardians');
            return;
        }
        $guardian = $this->repository->find($id);
        if ($guardian === null) {
            Flash::error(__('guardians.not_found'));
            Response::redirect('/guardians');
            return;
        }

        $students = $this->repository->getStudentsForGuardian((int) $id);
        $events = [];
        foreach ($students as $student) {
            $events[(int) $student['id']] = $this->repository->events((int) $student['id'], (int) $id);
        }

        $this->view('guardians/show', ['guardian' => $guardian, 'students' => $students, 'events' => $events]);
    }

    public function create(Request $request): void
    {
        $this->view('guardians/create');
    }

    public function store(Request $request): void
    {
        $fullName = trim((string) $request->post('full_name'));
        $phone = trim((string) $request->post('phone'));

        if ($fullName === '' || $phone === '') {
            Flash::error(__('guardians.required_fields_missing'));
            Response::redirect('/guardians/create');
            return;
        }

        $id = $this->repository->create([
            'full_name'         => $fullName,
            'phone'             => $phone,
            'email'             => trim((string) $request->post('email')) ?: null,
            'national_id'       => trim((string) $request->post('national_id')) ?: null,
            'relationship_type' => (string) $request->post('relationship_type', 'father'),
            'occupation'        => trim((string) $request->post('occupation')) ?: null,
            'address'           => trim((string) $request->post('address')) ?: null,
            'notes'             => trim((string) $request->post('notes')) ?: null,
        ]);

        Flash::success(__('guardians.create_success'));
        Response::redirect('/guardians/' . $id);
    }

    public function edit(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/guardians');
            return;
        }
        $guardian = $this->repository->find($id);
        if ($guardian === null) {
            Flash::error(__('guardians.not_found'));
            Response::redirect('/guardians');
            return;
        }

        $this->view('guardians/edit', ['guardian' => $guardian]);
    }

    public function update(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/guardians');
            return;
        }
        $fullName = trim((string) $request->post('full_name'));
        $phone = trim((string) $request->post('phone'));

        if ($fullName === '' || $phone === '') {
            Flash::error(__('guardians.required_fields_missing'));
            Response::redirect('/guardians/' . $id . '/edit');
            return;
        }

        $this->repository->update((int) $id, [
            'full_name'         => $fullName,
            'phone'             => $phone,
            'email'             => trim((string) $request->post('email')) ?: null,
            'national_id'       => trim((string) $request->post('national_id')) ?: null,
            'relationship_type' => (string) $request->post('relationship_type', 'father'),
            'occupation'        => trim((string) $request->post('occupation')) ?: null,
            'address'           => trim((string) $request->post('address')) ?: null,
            'notes'             => trim((string) $request->post('notes')) ?: null,
        ]);

        Flash::success(__('guardians.update_success'));
        Response::redirect('/guardians/' . $id);
    }

    public function linkStudent(Request $request): void
    {
        $studentId = $request->paramInt('id');
        if ($studentId === null) {
            Response::redirect('/students');
            return;
        }
        $guardianId = (int) $request->post('guardian_id');
        $rel = (string) $request->post('relationship', 'father');
        $isPrimary = (bool) $request->post('is_primary', false);
        $isEmergency = (bool) $request->post('is_emergency', true);

        if ($guardianId > 0) {
            $this->repository->linkStudent((int) $studentId, $guardianId, $rel, $isPrimary, $isEmergency);
            Flash::success(__('guardians.link_success'));
        }

        Response::redirect('/students/' . $studentId . '#guardians');
    }

    public function unlinkStudent(Request $request): void
    {
        $studentId = $request->paramInt('id');
        $guardianId = $request->paramInt('gid');
        if ($studentId === null || $guardianId === null) {
            Response::redirect('/students');
            return;
        }

        $link = $this->repository->findLink($studentId, $guardianId);
        if ($link !== null) {
            try {
                $this->service->assertRemovable($link);
            } catch (RuntimeException $e) {
                $this->fail($e, '/students/' . $studentId . '#guardians');
                return;
            }
            $this->repository->unlinkStudent($studentId, $guardianId);
        }

        Flash::success(__('guardians.unlink_success'));
        Response::redirect('/students/' . $studentId . '#guardians');
    }

    /** POST /students/{id}/guardians/{gid}/verify */
    public function verifyRelationship(Request $request): void
    {
        $studentId = $request->paramInt('id');
        $guardianId = $request->paramInt('gid');
        if ($studentId === null || $guardianId === null) {
            Response::redirect('/students');
            return;
        }

        $link = $this->repository->findLink($studentId, $guardianId);
        if ($link === null) {
            Flash::error(__('guardians.link_missing'));
            Response::redirect('/students/' . $studentId . '#guardians');
            return;
        }

        try {
            $this->service->verify($link, $this->actorId(), (string) ($request->post('verification_reference') ?? ''));
            Flash::success(__('guardians.verify_success'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/students/' . $studentId . '#guardians');
            return;
        }

        Response::redirect('/students/' . $studentId . '#guardians');
    }

    /** POST /students/{id}/guardians/{gid}/revoke */
    public function revokeRelationship(Request $request): void
    {
        $studentId = $request->paramInt('id');
        $guardianId = $request->paramInt('gid');
        if ($studentId === null || $guardianId === null) {
            Response::redirect('/students');
            return;
        }

        $link = $this->repository->findLink($studentId, $guardianId);
        if ($link === null) {
            Flash::error(__('guardians.link_missing'));
            Response::redirect('/students/' . $studentId . '#guardians');
            return;
        }

        try {
            $this->service->revoke($link, $this->actorId(), (string) ($request->post('revocation_reason') ?? ''));
            Flash::success(__('guardians.revoke_success'));
        } catch (RuntimeException $e) {
            $this->fail($e, '/students/' . $studentId . '#guardians');
            return;
        }

        Response::redirect('/students/' . $studentId . '#guardians');
    }

    private function actorId(): ?int
    {
        $id = (int) ($_SESSION['user_id'] ?? 0);

        return $id > 0 ? $id : null;
    }

    private function fail(RuntimeException $e, string $redirect): void
    {
        $key = 'guardians.error.' . $e->getMessage();
        $message = __($key);

        Flash::error($message === $key ? __('guardians.error.generic') : $message);
        Response::redirect($redirect);
    }
}
