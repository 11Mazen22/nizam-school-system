<?php
/**
 * Curriculum plans for the active year, with live coverage.
 *
 * @var bool $hasActiveYear
 * @var list<array<string,mixed>> $rows
 * @var array{plans:int,approved:int,delayed:int,lessons:int,average_coverage:int} $summary
 * @var int $week
 * @var list<array<string,mixed>> $grades
 * @var list<array<string,mixed>> $subjects
 * @var array{grade_id:?int,subject_id:?int,status:?string} $filters
 * @var list<string> $statuses
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('curriculum.title');
$activeNav = 'curriculum';
$pageSubtitle = __('curriculum.subtitle');
$canManage = hasPermission('curriculum.manage');
$canApprove = hasPermission('curriculum.approve');
$locale = currentLocale();

ob_start(); ?>
<?php if ($hasActiveYear && $canManage): ?>
  <a href="/curriculum/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('plus') ?><span><?= e(__('curriculum.new_plan')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php if (!$hasActiveYear): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('calendar', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('curriculum.no_active_year_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('curriculum.no_active_year')) ?></p>
  </div>
<?php else: ?>

  <div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
      <div class="card stat-card h-100"><div class="card-body d-flex align-items-center gap-3">
        <span class="stat-icon"><?= icon('book') ?></span>
        <div><div class="stat-value"><?= (int) $summary['plans'] ?></div><div class="text-muted small"><?= e(__('curriculum.kpi_plans')) ?></div></div>
      </div></div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="card stat-card stat-teal h-100"><div class="card-body d-flex align-items-center gap-3">
        <span class="stat-icon"><?= icon('check-circle') ?></span>
        <div><div class="stat-value"><?= (int) $summary['approved'] ?></div><div class="text-muted small"><?= e(__('curriculum.kpi_approved')) ?></div></div>
      </div></div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="card stat-card stat-indigo h-100"><div class="card-body d-flex align-items-center gap-3">
        <span class="stat-icon"><?= icon('chart') ?></span>
        <div><div class="stat-value"><?= (int) $summary['average_coverage'] ?>%</div><div class="text-muted small"><?= e(__('curriculum.kpi_coverage')) ?></div></div>
      </div></div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="card stat-card stat-amber h-100"><div class="card-body d-flex align-items-center gap-3">
        <span class="stat-icon"><?= icon('alert-triangle') ?></span>
        <div><div class="stat-value"><?= (int) $summary['delayed'] ?></div><div class="text-muted small"><?= e(__('curriculum.kpi_delayed')) ?></div></div>
      </div></div>
    </div>
  </div>

  <?php if ($summary['delayed'] > 0): ?>
    <div class="alert alert-warning d-flex align-items-start gap-2" role="status">
      <?= icon('alert-triangle', 'flex-shrink-0') ?>
      <div>
        <strong><?= e(__('curriculum.delayed_alert_title', ['count' => (int) $summary['delayed']])) ?></strong>
        <div class="small"><?= e(__('curriculum.delayed_alert_body', ['week' => (int) $week])) ?></div>
      </div>
    </div>
  <?php endif; ?>

  <form method="get" action="/curriculum" class="n-filter-panel p-3 mb-3">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-3">
        <label class="form-label" for="f-grade"><?= e(__('curriculum.grade')) ?></label>
        <select class="form-select" id="f-grade" name="grade_id">
          <option value=""><?= e(__('common.all')) ?></option>
          <?php foreach ($grades as $grade): ?>
            <option value="<?= (int) $grade['id'] ?>" <?= $filters['grade_id'] === (int) $grade['id'] ? 'selected' : '' ?>>
              <?= e($locale === 'ar' ? (string) $grade['name_ar'] : (string) $grade['name_en']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-3">
        <label class="form-label" for="f-subject"><?= e(__('curriculum.subject')) ?></label>
        <select class="form-select" id="f-subject" name="subject_id">
          <option value=""><?= e(__('common.all')) ?></option>
          <?php foreach ($subjects as $subject): ?>
            <option value="<?= (int) $subject['id'] ?>" <?= $filters['subject_id'] === (int) $subject['id'] ? 'selected' : '' ?>>
              <?= e($locale === 'ar' ? (string) $subject['name_ar'] : (string) $subject['name_en']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-3">
        <label class="form-label" for="f-status"><?= e(__('common.status')) ?></label>
        <select class="form-select" id="f-status" name="status">
          <option value=""><?= e(__('common.all')) ?></option>
          <?php foreach ($statuses as $status): ?>
            <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>>
              <?= e(__('curriculum.status.' . $status)) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-3 d-flex gap-2">
        <button type="submit" class="btn btn-primary flex-grow-1"><?= e(__('common.apply')) ?></button>
        <a href="/curriculum" class="btn btn-outline-secondary"><?= e(__('common.reset')) ?></a>
      </div>
    </div>
  </form>

  <?php if ($rows === []): ?>
    <div class="n-empty-state">
      <div class="n-empty-icon"><?= icon('book-open', 'n-icon-xl') ?></div>
      <h2 class="n-empty-title"><?= e(__('curriculum.empty_title')) ?></h2>
      <p class="n-empty-description"><?= e(__('curriculum.empty_body')) ?></p>
      <?php if ($canManage): ?>
        <a href="/curriculum/create" class="btn btn-primary"><?= e(__('curriculum.new_plan')) ?></a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="n-data-panel">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead>
            <tr>
              <th scope="col"><?= e(__('curriculum.subject')) ?></th>
              <th scope="col"><?= e(__('curriculum.grade')) ?></th>
              <th scope="col"><?= e(__('curriculum.term')) ?></th>
              <th scope="col" class="text-end"><?= e(__('curriculum.lessons')) ?></th>
              <th scope="col" style="min-width: 160px"><?= e(__('curriculum.coverage')) ?></th>
              <th scope="col"><?= e(__('common.status')) ?></th>
              <th scope="col" class="text-end" aria-label="<?= e(__('common.actions')) ?>"></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row): ?>
              <?php
              $subjectName = $locale === 'ar' ? (string) $row['subject_name_ar'] : (string) $row['subject_name_en'];
              $gradeName = $locale === 'ar' ? (string) $row['grade_name_ar'] : (string) $row['grade_name_en'];
              $percent = $row['coverage'];
              $tone = $percent === null ? 'secondary' : ($percent >= 100 ? 'success' : ($row['delayed'] ? 'danger' : 'warning'));
              $statusTone = ['draft' => 'text-bg-light border', 'approved' => 'text-bg-success', 'archived' => 'text-bg-secondary'][$row['status']] ?? 'text-bg-light border';
              ?>
              <tr>
                <td>
                  <a class="fw-semibold text-decoration-none" href="/curriculum/<?= (int) $row['id'] ?>">
                    <?= e($subjectName) ?>
                  </a>
                  <?php if (!empty($row['title'])): ?>
                    <div class="small text-muted" dir="auto"><?= e((string) $row['title']) ?></div>
                  <?php endif; ?>
                </td>
                <td><?= e($gradeName) ?></td>
                <td><?= e((int) $row['term_no'] === 0 ? __('curriculum.term.year') : __('curriculum.term.' . (int) $row['term_no'])) ?></td>
                <td class="text-end"><?= (int) $row['lesson_count'] ?><span class="text-muted small"> / <?= (int) $row['unit_count'] ?> <?= e(__('curriculum.units')) ?></span></td>
                <td>
                  <div class="d-flex align-items-center gap-2">
                    <div class="progress flex-grow-1" style="height: 6px" role="progressbar"
                         aria-valuenow="<?= (int) ($percent ?? 0) ?>" aria-valuemin="0" aria-valuemax="100"
                         aria-label="<?= e(__('curriculum.coverage')) ?>">
                      <div class="progress-bar bg-<?= e($tone) ?>" style="width: <?= (int) ($percent ?? 0) ?>%"></div>
                    </div>
                    <span class="small text-muted" dir="ltr"><?= $percent === null ? '—' : (int) $percent . '%' ?></span>
                  </div>
                  <?php if ($row['delayed']): ?>
                    <span class="badge text-bg-danger mt-1"><?= e(__('curriculum.delayed')) ?></span>
                  <?php endif; ?>
                </td>
                <td><span class="badge <?= e($statusTone) ?>"><?= e(__('curriculum.status.' . $row['status'])) ?></span></td>
                <td class="text-end">
                  <a class="btn btn-sm btn-outline-secondary" href="/curriculum/<?= (int) $row['id'] ?>">
                    <?= e(__('common.view')) ?>
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <?php if ($canApprove && $filters['status'] === 'draft' && $rows !== []): ?>
      <p class="small text-muted mt-3 mb-0"><?= e(__('curriculum.approval_hint')) ?></p>
    <?php endif; ?>
  <?php endif; ?>
<?php endif; ?>
