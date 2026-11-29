<?php
/**
 * One examination sitting: publish, candidates, attendance, invigilators.
 *
 * @var array<string,mixed> $sitting
 * @var list<array<string,mixed>> $candidates
 * @var list<array<string,mixed>> $invigilators
 * @var list<array<string,mixed>> $users
 * @var list<string> $roles
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('exams.sittings.sitting_details');
$activeNav = 'exams';
$pageSubtitle = currentLocale() === 'ar' ? (string) $sitting['exam_ar'] : (string) $sitting['exam_en'];
$canManage = hasPermission('exams.manage');
$statusTone = ['planned' => 'warning', 'open' => 'success', 'completed' => 'secondary', 'cancelled' => 'secondary'];
$candidateTone = ['invited' => 'warning', 'confirmed' => 'info', 'attended' => 'success', 'absent' => 'danger', 'cancelled' => 'secondary'];
$editable = $canManage && in_array((string) $sitting['status'], ['planned', 'open'], true);
ob_start(); ?>
<a href="/exams/<?= (int) $sitting['exam_id'] ?>/sittings" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('exams.sittings.title')) ?></span>
</a>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="card mb-4">
  <div class="card-body">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
      <div>
        <span class="badge text-bg-<?= $statusTone[$sitting['status']] ?? 'secondary' ?>">
          <?= e(__('exams.sittings.status.' . $sitting['status'])) ?>
        </span>
        <span class="badge text-bg-light text-dark"><?= e(__('exams.sittings.type.' . $sitting['sitting_type'])) ?></span>
        <div class="mt-2 fw-semibold" dir="ltr">
          <?= e((string) $sitting['scheduled_date']) ?>
          · <?= e(substr((string) $sitting['start_time'], 0, 5)) ?>–<?= e(substr((string) $sitting['end_time'], 0, 5)) ?>
        </div>
        <div class="small text-muted">
          <?= e(__('exams.sittings.room')) ?>:
          <?= e(currentLocale() === 'ar' ? (string) ($sitting['room_ar'] ?? '—') : (string) ($sitting['room_en'] ?? '—')) ?>
          <?php if (!empty($sitting['class_name'])): ?> · <?= e((string) $sitting['class_name']) ?><?php endif; ?>
          <?php if (!empty($sitting['subject_en'])): ?>
            · <?= e(currentLocale() === 'ar' ? (string) $sitting['subject_ar'] : (string) $sitting['subject_en']) ?>
          <?php endif; ?>
        </div>
        <?php if (!empty($sitting['notes'])): ?>
          <p class="mt-2 mb-0 text-pre-wrap"><?= e((string) $sitting['notes']) ?></p>
        <?php endif; ?>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <?php if ($canManage && $sitting['status'] === 'planned'): ?>
          <form method="post" action="/exam-sittings/<?= (int) $sitting['id'] ?>/publish">
            <?= CsrfMiddleware::field() ?>
            <button type="submit" class="btn btn-primary"><?= e(__('exams.sittings.publish')) ?></button>
          </form>
        <?php endif; ?>
        <?php if ($canManage && $sitting['status'] === 'open'): ?>
          <form method="post" action="/exam-sittings/<?= (int) $sitting['id'] ?>/complete">
            <?= CsrfMiddleware::field() ?>
            <button type="submit" class="btn btn-outline-success"><?= e(__('exams.sittings.complete')) ?></button>
          </form>
        <?php endif; ?>
        <?php if ($editable): ?>
          <form method="post" action="/exam-sittings/<?= (int) $sitting['id'] ?>/cancel" class="d-flex align-items-end gap-2">
            <?= CsrfMiddleware::field() ?>
            <div>
              <label class="visually-hidden" for="cancel-reason"><?= e(__('exams.sittings.cancel_reason')) ?></label>
              <input class="form-control form-control-sm" id="cancel-reason" name="reason" required maxlength="500" placeholder="<?= e(__('exams.sittings.cancel_reason')) ?>">
            </div>
            <button type="submit" class="btn btn-sm btn-outline-danger"><?= e(__('exams.sittings.cancel_sitting')) ?></button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<section class="mb-5">
  <h2 class="h5 mb-3"><?= e(__('exams.sittings.invigilators')) ?></h2>

  <?php if ($editable): ?>
    <form method="post" action="/exam-sittings/<?= (int) $sitting['id'] ?>/invigilators" class="card card-body mb-3">
      <?= CsrfMiddleware::field() ?>
      <div class="row g-2 align-items-end">
        <div class="col-12 col-md-6">
          <label class="form-label" for="i-user"><?= e(__('exams.sittings.invigilator')) ?></label>
          <select class="form-select" id="i-user" name="user_id" required>
            <?php foreach ($users as $user): ?>
              <option value="<?= (int) $user['id'] ?>"><?= e($user['full_name']) ?> (<?= e($user['role_name']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="i-role"><?= e(__('exams.sittings.role')) ?></label>
          <select class="form-select" id="i-role" name="role">
            <?php foreach ($roles as $role): ?>
              <option value="<?= e($role) ?>"><?= e(__('exams.sittings.role.' . $role)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-3 d-grid">
          <button type="submit" class="btn btn-primary"><?= e(__('common.add')) ?></button>
        </div>
      </div>
    </form>
  <?php endif; ?>

  <?php if ($invigilators === []): ?>
    <p class="text-muted small mb-0"><?= e(__('exams.sittings.no_invigilators')) ?></p>
  <?php else: ?>
    <div class="table-responsive card">
      <table class="table align-middle mb-0">
        <thead>
          <tr>
            <th><?= e(__('exams.sittings.invigilator')) ?></th>
            <th><?= e(__('exams.sittings.role')) ?></th>
            <th><?= e(__('exams.sittings.assigned_at')) ?></th>
            <?php if ($canManage): ?><th class="text-end"><?= e(__('common.actions')) ?></th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($invigilators as $invigilator): ?>
            <tr class="<?= $invigilator['removed_at'] !== null ? 'text-muted' : '' ?>">
              <td>
                <?= e((string) $invigilator['full_name']) ?>
                <div class="small text-muted" dir="ltr"><?= e((string) $invigilator['username']) ?></div>
              </td>
              <td><?= e(__('exams.sittings.role.' . $invigilator['role'])) ?></td>
              <td dir="ltr" class="small"><?= e((string) $invigilator['assigned_at']) ?></td>
              <?php if ($canManage): ?>
                <td class="text-end">
                  <?php if ($invigilator['removed_at'] === null && $editable): ?>
                    <form method="post" action="/exam-sittings/<?= (int) $sitting['id'] ?>/invigilators/<?= (int) $invigilator['id'] ?>/remove" class="d-inline">
                      <?= CsrfMiddleware::field() ?>
                      <button type="submit" class="btn btn-sm btn-outline-secondary"><?= e(__('exams.sittings.remove')) ?></button>
                    </form>
                  <?php endif; ?>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section>
  <h2 class="h5 mb-3">
    <?= e(__('exams.sittings.candidates')) ?>
    <?php if ($sitting['capacity'] !== null): ?>
      <span class="text-muted small">(<?= count($candidates) ?> / <?= (int) $sitting['capacity'] ?>)</span>
    <?php endif; ?>
  </h2>

  <?php if ($editable): ?>
    <form method="post" action="/exam-sittings/<?= (int) $sitting['id'] ?>/candidates" class="card card-body mb-3">
      <?= CsrfMiddleware::field() ?>
      <div class="row g-2 align-items-end">
        <div class="col-6 col-md-3">
          <label class="form-label" for="c-code"><?= e(__('exams.sittings.student_code')) ?></label>
          <input class="form-control" id="c-code" name="student_code" required maxlength="30" dir="ltr">
        </div>
        <div class="col-6 col-md-4">
          <label class="form-label" for="c-auth"><?= e(__('exams.sittings.authorization_reference')) ?></label>
          <input class="form-control" id="c-auth" name="authorization_reference" maxlength="160">
        </div>
        <div class="col-12 col-md-3">
          <label class="form-label" for="c-notes"><?= e(__('exams.sittings.notes')) ?></label>
          <input class="form-control" id="c-notes" name="notes" maxlength="500">
        </div>
        <div class="col-12 col-md-2 d-grid">
          <button type="submit" class="btn btn-primary"><?= e(__('exams.sittings.add_candidate')) ?></button>
        </div>
      </div>
    </form>
  <?php endif; ?>

  <?php if ($candidates === []): ?>
    <div class="n-empty-state">
      <div class="n-empty-icon"><?= icon('users', 'n-icon-xl') ?></div>
      <h3 class="n-empty-title"><?= e(__('exams.sittings.no_candidates')) ?></h3>
      <p class="n-empty-description"><?= e(__('exams.sittings.no_candidates_hint')) ?></p>
    </div>
  <?php else: ?>
    <div class="table-responsive card">
      <table class="table align-middle mb-0">
        <thead>
          <tr>
            <th><?= e(__('exams.sittings.student_code')) ?></th>
            <th><?= e(__('students.name')) ?></th>
            <th><?= e(__('exams.sittings.attempt')) ?></th>
            <th><?= e(__('exams.sittings.authorization_reference')) ?></th>
            <th><?= e(__('common.status')) ?></th>
            <?php if ($canManage): ?><th class="text-end"><?= e(__('common.actions')) ?></th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($candidates as $candidate): ?>
            <tr>
              <td dir="ltr"><code><?= e((string) $candidate['student_code']) ?></code></td>
              <td><?= e((string) $candidate['full_name']) ?></td>
              <td dir="ltr"><?= $candidate['attempt_number'] !== null ? (int) $candidate['attempt_number'] : '—' ?></td>
              <td class="small"><?= e((string) ($candidate['authorization_reference'] ?? '—')) ?></td>
              <td>
                <span class="badge text-bg-<?= $candidateTone[$candidate['status']] ?? 'secondary' ?>">
                  <?= e(__('exams.sittings.candidate_status.' . $candidate['status'])) ?>
                </span>
              </td>
              <?php if ($canManage): ?>
                <td class="text-end">
                  <?php if ($sitting['status'] === 'open' && $candidate['status'] !== 'cancelled'): ?>
                    <form method="post" action="/exam-sittings/<?= (int) $sitting['id'] ?>/candidates/<?= (int) $candidate['id'] ?>/mark" class="d-inline-flex align-items-center gap-2">
                      <?= CsrfMiddleware::field() ?>
                      <label class="visually-hidden" for="cs-<?= (int) $candidate['id'] ?>"><?= e(__('common.status')) ?></label>
                      <select class="form-select form-select-sm" id="cs-<?= (int) $candidate['id'] ?>" name="status">
                        <?php foreach (['attended', 'absent', 'cancelled'] as $choice): ?>
                          <option value="<?= e($choice) ?>"><?= e(__('exams.sittings.candidate_status.' . $choice)) ?></option>
                        <?php endforeach; ?>
                      </select>
                      <button type="submit" class="btn btn-sm btn-outline-primary"><?= e(__('exams.sittings.mark')) ?></button>
                    </form>
                  <?php endif; ?>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
