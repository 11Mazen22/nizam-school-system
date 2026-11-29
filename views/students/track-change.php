<?php
/**
 * Baccalaureate track change (Decision 150/2026, Articles 6 and 9).
 *
 * @var array<string,mixed> $student
 * @var int $studentId
 * @var array{context:array<string,mixed>,targets:list<array<string,mixed>>,history:list<array<string,mixed>>,can_change:bool,blocked_reason:?string} $data
 */
use App\Middleware\CsrfMiddleware;

$locale = currentLocale();
$context = $data['context'];
$pageTitle = __('track_change.title');
$activeNav = 'students';

ob_start(); ?>
<a href="/baccalaureate/<?= (int) $studentId ?>" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('baccalaureate.open')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-4">
  <div class="col-lg-5">
    <section class="card h-100">
      <div class="card-header d-flex align-items-center gap-2">
        <?= icon('users') ?>
        <span><?= e(__('track_change.current')) ?></span>
      </div>
      <div class="card-body">
        <h2 class="h5 mb-1"><?= e((string) $student['full_name']) ?></h2>
        <p class="text-muted small mb-3 mono" dir="ltr"><?= e((string) $student['student_code']) ?></p>
        <dl class="row small mb-0">
          <dt class="col-5 text-muted fw-normal"><?= e(__('track_change.grade')) ?></dt>
          <dd class="col-7 mb-2"><?= e($locale === 'ar' ? (string) $context['grade_ar'] : (string) $context['grade_en']) ?></dd>
          <dt class="col-5 text-muted fw-normal"><?= e(__('track_change.class')) ?></dt>
          <dd class="col-7 mb-2">
            <?= e((string) $context['class_name']) ?>
            <?php if ((string) $context['pathway_ar'] !== ''): ?>
              <small class="d-block text-muted"><?= e((string) $context['pathway_ar']) ?></small>
            <?php endif; ?>
          </dd>
          <dt class="col-5 text-muted fw-normal"><?= e(__('track_change.inclusion')) ?></dt>
          <dd class="col-7 mb-0"><?= e(__('students.inclusion_' . (string) $context['inclusion_category'])) ?></dd>
        </dl>
        <?php if (hasPermission('students.edit')): ?>
          <form method="post" action="/students/<?= (int) $studentId ?>/inclusion" class="mt-3 border-top pt-3">
            <?= CsrfMiddleware::field() ?>
            <label class="form-label small" for="inclusionCategory"><?= e(__('track_change.inclusion_category')) ?></label>
            <div class="d-flex gap-2">
              <select class="form-select form-select-sm" id="inclusionCategory" name="inclusion_category">
                <?php foreach (['none', 'blind', 'other'] as $category): ?>
                  <option value="<?= e($category) ?>" <?= (string) $context['inclusion_category'] === $category ? 'selected' : '' ?>>
                    <?= e(__('students.inclusion_' . $category)) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="btn btn-outline-secondary btn-sm text-nowrap"><?= e(__('common.save')) ?></button>
            </div>
            <div class="form-text"><?= e(__('track_change.inclusion_hint')) ?></div>
          </form>
        <?php endif; ?>
        <?php if ($data['blocked_reason'] !== null): ?>
          <div class="alert alert-secondary small mt-3 mb-0">
            <?= e(__('track_change.blocked_' . (string) $data['blocked_reason'])) ?>
          </div>
        <?php endif; ?>
      </div>
    </section>
  </div>

  <div class="col-lg-7">
    <section class="card h-100">
      <div class="card-header d-flex align-items-center gap-2">
        <?= icon('arrow-right-left') ?>
        <span><?= e(__('track_change.form_title')) ?></span>
      </div>
      <div class="card-body">
        <?php if (!$data['can_change']): ?>
          <p class="text-muted small mb-0"><?= e(__('track_change.not_available')) ?></p>
        <?php else: ?>
          <p class="small text-muted"><?= e(__('track_change.article6')) ?></p>
          <form method="post" action="/students/<?= (int) $studentId ?>/track-change">
            <?= CsrfMiddleware::field() ?>
            <div class="mb-3">
              <label class="form-label" for="toClass"><?= e(__('track_change.target')) ?></label>
              <select class="form-select" id="toClass" name="to_class_id" required>
                <?php foreach ($data['targets'] as $target): ?>
                  <option value="<?= (int) $target['id'] ?>">
                    <?= e((string) $target['name']) ?> — <?= e($locale === 'ar' ? (string) $target['pathway_ar'] : (string) $target['pathway_en']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label" for="prerequisites"><?= e(__('track_change.prerequisites')) ?></label>
              <input class="form-control" id="prerequisites" name="prerequisites" required minlength="5" maxlength="255" autocomplete="off">
              <div class="form-text"><?= e(__('track_change.prerequisites_hint')) ?></div>
            </div>
            <div class="mb-3">
              <label class="form-label" for="evidence"><?= e(__('track_change.evidence')) ?></label>
              <input class="form-control" id="evidence" name="evidence" required minlength="5" maxlength="255" autocomplete="off">
              <div class="form-text"><?= e(__('track_change.evidence_hint')) ?></div>
            </div>
            <div class="row g-2 mb-3">
              <div class="col-sm-5">
                <label class="form-label" for="changedOn"><?= e(__('track_change.date')) ?></label>
                <input type="date" class="form-control" id="changedOn" name="changed_on" value="<?= e(date('Y-m-d')) ?>" required>
              </div>
              <div class="col-sm-7">
                <label class="form-label" for="reason"><?= e(__('track_change.reason')) ?></label>
                <input class="form-control" id="reason" name="reason" required minlength="5" maxlength="255" autocomplete="off">
              </div>
            </div>
            <button type="submit" class="btn btn-primary"><?= e(__('track_change.submit')) ?></button>
          </form>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>

<section class="card mt-4">
  <div class="card-header d-flex align-items-center gap-2">
    <?= icon('history') ?>
    <span><?= e(__('track_change.history')) ?></span>
    <span class="badge text-bg-light border ms-auto"><?= count($data['history']) ?></span>
  </div>
  <?php if ($data['history'] === []): ?>
    <div class="card-body"><p class="text-muted small mb-0"><?= e(__('track_change.history_empty')) ?></p></div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle mb-0 n-table-stack">
        <thead class="table-light">
          <tr>
            <th><?= e(__('track_change.date')) ?></th>
            <th><?= e(__('track_change.from')) ?></th>
            <th><?= e(__('track_change.to')) ?></th>
            <th><?= e(__('track_change.prerequisites')) ?></th>
            <th><?= e(__('track_change.reason')) ?></th>
            <th><?= e(__('track_change.actor')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($data['history'] as $row): ?>
            <tr>
              <td data-label="<?= e(__('track_change.date')) ?>" dir="ltr"><?= e((string) $row['changed_on']) ?></td>
              <td data-label="<?= e(__('track_change.from')) ?>"><?= e((string) $row['from_class_name']) ?></td>
              <td data-label="<?= e(__('track_change.to')) ?>"><?= e((string) $row['to_class_name']) ?></td>
              <td data-label="<?= e(__('track_change.prerequisites')) ?>" class="small"><?= e((string) $row['prerequisite_subjects']) ?></td>
              <td data-label="<?= e(__('track_change.reason')) ?>" class="small"><?= e((string) $row['reason']) ?></td>
              <td data-label="<?= e(__('track_change.actor')) ?>" class="small"><?= e((string) ($row['changed_by_name'] ?? '—')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
