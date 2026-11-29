<?php
/**
 * One homework: its own details, the class roster and the review form.
 *
 * @var array<string,mixed> $assignment
 * @var list<array<string,mixed>> $rows
 * @var array<string,mixed> $summary
 * @var list<array<string,mixed>> $attachments
 * @var bool $recording
 * @var bool $canManage
 */
use App\Middleware\CsrfMiddleware;

$id = (int) $assignment['id'];
$status = (string) $assignment['status'];
$maxScore = $assignment['max_score'] === null ? null : (float) $assignment['max_score'];
$pageTitle = (string) $assignment['title'];
$activeNav = 'homework';
$pageSubtitle = (string) $assignment['class_name'] . ' · ' . (currentLocale() === 'ar' ? (string) $assignment['subject_ar'] : (string) $assignment['subject_en']);
$badge = ['draft' => 'secondary', 'published' => 'success', 'closed' => 'dark'][$status] ?? 'light';

ob_start(); ?>
<a href="/homework" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('homework.title')) ?></span>
</a>
<?php if ($canManage && $status === 'draft'): ?>
  <form method="post" action="/homework/<?= $id ?>/publish" class="d-inline">
    <?= CsrfMiddleware::field() ?>
    <button type="submit" class="btn btn-primary d-inline-flex align-items-center gap-2">
      <?= icon('clipboard-check') ?>
      <span><?= e(__('homework.publish')) ?></span>
    </button>
  </form>
<?php endif; ?>
<?php if ($canManage && $status !== 'closed'): ?>
  <form method="post" action="/homework/<?= $id ?>/close" class="d-inline">
    <?= CsrfMiddleware::field() ?>
    <button type="submit" class="btn btn-outline-dark d-inline-flex align-items-center gap-2">
      <?= icon('lock') ?>
      <span><?= e(__('homework.close')) ?></span>
    </button>
  </form>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
  <span class="badge text-bg-<?= $badge ?>"><?= e(__('homework.status_' . $status)) ?></span>
  <span class="badge text-bg-light border"><?= e(__('homework.type_' . (string) $assignment['homework_type'])) ?></span>
  <span class="badge text-bg-light border"><?= e(__('homework.due')) ?>: <span dir="ltr"><?= e((string) $assignment['due_on']) ?></span></span>
  <span class="badge text-bg-light border"><?= e(__('homework.assigned')) ?>: <span dir="ltr"><?= e((string) $assignment['assigned_on']) ?></span></span>
  <?php if ($maxScore !== null): ?>
    <span class="badge text-bg-light border"><?= e(__('homework.max_score')) ?>: <span dir="ltr"><?= e(number_format($maxScore, 2, '.', '')) ?></span></span>
  <?php endif; ?>
  <?php if (!empty($assignment['teacher_name'])): ?>
    <span class="badge text-bg-light border"><?= e((string) $assignment['teacher_name']) ?></span>
  <?php endif; ?>
</div>

<?php if (!empty($assignment['learning_outcomes'])): ?>
  <div class="card mb-3">
    <div class="card-body py-2">
      <div class="small text-muted mb-1"><?= e(__('homework.learning_outcomes')) ?></div>
      <div><?= nl2br(e((string) $assignment['learning_outcomes'])) ?></div>
    </div>
  </div>
<?php endif; ?>

<?php if (!empty($assignment['instructions'])): ?>
  <div class="card mb-3">
    <div class="card-body py-2">
      <div class="small text-muted mb-1"><?= e(__('homework.instructions')) ?></div>
      <div><?= nl2br(e((string) $assignment['instructions'])) ?></div>
    </div>
  </div>
<?php endif; ?>

<?php if ($status === 'draft'): ?>
  <div class="alert alert-warning d-flex gap-2 align-items-start" role="status">
    <?= icon('info-circle', 'n-icon-lg flex-shrink-0') ?>
    <div class="small"><?= e(__('homework.draft_hint')) ?></div>
  </div>
<?php endif; ?>

<div class="card mb-3">
  <div class="card-body py-2 d-flex flex-wrap gap-3 align-items-center small">
    <span><strong><?= e(__('homework.roster')) ?>:</strong> <?= (int) $summary['roster'] ?></span>
    <span><strong><?= e(__('homework.reviewed')) ?>:</strong> <?= (int) $summary['reviewed'] ?></span>
    <span><strong><?= e(__('homework.completion')) ?>:</strong>
      <span dir="ltr"><?= $summary['completion'] === null ? '—' : (int) $summary['completion'] . '%' ?></span>
    </span>
    <span class="text-success-emphasis"><strong><?= e(__('homework.status_submitted')) ?>:</strong> <?= (int) $summary['submitted'] ?></span>
    <span class="text-warning-emphasis"><strong><?= e(__('homework.status_late')) ?>:</strong> <?= (int) $summary['late'] ?></span>
    <span class="text-danger-emphasis"><strong><?= e(__('homework.status_missing')) ?>:</strong> <?= (int) $summary['missing'] ?></span>
    <span class="text-muted"><strong><?= e(__('homework.status_excused')) ?>:</strong> <?= (int) $summary['excused'] ?></span>
    <span class="text-muted"><strong><?= e(__('homework.status_pending')) ?>:</strong> <?= (int) $summary['pending'] ?></span>
    <?php if ($maxScore !== null): ?>
      <span><strong><?= e(__('homework.average')) ?>:</strong>
        <span dir="ltr"><?= $summary['average_percent'] === null ? '—' : e(number_format((float) $summary['average_percent'], 1, '.', '')) . '%' ?></span>
      </span>
    <?php endif; ?>
  </div>
</div>

<!-- Evidence: the work itself, kept with the homework it belongs to. -->
<section class="card mb-3" id="evidence" aria-labelledby="evidenceTitle">
  <div class="card-header d-flex align-items-center gap-2">
    <?= icon('paperclip') ?>
    <span id="evidenceTitle" class="fw-semibold"><?= e(__('homework.evidence')) ?></span>
    <span class="badge text-bg-light border ms-auto" dir="ltr"><?= count($attachments) ?></span>
  </div>

  <?php if ($attachments === []): ?>
    <div class="card-body py-2">
      <p class="small text-muted mb-0"><?= e(__('homework.no_evidence')) ?></p>
    </div>
  <?php else: ?>
    <ul class="list-group list-group-flush">
      <?php foreach ($attachments as $attachment): ?>
        <?php $attachmentId = (int) $attachment['id']; ?>
        <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
          <?= icon('file-earmark-text') ?>
          <a href="/homework/<?= $id ?>/attachments/<?= $attachmentId ?>" class="text-decoration-none">
            <?= e((string) $attachment['original_name']) ?>
          </a>
          <?php if ((string) ($attachment['student_name'] ?? '') !== ''): ?>
            <span class="badge text-bg-light border"><?= e((string) $attachment['student_name']) ?></span>
          <?php else: ?>
            <span class="badge text-bg-warning"><?= e(__('homework.attachment_unmatched')) ?></span>
          <?php endif; ?>
          <?php if ((string) ($attachment['note'] ?? '') !== ''): ?>
            <span class="small text-muted"><?= e((string) $attachment['note']) ?></span>
          <?php endif; ?>
          <span class="small text-muted ms-auto" dir="ltr"><?= number_format(((int) $attachment['size_bytes']) / 1024, 0) ?> KB</span>
          <?php if ((string) ($attachment['uploaded_by_name'] ?? '') !== ''): ?>
            <span class="small text-muted"><?= e((string) $attachment['uploaded_by_name']) ?></span>
          <?php endif; ?>
          <?php if ($canManage): ?>
            <form method="post" action="/homework/<?= $id ?>/attachments/<?= $attachmentId ?>/delete" class="d-inline">
              <?= CsrfMiddleware::field() ?>
              <button type="submit" class="btn btn-sm btn-outline-danger"
                      data-confirm="<?= e(__('homework.confirm_remove_evidence')) ?>">
                <?= icon('trash') ?><span class="visually-hidden"><?= e(__('homework.remove_evidence')) ?></span>
              </button>
            </form>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <?php if ($canManage): ?>
    <div class="card-body border-top">
      <form method="post" action="/homework/<?= $id ?>/attachments" enctype="multipart/form-data" class="row g-2 align-items-end">
        <?= CsrfMiddleware::field() ?>
        <div class="col-md-5">
          <label class="form-label small" for="evidenceFile"><?= e(__('homework.upload_evidence')) ?></label>
          <input type="file" id="evidenceFile" name="file" class="form-control form-control-sm" required
                 accept=".pdf,.docx,.xlsx,.pptx,.csv,.txt,.jpg,.jpeg,.png">
          <div class="form-text"><?= e(__('homework.evidence_hint')) ?></div>
        </div>
        <div class="col-md-4">
          <label class="form-label small" for="evidenceStudent"><?= e(__('homework.attachment_student')) ?></label>
          <select id="evidenceStudent" name="student_id" class="form-select form-select-sm">
            <option value=""><?= e(__('homework.attachment_no_student')) ?></option>
            <?php foreach ($rows as $row): ?>
              <option value="<?= (int) $row['student_id'] ?>">
                <?= e((string) $row['full_name']) ?><?= (string) $row['student_code'] !== '' ? ' · ' . e((string) $row['student_code']) : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label small" for="evidenceNote"><?= e(__('homework.attachment_note')) ?></label>
          <input type="text" id="evidenceNote" name="note" class="form-control form-control-sm" maxlength="255"
                 placeholder="<?= e(__('homework.attachment_note_placeholder')) ?>">
        </div>
        <div class="col-12">
          <button type="submit" class="btn btn-sm btn-outline-primary">
            <?= icon('upload') ?><?= e(__('homework.upload')) ?>
          </button>
        </div>
      </form>
    </div>
  <?php endif; ?>
</section>

<?php if ($rows === []): ?>  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('users', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('homework.empty_roster')) ?></h2>
    <p class="n-empty-description"><?= e(__('homework.empty_roster_hint')) ?></p>
  </div>
<?php else: ?>
  <form method="post" action="/homework/<?= $id ?>/review">
    <?= CsrfMiddleware::field() ?>
    <div class="n-data-panel">
      <div class="table-responsive">
        <table class="table table-hover align-middle n-table-stack mb-0">
          <thead>
            <tr>
              <th><?= e(__('homework.student')) ?></th>
              <th><?= e(__('homework.review_status')) ?></th>
              <?php if ($maxScore !== null): ?>
                <th><?= e(__('homework.score')) ?> / <?= e(number_format($maxScore, 2, '.', '')) ?></th>
              <?php endif; ?>
              <th><?= e(__('homework.feedback')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row): ?>
              <?php $studentId = (int) $row['student_id']; ?>
              <tr>
                <td data-label="<?= e(__('homework.student')) ?>">
                  <span class="fw-semibold"><?= e((string) $row['full_name']) ?></span>
                  <?php if ((string) $row['student_code'] !== ''): ?>
                    <div class="font-monospace small text-muted" dir="ltr"><?= e((string) $row['student_code']) ?></div>
                  <?php endif; ?>
                </td>
                <td data-label="<?= e(__('homework.review_status')) ?>">
                  <?php if ($canManage && $recording): ?>
                    <select class="form-select form-select-sm" name="status[<?= $studentId ?>]"
                            aria-label="<?= e(__('homework.review_status')) ?>">
                      <option value="" <?= $row['recorded'] ? '' : 'selected' ?>><?= e(__('homework.status_pending')) ?></option>
                      <?php foreach (['submitted', 'late', 'missing', 'excused'] as $optionStatus): ?>
                        <option value="<?= e($optionStatus) ?>" <?= $row['recorded'] && $row['status'] === $optionStatus ? 'selected' : '' ?>>
                          <?= e(__('homework.status_' . $optionStatus)) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  <?php else: ?>
                    <span class="badge text-bg-<?= $row['status'] === 'submitted' ? 'success' : ($row['status'] === 'missing' ? 'danger' : 'light border') ?>">
                      <?= e(__('homework.status_' . (string) $row['status'])) ?>
                    </span>
                  <?php endif; ?>
                </td>
                <?php if ($maxScore !== null): ?>
                  <td data-label="<?= e(__('homework.score')) ?>">
                    <?php if ($canManage && $recording): ?>
                      <input type="number" class="form-control form-control-sm" style="max-width:120px;"
                             name="score[<?= $studentId ?>]" inputmode="decimal" step="0.25" min="0"
                             max="<?= e(number_format($maxScore, 2, '.', '')) ?>"
                             value="<?= $row['score'] === null ? '' : e(number_format((float) $row['score'], 2, '.', '')) ?>"
                             aria-label="<?= e(__('homework.score')) ?>">
                    <?php else: ?>
                      <span dir="ltr"><?= $row['score'] === null ? '—' : e(number_format((float) $row['score'], 2, '.', '')) ?></span>
                    <?php endif; ?>
                  </td>
                <?php endif; ?>
                <td data-label="<?= e(__('homework.feedback')) ?>">
                  <?php if ($canManage && $recording): ?>
                    <input type="text" class="form-control form-control-sm" name="feedback[<?= $studentId ?>]"
                           maxlength="255" value="<?= e((string) $row['feedback']) ?>"
                           aria-label="<?= e(__('homework.feedback')) ?>">
                  <?php else: ?>
                    <span class="small"><?= (string) $row['feedback'] === '' ? '—' : e((string) $row['feedback']) ?></span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <?php if ($canManage && $recording): ?>
      <div class="d-flex flex-wrap gap-2 mt-3">
        <button type="submit" class="btn btn-primary"><?= icon('check') ?><?= e(__('homework.save_review')) ?></button>
        <a href="/homework" class="btn btn-light"><?= e(__('common.cancel')) ?></a>
      </div>
    <?php endif; ?>
  </form>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
