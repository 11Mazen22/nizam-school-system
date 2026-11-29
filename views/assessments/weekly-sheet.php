<?php
/**
 * Score sheet for one recorded assessment.
 *
 * @var array<string,mixed> $assessment
 * @var list<array<string,mixed>> $rows
 * @var array<string,mixed> $stats
 * @var bool $canManage
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('assessments.open_sheet');
$activeNav = 'assessments';

ob_start(); ?>
<a href="/assessments/weekly" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('assessments.records_tab')) ?></span>
</a>
<?php if ($canManage): ?>
  <a href="/assessments/weekly/<?= (int) $assessment['id'] ?>/edit" class="btn btn-outline-primary d-inline-flex align-items-center gap-2">
    <?= icon('settings') ?>
    <span><?= e(__('assessments.edit_title')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php require __DIR__ . '/_record-meta.php'; ?>

<?php if ((string) ($assessment['status'] ?? 'scheduled') === 'cancelled'): ?>
  <div class="alert alert-warning d-flex gap-2 align-items-start">
    <?= icon('alert-triangle', 'n-icon-lg flex-shrink-0') ?>
    <div>
      <strong class="d-block"><?= e(__('assessments.cancelled_state')) ?></strong>
      <span class="small">
        <?= e(__('assessments.cancelled_reason')) ?>:
        <?= e((string) ($assessment['cancel_reason'] ?? '—')) ?>
        <?php if (!empty($assessment['cancelled_at'])): ?>
          · <span dir="ltr"><?= e((string) $assessment['cancelled_at']) ?></span>
        <?php endif; ?>
      </span>
      <div class="small mt-1"><?= e(__('assessments.cancelled_note')) ?></div>
    </div>
  </div>
<?php elseif ($canManage): ?>
  <details class="card mb-3">
    <summary class="card-header d-flex align-items-center gap-2" style="cursor:pointer">
      <?= icon('x-circle') ?>
      <span class="fw-semibold"><?= e(__('assessments.cancel_title')) ?></span>
    </summary>
    <form method="post" action="/assessments/weekly/<?= (int) $assessment['id'] ?>/cancel" class="card-body">
      <?= CsrfMiddleware::field() ?>
      <p class="small text-muted"><?= e(__('assessments.cancel_hint')) ?></p>
      <label class="form-label small" for="cancelReason"><?= e(__('assessments.cancelled_reason')) ?></label>
      <input id="cancelReason" name="reason" class="form-control mb-2" required minlength="5" maxlength="255" autocomplete="off">
      <button type="submit" class="btn btn-outline-danger btn-sm"><?= e(__('assessments.cancel_action')) ?></button>
    </form>
  </details>
<?php endif; ?>

<div class="mb-3">
  <span class="badge text-bg-<?= $stats['complete'] ? 'success' : 'warning' ?>">
    <?= e(__('assessments.entered')) ?>: <?= (int) $stats['entered'] ?> / <?= (int) $stats['total'] ?>
  </span>
</div>

<?php if (!empty($assessment['learning_outcomes'])): ?>
  <div class="card mb-3">
    <div class="card-body py-2">
      <div class="small text-muted mb-1"><?= e(__('assessments.learning_outcomes')) ?></div>
      <div><?= nl2br(e((string) $assessment['learning_outcomes'])) ?></div>
    </div>
  </div>
<?php endif; ?>

<?php if ((int) $stats['total'] === 0): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('users', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('assessments.no_students')) ?></h2>
    <p class="n-empty-description"><?= e(__('assessments.no_students_hint')) ?></p>
    <a href="/students" class="btn btn-outline-primary mt-2"><?= icon('users') ?><?= e(__('students.title')) ?></a>
  </div>
<?php else: ?>
  <div class="card mb-3">
    <div class="card-body py-2 d-flex flex-wrap gap-3 align-items-center small">
      <span><strong><?= e(__('assessments.scored_count')) ?>:</strong> <?= (int) $stats['scored'] ?></span>
      <span><strong><?= e(__('assessments.average')) ?>:</strong>
        <span dir="ltr"><?= $stats['average'] === null ? '—' : e(number_format((float) $stats['average'], 2, '.', '')) ?></span>
      </span>
      <span><strong><?= e(__('assessments.highest')) ?>:</strong>
        <span dir="ltr"><?= $stats['highest'] === null ? '—' : e(number_format((float) $stats['highest'], 2, '.', '')) ?></span>
      </span>
      <span><strong><?= e(__('assessments.lowest')) ?>:</strong>
        <span dir="ltr"><?= $stats['lowest'] === null ? '—' : e(number_format((float) $stats['lowest'], 2, '.', '')) ?></span>
      </span>
      <span class="text-warning-emphasis"><strong><?= e(__('assessments.below_half')) ?>:</strong> <?= (int) $stats['below_half'] ?></span>
      <span class="text-muted"><strong><?= e(__('assessments.pending')) ?>:</strong> <?= (int) $stats['pending'] ?></span>
      <span class="text-muted"><strong><?= e(__('assessments.status_absent')) ?>:</strong> <?= (int) $stats['absent'] ?></span>
      <span class="text-muted"><strong><?= e(__('assessments.status_missing')) ?>:</strong> <?= (int) $stats['missing'] ?></span>
    </div>
  </div>

  <div class="alert alert-info d-flex gap-2 align-items-start no-print" role="status">
    <?= icon('info-circle', 'n-icon-lg flex-shrink-0') ?>
    <div class="small"><?= e(__('assessments.sheet_hint')) ?></div>
  </div>

  <form method="post" action="/assessments/weekly/<?= (int) $assessment['id'] ?>/scores">
    <?= CsrfMiddleware::field() ?>
    <div class="n-data-panel">
      <div class="table-responsive">
        <table class="table table-hover align-middle n-table-stack mb-0">
          <thead>
            <tr>
              <th><?= e(__('assessments.student')) ?></th>
              <th><?= e(__('assessments.status_scored')) ?></th>
              <th><?= e(__('assessments.result')) ?> / <?= e(number_format((float) $assessment['max_score'], 2, '.', '')) ?></th>
              <th><?= e(__('assessments.feedback')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row): ?>
              <?php $studentId = (int) $row['student_id']; ?>
              <tr>
                <td data-label="<?= e(__('assessments.student')) ?>">
                  <span class="fw-semibold"><?= e((string) $row['full_name']) ?></span>
                  <div class="font-monospace small text-muted" dir="ltr"><?= e((string) $row['student_code']) ?></div>
                </td>
                <td data-label="<?= e(__('assessments.status_scored')) ?>">
                  <?php if ($canManage): ?>
                    <select class="form-select form-select-sm" name="status[<?= $studentId ?>]"
                            aria-label="<?= e(__('assessments.status_scored')) ?>">
                      <option value=""><?= e(__('assessments.pending')) ?></option>
                      <?php foreach (['scored', 'absent', 'excused', 'missing', 'exempt'] as $status): ?>
                        <option value="<?= e($status) ?>" <?= $row['status'] === $status ? 'selected' : '' ?>>
                          <?= e(__('assessments.status_' . $status)) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  <?php else: ?>
                    <span class="badge text-bg-light border">
                      <?= e($row['status'] === '' ? __('assessments.pending') : __('assessments.status_' . $row['status'])) ?>
                    </span>
                  <?php endif; ?>
                </td>
                <td data-label="<?= e(__('assessments.result')) ?>">
                  <?php if ($canManage): ?>
                    <input type="number" class="form-control form-control-sm" style="max-width:120px;"
                           name="score[<?= $studentId ?>]" inputmode="decimal" step="0.25" min="0"
                           max="<?= e(number_format((float) $assessment['max_score'], 2, '.', '')) ?>"
                           value="<?= $row['score'] === null ? '' : e(number_format((float) $row['score'], 2, '.', '')) ?>"
                           aria-label="<?= e(__('assessments.result')) ?>">
                  <?php else: ?>
                    <span dir="ltr"><?= $row['score'] === null ? '—' : e(number_format((float) $row['score'], 2, '.', '')) ?></span>
                  <?php endif; ?>
                </td>
                <td data-label="<?= e(__('assessments.feedback')) ?>">
                  <?php if ($canManage): ?>
                    <input type="text" class="form-control form-control-sm" name="feedback[<?= $studentId ?>]"
                           maxlength="255" value="<?= e((string) $row['feedback']) ?>"
                           aria-label="<?= e(__('assessments.feedback')) ?>">
                  <?php else: ?>
                    <span class="small"><?= $row['feedback'] === '' ? '—' : e((string) $row['feedback']) ?></span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <?php if ($canManage): ?>
      <div class="d-flex flex-wrap gap-2 mt-3">
        <button type="submit" class="btn btn-primary"><?= icon('check') ?><?= e(__('assessments.save_scores')) ?></button>
        <a href="/assessments/weekly" class="btn btn-light"><?= e(__('common.cancel')) ?></a>
      </div>
    <?php endif; ?>
  </form>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
