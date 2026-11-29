<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ReflectionRepository;
use App\Repositories\StudentRepository;
use RuntimeException;

/**
 * Student reflections.
 *
 * The learner writes in their own voice. The rules are deliberately narrow:
 *
 *  - only an account linked to an active student record can write, and the
 *    student is resolved from the session -- never from posted input;
 *  - a reflection needs a real title and a real body;
 *  - sharing is the learner's explicit choice, off by default;
 *  - a saved reflection is immutable, so the record preserves what the
 *    learner actually thought at that time.
 */
final class ReflectionService
{
    public const MAX_BODY = 20000;

    public function __construct(
        private readonly ReflectionRepository $repo = new ReflectionRepository(),
        private readonly StudentRepository $students = new StudentRepository(),
    ) {
    }

    public function resolveStudent(int $userId): ?array
    {
        return $this->students->findForUser($userId);
    }

    /** @return array{id:int,student_id:int} */
    public function write(int $studentId, string $title, string $body, bool $shareWithTutor, ?int $actorId): array
    {
        $student = $this->students->find($studentId);
        if ($student === null || (string) $student['status'] !== 'active') {
            throw new RuntimeException('unknown_student');
        }
        $title = trim($title);
        $body = trim($body);
        if (mb_strlen($title) < 3) {
            throw new RuntimeException('title_required');
        }
        if (mb_strlen($title) > 190) {
            throw new RuntimeException('field_too_long');
        }
        if (mb_strlen($body) < 10) {
            throw new RuntimeException('body_required');
        }
        if (mb_strlen($body) > self::MAX_BODY) {
            throw new RuntimeException('field_too_long');
        }

        $yearId = null;
        try {
            $yearId = \App\Middleware\AcademicYearContext::activeYearId();
        } catch (\Throwable) {
            $yearId = null;
        }

        $id = $this->repo->create([
            'student_id' => $studentId,
            'academic_year_id' => $yearId,
            'title' => $title,
            'body' => $body,
            'share_with_tutor' => $shareWithTutor ? 1 : 0,
            'created_by' => $actorId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        ActivityLogger::log('reflection.written', 'student_reflection', $id, 'Student reflection written', [
            'student_id' => $studentId,
            'shared' => $shareWithTutor,
        ]);

        return ['id' => $id, 'student_id' => $studentId];
    }
}
