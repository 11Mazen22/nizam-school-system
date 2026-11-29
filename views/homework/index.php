<?php
/**
 * Homework for the active academic year.
 *
 * @var list<array<string,mixed>> $records
 * @var bool $hasActiveYear
 * @var list<array<string,mixed>> $classes
 * @var list<array<string,mixed>> $subjects
 * @var int|null $activeClass
 * @var int|null $activeSubject
 * @var string $activeStatus
 * @var array{draft:int,published:int,closed:int} $counts
 * @var list<array<string,mixed>> $attention
 * @var list<array<string,mixed>> $workload
 * @var int $workloadWeeks
 */
$pageTitle = __('homework.title');
$activeNav = 'homework';
$pageSubtitle = __('homework.subtitle');
$canManage = hasPermission('homework.manage');

ob_start(); ?>
<?php if ($canManage): ?>
  <a href="/homework/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('plus') ?>
    <span><?= e(__('homework.new')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php if (!$hasActiveYear): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('calendar', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('classes.no_active_year_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('classes.no_active_year')) ?></p>
  </div>
<?php else: ?>
  <div class="d-flex flex-wrap gap-2 mb-3">
    <span class="badge text-bg-light border"><?= e(__('homework.record_count')) ?>: <?= count($records) ?></span>
    <span class="badge text-bg-secondary"><?= e(__('homework.status_draft')) ?>: <?= (int) $counts['draft'] ?></span>
    <span class="badge text-bg-success"><?= e(__('homework.status_published')) ?>: <?= (int) $counts['published'] ?></span>
    <span class="badge text-bg-dark"><?= e(__('homework.status_closed')) ?>: <?= (int) $counts['closed'] ?></span>
  </div>

  <?php if ($attention !== []): ?>
    <section class="card mb-3" aria-labelledby="homework-attention-title">
      <div class="card-header">
        <?= icon('alert-triangle') ?>
        <span id="homework-attention-title"><?= e(__('homework.attention_title')) ?></span>
        <span class="badge text-bg-warning ms-auto"><?= count($attention) ?></span>
      </div>
      <div class="card-body py-2">
        <div class="small text-muted mb-2"><?= e(__('homework.attention_hint')) ?></div>
        <ul class="list-unstyled mb-0">
          <?php foreach ($attention as $item): ?>
            <li class="py-1 border-bottom d-flex flex-wrap justify-content-between align-items-center gap-2">
              <a href="/homework/<?= (int) $item['id'] ?>" class="small fw-semibold text-decoration-none">
                <?= e((string) $item['title']) ?>
              </a>
              <span class="small text-muted"><?= e((string) $item['class_name']) ?></span>
              <span class="small" dir="ltr"><?= e((string) $item['due_on']) ?></span>
              <span class="badge text-bg-warning"><?= (int) $item['unreviewed'] ?> <?= e(__('homework.unreviewed')) ?></span>
              <span class="badge text-bg-light border"><?= (int) $item['days_overdue'] ?> <?= e(__('homework.days_overdue')) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </section>
  <?php endif; ?>

  <?php if ($workload !== []): ?>
    <section class="card mb-3" aria-labelledby="homework-workload-title">
      <div class="card-header">
        <?= icon('chart') ?>
        <span id="homework-workload-title"><?= e(__('homework.workload_title')) ?></span>
        <span class="badge text-bg-light border ms-auto"><?= e(__('homework.workload_window', ['weeks' => (string) $workloadWeeks])) ?></span>
      </div>
      <div class="card-body py-2">
        <div class="small text-muted mb-2"><?= e(__('homework.workload_hint', ['day' => (string) \App\Services\HomeworkService::WORKLOAD_CLUSTER_DAY, 'week' => (string) \App\Services\HomeworkService::WORKLOAD_HEAVY_WEEK])) ?></div>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead>
              <tr>
                <th scope="col"><?= e(__('homework.class')) ?></th>
                <th scope="col"><?= e(__('homework.workload_total')) ?></th>
                <th scope="col"><?= e(__('homework.workload_per_week')) ?></th>
                <th scope="col"><?= e(__('homework.workload_signals')) ?></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($workload as $row): ?>
                <tr>
                  <td data-label="<?= e(__('homework.class')) ?>">
                    <a href="/homework?class_id=<?= (int) $row['class_id'] ?>" class="text-decoration-none"><?= e((string) $row['class_name']) ?></a>
                  </td>
                  <td data-label="<?= e(__('homework.workload_total')) ?>" dir="ltr"><?= (int) $row['total'] ?></td>
                  <td data-label="<?= e(__('homework.workload_per_week')) ?>" dir="ltr"><?= e((string) $row['per_week']) ?></td>
                  <td data-label="<?= e(__('homework.workload_signals')) ?>">
                    <?php if (in_array('collision', $row['flags'], true)): ?>
                      <span class="badge text-bg-warning"><?= e(__('homework.workload_collision', ['count' => (string) $row['worst_day_count'], 'date' => (string) $row['worst_day']])) ?></span>
                    <?php endif; ?>
                    <?php if (in_array('heavy_week', $row['flags'], true)): ?>
                      <span class="badge text-bg-danger"><?= e(__('homework.workload_heavy', ['weeks' => (string) count($row['heavy_weeks'])])) ?></span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>
  <?php endif; ?>

  <form method="get" action="/homework" class="n-filter-panel no-print">
    <div class="n-filter-row">
      <div class="n-filter-field">
        <label class="visually-hidden" for="homeworkClass"><?= e(__('homework.class')) ?></label>
        <select id="homeworkClass" name="class_id" class="form-select">
          <option value=""><?= e(__('homework.filter_all_classes')) ?></option>
          <?php foreach ($classes as $class): ?>
            <option value="<?= (int) $class['id'] ?>" <?= $activeClass === (int) $class['id'] ? 'selected' : '' ?>>
              <?= e((string) $class['name']) ?> — <?= e(currentLocale() === 'ar' ? (string) $class['grade_name_ar'] : (string) $class['grade_name_en']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="n-filter-field">
        <label class="visually-hidden" for="homeworkSubject"><?= e(__('homework.subject')) ?></label>
        <select id="homeworkSubject" name="subject_id" class="form-select">
          <option value=""><?= e(__('homework.filter_all_subjects')) ?></option>
          <?php foreach ($subjects as $subject): ?>
            <option value="<?= (int) $subject['id'] ?>" <?= $activeSubject === (int) $subject['id'] ? 'selected' : '' ?>>
              <?= e(currentLocale() === 'ar' ? (string) $subject['name_ar'] : (string) $subject['name_en']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="n-filter-field">
        <label class="visually-hidden" for="homeworkStatus"><?= e(__('homework.status')) ?></label>
        <select id="homeworkStatus" name="status" class="form-select">
          <option value=""><?= e(__('homework.filter_all_statuses')) ?></option>
          <?php foreach (['draft', 'published', 'closed'] as $status): ?>
            <option value="<?= e($status) ?>" <?= $activeStatus === $status ? 'selected' : '' ?>>
              <?= e(__('homework.status_' . $status)) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="n-filter-actions">
        <button type="submit" class="btn btn-outline-primary"><?= icon('search') ?><span><?= e(__('common.filter')) ?></span></button>
        <a href="/homework" class="btn btn-light"><?= e(__('homework.filter_reset')) ?></a>
      </div>
    </div>
  </form>

  <?php if ($records === []): ?>
    <div class="n-empty-state">
      <div class="n-empty-icon"><?= icon('clipboard-list', 'n-icon-xl') ?></div>
      <h2 class="n-empty-title"><?= e(__('homework.no_records')) ?></h2>
      <p class="n-empty-description"><?= e(__('homework.no_records_hint')) ?></p>
      <?php if ($canManage): ?>
        <a href="/homework/create" class="btn btn-primary mt-2"><?= icon('plus') ?><?= e(__('homework.new')) ?></a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="n-data-panel">
      <div class="table-responsive">
        <table class="table table-hover align-middle n-table-stack mb-0">
          <thead>
            <tr>
              <th><?= e(__('homework.column_title')) ?></th>
              <th><?= e(__('homework.class')) ?></th>
              <th><?= e(__('homework.subject')) ?></th>
              <th><?= e(__('homework.due')) ?></th>
              <th><?= e(__('homework.status')) ?></th>
              <th><?= e(__('homework.entered')) ?></th>
              <th class="text-end"><?= e(__('common.actions')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($records as $record): ?>
              <?php
                $id = (int) $record['id'];
                $badge = ['draft' => 'secondary', 'published' => 'success', 'closed' => 'dark'][(string) $record['status']] ?? 'light';
                $expected = (int) $record['expected_count'];
                $entered = (int) $record['entered_count'];
              ?>
              <tr>
                <td data-label="<?= e(__('homework.column_title')) ?>">
                  <a href="/homework/<?= $id ?>" class="fw-semibold text-decoration-none"><?= e((string) $record['title']) ?></a>
                  <div class="small text-muted"><?= e(__('homework.type_' . (string) $record['homework_type'])) ?><?php if (!empty($record['teacher_name'])): ?> · <?= e((string) $record['teacher_name']) ?><?php endif; ?></div>
                </td>
                <td data-label="<?= e(__('homework.class')) ?>">
                  <?= e((string) $record['class_name']) ?>
                  <div class="small text-muted"><?= e(currentLocale() === 'ar' ? (string) $record['grade_name_ar'] : (string) $record['grade_name_en']) ?></div>
                </td>
                <td data-label="<?= e(__('homework.subject')) ?>"><?= e(currentLocale() === 'ar' ? (string) $record['subject_ar'] : (string) $record['subject_en']) ?></td>
                <td data-label="<?= e(__('homework.due')) ?>">
                  <span dir="ltr"><?= e((string) $record['due_on']) ?></span>
                  <div class="small text-muted"><?= e(__('homework.assigned')) ?>: <span dir="ltr"><?= e((string) $record['assigned_on']) ?></span></div>
                </td>
                <td data-label="<?= e(__('homework.status')) ?>">
                  <span class="badge text-bg-<?= $badge ?>"><?= e(__('homework.status_' . (string) $record['status'])) ?></span>
                </td>
                <td data-label="<?= e(__('homework.entered')) ?>">
                  <span dir="ltr"><?= $entered ?> / <?= $expected ?></span>
                </td>
                <td data-label="<?= e(__('common.actions')) ?>" class="text-end">
                  <a href="/homework/<?= $id ?>" class="btn btn-sm btn-outline-primary"><?= e(__('homework.open')) ?></a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
