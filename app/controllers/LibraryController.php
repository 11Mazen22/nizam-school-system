<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controller;
use App\Flash;
use App\Request;
use App\Response;
use App\Repositories\LibraryRepository;
use App\Repositories\StudentRepository;
use App\Repositories\TeacherRepository;
use App\Services\LibraryService;

final class LibraryController extends Controller
{
    private LibraryRepository $repository;

    public function __construct(?LibraryRepository $repository = null)
    {
        $this->repository = $repository ?? new LibraryRepository();
    }

    public function index(Request $request): void
    {
        $books = $this->repository->allBooks();
        $this->view('library/index', ['books' => $books]);
    }

    public function create(Request $request): void
    {
        $this->view('library/create');
    }

    public function store(Request $request): void
    {
        $title = trim((string) $request->post('title'));
        $author = trim((string) $request->post('author'));

        if ($title === '' || $author === '') {
            Flash::error(__('library.missing_fields'));
            Response::redirect('/library/create');
            return;
        }

        $id = $this->repository->createBook([
            'isbn'           => trim((string) $request->post('isbn')) ?: null,
            'title'          => $title,
            'author'         => $author,
            'category'       => trim((string) $request->post('category')) ?: 'General',
            'total_copies'   => (int) $request->post('total_copies', 1),
            'shelf_location' => trim((string) $request->post('shelf_location')) ?: null,
        ]);

        Flash::success(__('library.created_success'));
        Response::redirect('/library');
    }

    public function borrows(Request $request): void
    {
        $status = $request->query('status');
        $borrows = $this->repository->allBorrows($status ? (string) $status : null);
        $books = $this->repository->allBooks();
        $students = (new StudentRepository())->all();
        $teachers = (new TeacherRepository())->all();

        $this->view('library/borrows', [
            'borrows'      => $borrows,
            'books'        => $books,
            'students'     => $students,
            'teachers'     => $teachers,
            'activeStatus' => $status,
        ]);
    }

    public function borrow(Request $request): void
    {
        $bookId = (int) $request->post('book_id');
        $borrowerType = (string) $request->post('borrower_type', 'student');
        $studentId = $request->post('student_id') ? (int) $request->post('student_id') : null;
        $teacherId = $request->post('teacher_id') ? (int) $request->post('teacher_id') : null;
        $dueDate = (string) $request->post('due_date', date('Y-m-d', strtotime('+14 days')));

        if ($bookId <= 0) {
            Flash::error(__('library.missing_book'));
            Response::redirect('/library/borrows');
            return;
        }

        try {
            $this->repository->recordBorrow($bookId, $borrowerType, $studentId, $teacherId, $dueDate);
            Flash::success(__('library.borrow_recorded'));
        } catch (\RuntimeException $e) {
            $key = 'library.' . $e->getMessage();
            $message = __($key);
            Flash::error($message === $key ? __('library.missing_fields') : $message);
        }
        Response::redirect('/library/borrows');
    }

    public function returnBook(Request $request): void
    {
        $id = $request->paramInt('id');
        if ($id === null) {
            Response::redirect('/library/borrows');
            return;
        }
        try {
            $this->repository->recordReturn($id);
            Flash::success(__('library.return_recorded'));
        } catch (\RuntimeException $e) {
            $key = 'library.' . $e->getMessage();
            $message = __($key);
            Flash::error($message === $key ? __('library.missing_book') : $message);
        }
        Response::redirect('/library/borrows');
    }

    // ------------------------------------------------------------ reservations

    public function reservations(Request $request): void
    {
        $status = $request->query('status');
        $status = in_array($status, ['waiting', 'ready', 'fulfilled', 'cancelled'], true) ? (string) $status : null;

        $this->view('library/reservations', [
            'reservations' => $this->repository->allReservations($status),
            'books' => $this->repository->allBooks(),
            'students' => (new StudentRepository())->all(),
            'teachers' => (new TeacherRepository())->all(),
            'activeStatus' => $status,
            'statuses' => ['waiting', 'ready', 'fulfilled', 'cancelled'],
        ]);
    }

    public function reserve(Request $request): void
    {
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        $borrowerType = (string) ($request->post('borrower_type') ?? 'student');
        $borrowerId = $borrowerType === 'teacher'
            ? (int) ($request->post('teacher_id') ?? 0)
            : (int) ($request->post('student_id') ?? 0);

        try {
            (new LibraryService($this->repository))->reserve(
                (int) ($request->post('book_id') ?? 0),
                $borrowerType,
                $borrowerId,
                $request->post('note') === null ? null : (string) $request->post('note'),
                $actorId > 0 ? $actorId : null
            );
            Flash::success(__('library.reservation_created'));
        } catch (\RuntimeException $e) {
            $this->reservationError($e);
        }
        Response::redirect('/library/reservations');
    }

    public function cancelReservation(Request $request): void
    {
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        try {
            (new LibraryService($this->repository))->cancel(
                (int) $request->paramInt('id'),
                $actorId > 0 ? $actorId : null
            );
            Flash::success(__('library.reservation_cancelled'));
        } catch (\RuntimeException $e) {
            $this->reservationError($e);
        }
        Response::redirect('/library/reservations');
    }

    public function fulfilReservation(Request $request): void
    {
        $actorId = (int) ($_SESSION['user_id'] ?? 0);
        try {
            (new LibraryService($this->repository))->fulfil(
                (int) $request->paramInt('id'),
                (string) ($request->post('due_date') ?? ''),
                $actorId > 0 ? $actorId : null
            );
            Flash::success(__('library.reservation_fulfilled'));
        } catch (\RuntimeException $e) {
            $this->reservationError($e);
        }
        Response::redirect('/library/reservations');
    }

    private function reservationError(\RuntimeException $e): void
    {
        $key = 'library.reservation_error.' . $e->getMessage();
        $message = __($key);
        Flash::error($message === $key ? __('library.missing_fields') : $message);
    }
}
