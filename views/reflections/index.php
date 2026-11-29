<?php
/**
 * The learner's own reflections.
 *
 * The page belongs to the signed-in learner; the student is resolved from the
 * session by the controller. A saved reflection cannot be edited, so the list
 * is a timeline of what the learner actually thought at the time.
 *
 * @var array<string,mixed> $student
 * @var list<array<string,mixed>> $reflections
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('reflections.title');
$activeNav = 'portal-student';
$pageSubtitle = sprintf(__('reflections.subtitle'), (string) $student['full_name']);
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-4">
  <div class="col-12 col-xl-5">
    <form method="post" action="/reflections" class="card card-body">
      <?= CsrfMiddleware::field() ?>
      <h2 class="h6 d-flex align-items-center gap-2 mb-3"><?= icon('edit') ?><span><?= e(__('reflections.new')) ?></span></h2>
      <div class="mb-3">
        <label class="form-label" for="reflection-title"><?= e(__('reflections.field_title')) ?> <span class="text-danger">*</span></label>
        <input class="form-control" id="reflection-title" name="title" maxlength="190" required>
      </div>
      <div class="mb-3">
        <label class="form-label" for="reflection-body"><?= e(__('reflections.field_body')) ?> <span class="text-danger">*</span></label>
        <textarea class="form-control" id="reflection-body" name="body" rows="7" maxlength="20000" required></textarea>
        <div class="form-text"><?= e(__('reflections.body_help')) ?></div>
      </div>
      <div class="form-check mb-3">
        <input class="form-check-input" type="checkbox" id="reflection-share" name="share_with_tutor" value="1">
        <label class="form-check-label" for="reflection-share"><?= e(__('reflections.share')) ?></label>
        <div class="form-text"><?= e(__('reflections.share_help')) ?></div>
      </div>
      <button type="submit" class="btn btn-primary"><?= e(__('reflections.save')) ?></button>
    </form>
  </div>

  <div class="col-12 col-xl-7">
    <div class="card card-body">
      <h2 class="h6 d-flex align-items-center gap-2 mb-3"><?= icon('book-open') ?><span><?= e(__('reflections.mine')) ?></span></h2>
      <?php if ($reflections === []): ?>
        <p class="text-muted small mb-0"><?= e(__('reflections.empty')) ?></p>
      <?php else: ?>
        <?php foreach ($reflections as $reflection): ?>
          <div class="border-top py-3">
            <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
              <div class="fw-semibold"><?= e((string) $reflection['title']) ?></div>
              <div class="small text-muted" dir="ltr"><?= e((string) $reflection['created_at']) ?></div>
            </div>
            <div class="small text-muted mt-1">
              <?= e(__('reflections.year')) ?>: <?= e((string) ($reflection['year_label'] ?? '—')) ?>
              · <?= ((int) $reflection['share_with_tutor'] === 1)
                  ? '<span class="badge text-bg-success">' . e(__('reflections.shared')) . '</span>'
                  : '<span class="badge text-bg-secondary">' . e(__('reflections.private')) . '</span>' ?>
            </div>
            <p class="mt-2 mb-0"><?= nl2br(e((string) $reflection['body'])) ?></p>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
