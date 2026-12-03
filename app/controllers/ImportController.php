<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Database;
use App\Flash;
use App\Middleware\AcademicYearContext;
use App\Request;
use App\Repositories\ClassRepository;
use App\Repositories\GuardianRepository;
use App\Repositories\StudentRepository;
use App\Services\ImportService;
use App\Services\GradeService;
use App\Services\ClassService;
use App\Services\SubjectService;
use App\Services\TeacherService;
use App\Services\StudentService;
use App\Services\UserService;
use RuntimeException;
use Throwable;

final class ImportController extends Controller
{
    private const PREVIEW_SESSION_KEY = 'import_preview';
    private function getEntityConfig(?string $entity): ?array
    {
        return match ($entity) {
            "grades" => [
                "headers" => ["Name (English)", "Name (Arabic)", "Sort Order"],
                "process" => function (array $row) {
                    $nameEn = trim((string) ($row["Name (English)"] ?? ""));
                    $nameAr = trim((string) ($row["Name (Arabic)"] ?? ""));
                    $sortOrder = (int) ($row["Sort Order"] ?? 0);
                    if ($nameEn === "" || $nameAr === "") throw new RuntimeException("Missing data");
                    (new GradeService())->create($nameEn, $nameAr, $sortOrder);
                },
                "permission" => "grades.manage",
                "redirect" => "/grades"
            ],
            "classes" => [
                "headers" => ["Grade ID", "Name", "Capacity Override"],
                "process" => function (array $row) {
                    $yearId = AcademicYearContext::activeYearId();
                    if (!$yearId) throw new RuntimeException("No active year");
                    $gradeId = (int) ($row["Grade ID"] ?? 0);
                    $name = trim((string) ($row["Name"] ?? ""));
                    $capacity = trim((string) ($row["Capacity Override"] ?? "")) !== "" ? (int) $row["Capacity Override"] : null;
                    if ($gradeId <= 0 || $name === "") throw new RuntimeException("Missing data");
                    (new ClassService())->create($gradeId, $yearId, $name, $capacity);
                },
                "permission" => "classes.manage",
                "redirect" => "/classes"
            ],
            "subjects" => [
                "headers" => ["Code", "Name (English)", "Name (Arabic)"],
                "process" => function (array $row) {
                    $code = trim((string) ($row["Code"] ?? ""));
                    $nameEn = trim((string) ($row["Name (English)"] ?? ""));
                    $nameAr = trim((string) ($row["Name (Arabic)"] ?? ""));
                    if ($nameEn === "" || $nameAr === "" || $code === "") throw new RuntimeException("Missing data");
                    (new SubjectService())->create($code, $nameEn, $nameAr);
                },
                "permission" => "subjects.manage",
                "redirect" => "/subjects"
            ],
            "teachers" => [
                "headers" => ["Full Name", "Email", "Phone"],
                "process" => function (array $row) {
                    $fullName = trim((string) ($row["Full Name"] ?? ""));
                    $email = trim((string) ($row["Email"] ?? "")) ?: null;
                    $phone = trim((string) ($row["Phone"] ?? "")) ?: null;
                    if ($fullName === "") throw new RuntimeException("Missing data");
                    (new TeacherService())->create($fullName, $phone, $email);
                },
                "permission" => "teachers.create",
                "redirect" => "/teachers"
            ],
            "students" => [
                "headers" => ["Full Name", "Gender (M/F)", "Date of Birth (YYYY-MM-DD)", "Religion", "Grade ID", "Class Name"],
                "process" => function (array $row) {
                    $fullName = trim((string) ($row["Full Name"] ?? ""));
                    $gender = strtolower(trim((string) ($row["Gender (M/F)"] ?? "")));
                    $dob = trim((string) ($row["Date of Birth (YYYY-MM-DD)"] ?? ""));
                    $religion = strtolower(trim((string) ($row["Religion"] ?? "")));
                    $gradeId = (int) ($row["Grade ID"] ?? 0);
                    $className = trim((string) ($row["Class Name"] ?? ""));
                    if ($fullName === "" || !in_array($gender, ['m', 'f'], true)
                        || !in_array($religion, ['muslim', 'christian', 'other'], true)
                        || $dob === "" || $gradeId <= 0) throw new RuntimeException("Missing data");
                    $yearId = AcademicYearContext::activeYearId();
                    if ($yearId === null) throw new RuntimeException("No active year");
                    $classId = null;
                    if ($className !== '') {
                        $class = (new ClassRepository())->findByName($gradeId, $yearId, $className);
                        if ($class === null || (int) $class['is_active'] !== 1) throw new RuntimeException("Unknown class");
                        $classId = (int) $class['id'];
                    }
                    
                    (new StudentService())->create(
                        $fullName, $gender, $dob, $religion,
                        null, null, null, null,
                        $gradeId, $classId
                    );
                },
                "permission" => "students.create",
                "redirect" => "/students"
            ],
            "guardians" => [
                "headers" => ["Student Code", "Guardian Name", "Phone", "Relationship", "Email"],
                "process" => function (array $row) {
                    $studentCode = trim((string) ($row["Student Code"] ?? ""));
                    $name = trim((string) ($row["Guardian Name"] ?? ""));
                    $phone = trim((string) ($row["Phone"] ?? ""));
                    $relationship = strtolower(trim((string) ($row["Relationship"] ?? ""))) ?: "father";
                    $email = trim((string) ($row["Email"] ?? "")) ?: null;
                    if ($studentCode === "" || $name === "" || $phone === "") throw new RuntimeException("Missing data");
                    if (!in_array($relationship, ["father", "mother", "guardian", "sponsor", "other"], true)) {
                        throw new RuntimeException("Unknown relationship");
                    }
                    $student = (new StudentRepository())->findActiveByCode($studentCode);
                    if ($student === null) throw new RuntimeException("Unknown student code");

                    $guardians = new GuardianRepository();
                    $guardian = $guardians->findByPhone($phone);
                    $guardianId = $guardian !== null
                        ? (int) $guardian["id"]
                        : $guardians->create([
                            "full_name" => $name,
                            "phone" => $phone,
                            "email" => $email,
                            "relationship_type" => $relationship,
                        ]);
                    $guardians->linkStudent((int) $student["id"], $guardianId, $relationship);
                },
                "permission" => "guardians.manage",
                "redirect" => "/guardians"
            ],
            "users" => [
                "headers" => ["Person Type", "Person ID", "Role", "Username"],
                "process" => function (array $row) {
                    $personType = strtolower(trim((string) ($row["Person Type"] ?? "")));
                    $personId = (int) ($row["Person ID"] ?? 0);
                    $role = trim((string) ($row["Role"] ?? ""));
                    $username = trim((string) ($row["Username"] ?? ""));
                    if (!in_array($personType, ['teacher', 'student', 'guardian'], true) || $personId <= 0 || $role === '') {
                        throw new RuntimeException("Missing data");
                    }
                    (new \App\Services\AccountProvisioningService())->provision(
                        $personType,
                        $personId,
                        $role,
                        $username !== '' ? $username : null,
                        null,
                        (int) ($_SESSION['user_id'] ?? 0),
                        false
                    );
                },
                "permission" => "users.manage",
                "redirect" => "/users"
            ],
            "assignments" => [
                "headers" => ["Teacher ID", "Subject ID", "Class ID", "Weekly Periods"],
                "process" => function (array $row) {
                    $yearId = AcademicYearContext::activeYearId();
                    if (!$yearId) throw new RuntimeException("No active year");
                    $teacherId = (int) ($row["Teacher ID"] ?? 0);
                    $subjectId = (int) ($row["Subject ID"] ?? 0);
                    $classId = (int) ($row["Class ID"] ?? 0);
                    $periods = (int) ($row["Weekly Periods"] ?? 0);
                    if ($teacherId <= 0 || $subjectId <= 0 || $classId <= 0 || $periods <= 0) throw new RuntimeException("Missing data");
                    (new \App\Services\AssignmentService())->create($teacherId, $subjectId, $classId, $yearId, $periods);
                },
                "permission" => "assignments.manage",
                "redirect" => "/assignments"
            ],
            default => null
        };
    }

    /**
     * REQ-26.2 -- the dry run. Parses the uploaded file and executes every
     * row through exactly the same processor the commit uses, inside a
     * transaction that is always rolled back. The administrator sees which
     * rows would be created, which are duplicates and which are refused,
     * with the module's own refusal message -- before anything is stored.
     */
    public function preview(Request $request): void
    {
        $entity = $request->paramString('entity');
        $config = $this->getEntityConfig($entity);
        if (!$config) {
            $this->redirect('/');
            return;
        }
        if (!in_array($config['permission'], $_SESSION['permissions'] ?? [], true)) {
            \App\ErrorHandler::renderNotFound();
            return;
        }
        if (!isset($_FILES['import_file']) || $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
            Flash::set('danger', __('import.no_file'));
            $this->redirect($config['redirect']);
            return;
        }

        $fileName = (string) ($_FILES['import_file']['name'] ?? '');
        try {
            $rows = (new ImportService())->parseFile($_FILES['import_file']['tmp_name'], $config['headers']);
        } catch (Throwable $e) {
            Flash::set('danger', __('import.invalid_format'));
            $this->redirect($config['redirect']);
            return;
        }
        if ($rows === []) {
            Flash::set('warning', __('import.no_data'));
            $this->redirect($config['redirect']);
            return;
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $outcome = $this->runRows($rows, $config['process']);
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }

        $token = bin2hex(random_bytes(12));
        $_SESSION[self::PREVIEW_SESSION_KEY][$token] = [
            'entity' => $entity,
            'user_id' => (int) ($_SESSION['user_id'] ?? 0),
            'created_at' => time(),
            'rows' => $rows,
        ];
        // A long-lived session must not accumulate indefinitely.
        foreach ($_SESSION[self::PREVIEW_SESSION_KEY] as $key => $staged) {
            if (time() - (int) ($staged['created_at'] ?? 0) > 3600) {
                unset($_SESSION[self::PREVIEW_SESSION_KEY][$key]);
            }
        }

        $this->view('import/preview', [
            'entity' => $entity,
            'fileName' => $fileName,
            'rowCount' => count($rows),
            'wouldCreate' => $outcome['success'],
            'failures' => $outcome['errors'],
            'duplicates' => $outcome['duplicates'],
            'rows' => $rows,
            'statuses' => $outcome['statuses'],
            'token' => $token,
            'redirect' => $config['redirect'],
        ]);
    }

    /** REQ-26.2 -- commit the reviewed dry run; still atomic. */
    public function commit(Request $request): void
    {
        $entity = $request->paramString('entity');
        $config = $this->getEntityConfig($entity);
        if (!$config) {
            $this->redirect('/');
            return;
        }
        if (!in_array($config['permission'], $_SESSION['permissions'] ?? [], true)) {
            \App\ErrorHandler::renderNotFound();
            return;
        }

        $token = (string) ($request->post('token') ?? '');
        $staged = $_SESSION[self::PREVIEW_SESSION_KEY][$token] ?? null;
        if (!is_array($staged)
            || (string) ($staged['entity'] ?? '') !== $entity
            || (int) ($staged['user_id'] ?? 0) !== (int) ($_SESSION['user_id'] ?? 0)
            || time() - (int) ($staged['created_at'] ?? 0) > 3600) {
            Flash::set('danger', __('import.preview_expired'));
            $this->redirect($config['redirect']);
            return;
        }
        unset($_SESSION[self::PREVIEW_SESSION_KEY][$token]);

        $rows = is_array($staged['rows'] ?? null) ? $staged['rows'] : [];
        if ($rows === []) {
            Flash::set('warning', __('import.no_data'));
            $this->redirect($config['redirect']);
            return;
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $outcome = $this->runRows($rows, $config['process']);
            if ($outcome['errors'] !== []) {
                $pdo->rollBack();
                Flash::set('danger', __('import.failed'));
            } else {
                $pdo->commit();
                Flash::set('success', strtr(__('app.import_success'), [
                    '{success}' => $outcome['success'],
                    '{errors}' => 0,
                ]));
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Flash::set('danger', __('import.error'));
            error_log("Import process error for {$entity}: " . $e->getMessage());
        }

        $this->redirect($config['redirect']);
    }

    /**
     * One row runner shared by the dry run and the commit.
     *
     * The per-row status list is what the dry-run screen renders, so the
     * administrator reviews the actual rows rather than only their tallies.
     *
     * @param list<array<string,string>> $rows
     * @return array{
     *   success:int,
     *   errors:list<array{row:int,message:string}>,
     *   duplicates:list<int>,
     *   statuses:list<array{row:int,status:string,message:string}>
     * }
     */
    private function runRows(array $rows, callable $process): array
    {
        $success = 0;
        $errors = [];
        $duplicates = [];
        $statuses = [];
        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2; // header is row 1 in the source file
            try {
                $process($row);
                $success++;
                $statuses[] = ['row' => $rowNumber, 'status' => 'create', 'message' => ''];
            } catch (Throwable $e) {
                $message = trim($e->getMessage()) !== '' ? $e->getMessage() : 'rejected';
                $isDuplicate = preg_match('/duplicat|exists|already/i', $message) === 1;
                $errors[] = ['row' => $rowNumber, 'message' => $message];
                if ($isDuplicate) {
                    $duplicates[] = $rowNumber;
                }
                $statuses[] = [
                    'row' => $rowNumber,
                    'status' => $isDuplicate ? 'duplicate' : 'refused',
                    'message' => $message,
                ];
            }
        }

        return [
            'success' => $success,
            'errors' => $errors,
            'duplicates' => $duplicates,
            'statuses' => $statuses,
        ];
    }

    public function template(Request $request): void
    {
        $entity = $request->paramString("entity");
        $config = $this->getEntityConfig($entity);
        if (!$config) {
            $this->redirect("/");
            return;
        }

        // Permission check
        if (!in_array($config["permission"], $_SESSION["permissions"] ?? [], true)) {
            \App\ErrorHandler::renderNotFound();
            return;
        }

        $referenceRows = [];
        $dataRows = [];
        if ($entity === 'guardians') {
            $yearId = AcademicYearContext::activeYearId();
            if ($yearId !== null) {
                foreach ((new StudentRepository())->allActiveWithClass($yearId) as $student) {
                    // The code is the only required value: the school fills the
                    // guardian columns beside each student and re-imports.
                    $dataRows[] = [(string) $student['student_code'], '', '', '', ''];
                }
            }
        }
        if ($entity === 'students') {
            $yearId = AcademicYearContext::activeYearId();
            if ($yearId !== null) {
                foreach ((new ClassRepository())->allForYear($yearId) as $class) {
                    if ((int) $class['is_active'] === 1) {
                        $referenceRows[] = [
                            'Grade ID' => $class['grade_id'],
                            'Class Name' => $class['name'],
                            'Grade' => currentLocale() === 'ar' ? $class['grade_name_ar'] : $class['grade_name_en'],
                        ];
                    }
                }
            }
        }

        (new ImportService())->generateTemplate($config["headers"], $entity . "_template", currentLocale(), $referenceRows, $dataRows);
    }

    public function import(Request $request): void
    {
        $entity = $request->paramString("entity");
        $config = $this->getEntityConfig($entity);
        if (!$config) {
            $this->redirect("/");
            return;
        }

        if (!in_array($config["permission"], $_SESSION["permissions"] ?? [], true)) {
            \App\ErrorHandler::renderNotFound();
            return;
        }

        if (!isset($_FILES["import_file"]) || $_FILES["import_file"]["error"] !== UPLOAD_ERR_OK) {
            Flash::set("danger", __("import.no_file"));
            $this->redirect($config["redirect"]);
            return;
        }

        try {
            $rows = (new ImportService())->parseFile($_FILES["import_file"]["tmp_name"], $config["headers"]);
        } catch (Throwable $e) {
            Flash::set("danger", __("import.invalid_format"));
            $this->redirect($config["redirect"]);
            return;
        }

        if (empty($rows)) {
            Flash::set("warning", __("import.no_data"));
            $this->redirect($config["redirect"]);
            return;
        }

        $success = 0;
        $errors = 0;
        $process = $config["process"];

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            foreach ($rows as $row) {
                try {
                    $process($row);
                    $success++;
                } catch (Throwable $e) {
                    $errors++;
                    // Log the specific error for debugging
                    error_log("Import row error for {$entity}: " . $e->getMessage());
                }
            }

            // Imports are atomic: showing a partly-successful upload is not
            // acceptable when later rows can invalidate the batch's intended
            // relationships. Keep individual errors in the server log, but
            // commit only a completely valid source file.
            if ($errors > 0) {
                $pdo->rollBack();
                Flash::set("danger", __("import.failed"));
            } else {
                $pdo->commit();
                Flash::set("success", strtr(__("app.import_success"), ["{success}" => $success, "{errors}" => $errors]));
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // Catch any unexpected errors during the import process
            Flash::set("danger", __("import.error"));
            error_log("Import process error for {$entity}: " . $e->getMessage());
        }

        $this->redirect($config["redirect"]);
    }
}
