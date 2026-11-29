<?php
/**
 * Library reservations: the hold queue for a title.
 *
 * @var list<array<string,mixed>> $reservations
 * @var list<array<string,mixed>> $books
 * @var list<array<string,mixed>> $students
 * @var list<array<string,mixed>> $teachers
 * @var ?string $activeStatus
 * @var list<string> $statuses
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('library.reservations_title');
$activeNav = 'library';
$pageSubtitle = __('library.reservations_subtitle');
$canManage = hasPermission('library.manage');

ob_start(); ?>
<a href="/library/borrows" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('library.borrows_desk')) ?></span>
</a>
<?php if ($canManage): ?>
  <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#reserveModal">
    <?= icon('plus') ?>
    <span><?= e(__('library.new_reservation')) ?></span>
  </button>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
$tone = ['waiting' => 'warning', 'ready' => 'info', 'fulfilled' => 'success', 'cancelled' => 'secondary'];
?>

<div class="card">
  <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div class="btn-group btn-group-sm" role="group">
      <a href="/library/reservations" class="btn btn-outline-secondary <?= $activeStatus === null ? 'active' : '' ?>"><?= e(__('common.all')) ?></a>
      <?php foreach ($statuses as $status): ?>
        <a href="/library/reservations?status=<?= e($status) ?>" class="btn btn-outline-secondary <?= $activeStatus === $status ? 'active' : '' ?>">
          <?= e(__('library.reservation_status.' . $status)) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="card-body p-0">
    <?php if ($reservations === []): ?>
      <div class="n-empty py-5">
        <div class="n-empty-icon"><?= icon('book-open') ?></div>
        <p class="text-muted small mb-0"><?= e(__('library.no_reservations_yet')) ?></p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th><?= e(__('library.book_title')) ?></th>
              <th><?= e(__('library.borrower')) ?></th>
              <th><?= e(__('library.queue_position')) ?></th>
              <th><?= e(__('library.reserved_at')) ?></th>
              <th><?= e(__('library.status')) ?></th>
              <th class="text-end"><?= e(__('common.action')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($reservations as $r): ?>
              <tr>
                <td class="fw-semibold">
                  <?= e($r['book_title']) ?>
                  <div class="small text-muted"><?= e($r['book_author']) ?></div>
                </td>
                <td>
                  <?php if ($r['borrower_type'] === 'student'): ?>
                    <div><?= e($r['student_name'] ?? '—') ?></div>
                    <span dir="ltr" class="font-monospace small text-muted"><?= e($r['student_code'] ?? '') ?></span>
                  <?php else: ?>
                    <div><?= e($r['teacher_name'] ?? '—') ?></div>
                    <span dir="ltr" class="font-monospace small text-muted"><?= e($r['teacher_code'] ?? '') ?></span>
                  <?php endif; ?>
                </td>
                <td dir="ltr">
                  <?= in_array($r['status'], ['waiting', 'ready'], true) ? (int) $r['queue_position'] : '—' ?>
                </td>
                <td dir="ltr" class="small"><?= e((string) $r['reserved_at']) ?></td>
                <td>
                  <span class="badge text-bg-<?= $tone[$r['status']] ?? 'secondary' ?>">
                    <?= e(__('library.reservation_status.' . $r['status'])) ?>
                  </span>
                  <?php if ($r['status'] === 'ready' && !empty($r['ready_at'])): ?>
                    <div class="small text-muted" dir="ltr"><?= e((string) $r['ready_at']) ?></div>
                  <?php endif; ?>
                </td>
                <td class="text-end">
                  <?php if ($canManage && in_array($r['status'], ['waiting', 'ready'], true)): ?>
                    <?php if ($r['status'] === 'ready'): ?>
                      <form method="post" action="/library/reservations/<?= (int) $r['id'] ?>/fulfil" class="d-inline-flex align-items-end gap-2">
                        <?= CsrfMiddleware::field() ?>
                        <div>
                          <label class="visually-hidden" for="due-<?= (int) $r['id'] ?>"><?= e(__('library.due_date')) ?></label>
                          <input type="date" class="form-control form-control-sm" id="due-<?= (int) $r['id'] ?>" name="due_date" value="<?= date('Y-m-d', strtotime('+14 days')) ?>" required>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary"><?= e(__('library.issue_hold')) ?></button>
                      </form>
                    <?php endif; ?>
                    <form method="post" action="/library/reservations/<?= (int) $r['id'] ?>/cancel" class="d-inline">
                      <?= CsrfMiddleware::field() ?>
                      <button type="submit" class="btn btn-sm btn-outline-secondary"><?= e(__('common.cancel')) ?></button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php if ($canManage): ?>
  <div class="modal fade" id="reserveModal" tabindex="-1" aria-labelledby="reserveModalLabel" aria-hidden="true">
    <div class="modal-dialog">
      <div class="modal-content">
        <form method="post" action="/library/reservations">
          <?= CsrfMiddleware::field() ?>
          <div class="modal-header">
            <h5 class="modal-title" id="reserveModalLabel"><?= e(__('library.new_reservation')) ?></h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(__('common.close')) ?>"></button>
          </div>
          <div class="modal-body">
            <div class="mb-3">
              <label class="form-label" for="res-book"><?= e(__('library.book_title')) ?></label>
              <select class="form-select" id="res-book" name="book_id" required>
                <?php foreach ($books as $bk): ?>
                  <option value="<?= (int) $bk['id'] ?>">
                    <?= e($bk['title']) ?> (<?= (int) $bk['available_copies'] ?>/<?= (int) $bk['total_copies'] ?> <?= e(__('library.available')) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label" for="res-type"><?= e(__('library.borrower_type')) ?></label>
              <select class="form-select" id="res-type" name="borrower_type">
                <option value="student"><?= e(__('library.student')) ?></option>
                <option value="teacher"><?= e(__('library.teacher')) ?></option>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label" for="res-student"><?= e(__('library.select_borrower')) ?></label>
              <select class="form-select" id="res-student" name="student_id">
                <?php foreach ($students as $st): ?>
                  <option value="<?= (int) $st['id'] ?>"><?= e($st['full_name']) ?> (<?= e($st['student_code']) ?>)</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label" for="res-teacher"><?= e(__('library.select_staff_member')) ?></label>
              <select class="form-select" id="res-teacher" name="teacher_id">
                <?php foreach ($teachers as $t): ?>
                  <option value="<?= (int) $t['id'] ?>"><?= e($t['full_name']) ?> (<?= e($t['teacher_code']) ?>)</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="mb-0">
              <label class="form-label" for="res-note"><?= e(__('library.reservation_note')) ?></label>
              <input class="form-control" id="res-note" name="note" maxlength="255">
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-light" data-bs-dismiss="modal"><?= e(__('common.cancel')) ?></button>
            <button type="submit" class="btn btn-primary"><?= e(__('common.save')) ?></button>
          </div>
        </form>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
