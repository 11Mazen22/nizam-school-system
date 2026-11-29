<?php
/**
 * Reflections learners chose to share with staff.
 *
 * Only rows with share_with_tutor = 1 are listed; a private reflection never
 * appears here. The list is read-only.
 *
 * @var list<array<string,mixed>> $reflections
 * @var array{total:int,shared:int,students:int} $summary
 */
$pageTitle = __('reflections.shared_title');
$activeNav = 'reflections';
$pageSubtitle = __('reflections.shared_subtitle');
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-3 mb-4">
  <div class="col-4">
    <div class="card card-body text-center"><div class="stat-value"><?= (int) $summary['total'] ?></div><div class="small text-muted"><?= e(__('reflections.total')) ?></div></div>
  </div>
  <div class="col-4">
    <div class="card card-body text-center"><div class="stat-value"><?= (int) $summary['shared'] ?></div><div class="small text-muted"><?= e(__('reflections.shared')) ?></div></div>
  </div>
  <div class="col-4">
    <div class="card card-body text-center"><div class="stat-value"><?= (int) $summary['students'] ?></div><div class="small text-muted"><?= e(__('reflections.students')) ?></div></div>
  </div>
</div>

<div class="card card-body">
  <h2 class="h6 d-flex align-items-center gap-2 mb-3"><?= icon('book-open') ?><span><?= e(__('reflections.shared_list')) ?></span></h2>
  <?php if ($reflections === []): ?>
    <div class="n-empty-state py-4">
      <div class="n-empty-icon"><?= icon('book-open', 'n-icon-xl') ?></div>
      <h3 class="n-empty-title h6"><?= e(__('reflections.shared_empty_title')) ?></h3>
      <p class="n-empty-description small mb-0"><?= e(__('reflections.shared_empty_body')) ?></p>
    </div>
  <?php else: ?>
    <?php foreach ($reflections as $reflection): ?>
      <div class="border-top py-3">
        <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
          <div>
            <div class="fw-semibold"><?= e((string) $reflection['title']) ?></div>
            <div class="small text-muted">
              <?= e((string) $reflection['student_name']) ?>
              · <span dir="ltr"><?= e((string) $reflection['student_code']) ?></span>
              · <?= e((string) ($reflection['year_label'] ?? '—')) ?>
            </div>
          </div>
          <div class="small text-muted" dir="ltr"><?= e((string) $reflection['created_at']) ?></div>
        </div>
        <p class="mt-2 mb-0"><?= nl2br(e((string) $reflection['body'])) ?></p>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
