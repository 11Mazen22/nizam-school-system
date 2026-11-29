<?php
/**
 * Academic support / intervention plans for the active year.
 *
 * @var bool $hasActiveYear
 * @var list<array<string,mixed>> $rows
 * @var array{counts:array<string,int>,overdue:int,active:int}|null $summary
 * @var list<array<string,mixed>> $classes
 * @var list<string> $reasons
 * @var list<string> $statuses
 * @var string $activeStatus
 * @var string $activeReason
 * @var int|null $activeClass
 */
$pageTitle = __('interventions.title');
$activeNav = 'interventions';
$pageSubtitle = __('interventions.subtitle');
$canManage = hasPermission('welfare.manage');

ob_start(); ?>
<?php if ($canManage): ?>
  <a href="/interventions/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('plus') ?>
    <span><?= e(__('interventions.new')) ?></span>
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
    <span class="badge text-bg-light border"><?= e(__('interventions.total')) ?>: <?= (int) ($summary['counts']['open'] + $summary['counts']['monitoring'] + $summary['counts']['achieved'] + $summary['counts']['closed']) ?></span>
    <span class="badge text-bg-primary"><?= e(__('interventions.status_open')) ?>: <?= (int) $summary['counts']['open'] ?></span>
    <span class="badge text-bg-info"><?= e(__('interventions.status_monitoring')) ?>: <?= (int) $summary['counts']['monitoring'] ?></span>
    <span class="badge text-bg-success"><?= e(__('interventions.status_achieved')) ?>: <?= (int) $summary['counts']['achieved'] ?></span>
    <?php if ((int) $summary['overdue'] > 0): ?>
      <span class="badge text-bg-warning"><?= e(__('interventions.overdue')) ?>: <?= (int) $summary['overdue'] ?></span>
    <?php endif; ?>
  </div>

  <form method="get" action="/interventions" class="n-filter-panel no-print">
    <div class="n-filter-row">
      <div class="n-filter-field">
        <label class="visually-hidden" for="interventionStatus"><?= e(__('interventions.status')) ?></label>
        <select id="interventionStatus" name="status" class="form-select">
          <option value=""><?= e(__('interventions.filter_all_statuses')) ?></option>
          <?php foreach ($statuses as $status): ?>
            <option value="<?= e($status) ?>" <?= $activeStatus === $status ? 'selected' : '' ?>>
              <?= e(__('interventions.status_' . $status)) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="n-filter-field">
        <label class="visually-hidden" for="interventionReason"><?= e(__('interventions.reason')) ?></label>
        <select id="interventionReason" name="reason" class="form-select">
          <option value=""><?= e(__('interventions.filter_all_reasons')) ?></option>
          <?php foreach ($reasons as $reason): ?>
            <option value="<?= e($reason) ?>" <?= $activeReason === $reason ? 'selected' : '' ?>>
              <?= e(__('interventions.reason_' . $reason)) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="n-filter-field">
        <label class="visually-hidden" for="interventionClass"><?= e(__('classes.class')) ?></label>
        <select id="interventionClass" name="class_id" class="form-select">
          <option value=""><?= e(__('homework.filter_all_classes')) ?></option>
          <?php foreach ($classes as $class): ?>
            <option value="<?= (int) $class['id'] ?>" <?= $activeClass === (int) $class['id'] ? 'selected' : '' ?>>
              <?= e((string) $class['name']) ?> — <?= e(currentLocale() === 'ar' ? (string) $class['grade_name_ar'] : (string) $class['grade_name_en']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="n-filter-actions">
        <button type="submit" class="btn btn-outline-primary"><?= icon('search') ?><span><?= e(__('common.filter')) ?></span></button>
        <a href="/interventions" class="btn btn-light"><?= e(__('homework.filter_reset')) ?></a>
      </div>
    </div>
  </form>

  <?php if ($rows === []): ?>
    <div class="n-empty-state">
      <div class="n-empty-icon"><?= icon('shield', 'n-icon-xl') ?></div>
      <h2 class="n-empty-title"><?= e(__('interventions.empty')) ?></h2>
      <p class="n-empty-description"><?= e(__('interventions.empty_hint')) ?></p>
      <?php if ($canManage): ?>
        <a href="/interventions/create" class="btn btn-primary mt-2"><?= icon('plus') ?><?= e(__('interventions.new')) ?></a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="n-data-panel">
      <div class="table-responsive">
        <table class="table table-hover align-middle n-table-stack mb-0">
          <thead>
            <tr>
              <th><?= e(__('interventions.student')) ?></th>
              <th><?= e(__('interventions.reason')) ?></th>
              <th><?= e(__('interventions.target')) ?></th>
              <th><?= e(__('interventions.owner')) ?></th>
              <th><?= e(__('interventions.review_on')) ?></th>
              <th><?= e(__('interventions.status')) ?></th>
              <th class="text-end"><?= e(__('common.actions')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row): ?>
              <?php
                $id = (int) $row['id'];
                $badge = match ((string) $row['status']) {
                    'open' => 'primary',
                    'monitoring' => 'info',
                    'achieved' => 'success',
                    default => 'secondary',
                };
              ?>
              <tr>
                <td data-label="<?= e(__('interventions.student')) ?>">
                  <a href="/interventions/<?= $id ?>" class="fw-semibold text-decoration-none"><?= e((string) $row['full_name']) ?></a>
                  <div class="small text-muted">
                    <span class="font-monospace" dir="ltr"><?= e((string) $row['student_code']) ?></span>
                    <?php if (!empty($row['class_name'])): ?> · <?= e((string) $row['class_name']) ?><?php endif; ?>
                  </div>
                </td>
                <td data-label="<?= e(__('interventions.reason')) ?>">
                  <span class="badge text-bg-light border"><?= e(__('interventions.reason_' . (string) $row['reason'])) ?></span>
                  <?php if (!empty($row['subject_en'])): ?>
                    <div class="small text-muted"><?= e(currentLocale() === 'ar' ? (string) $row['subject_ar'] : (string) $row['subject_en']) ?></div>
                  <?php endif; ?>
                </td>
                <td data-label="<?= e(__('interventions.target')) ?>" class="small"><?= e((string) $row['target']) ?></td>
                <td data-label="<?= e(__('interventions.owner')) ?>" class="small"><?= e((string) ($row['owner_name'] ?? '—')) ?></td>
                <td data-label="<?= e(__('interventions.review_on')) ?>">
                  <?php if ($row['review_on'] === null): ?>
                    <span class="text-muted">—</span>
                  <?php else: ?>
                    <span dir="ltr"><?= e((string) $row['review_on']) ?></span>
                    <?php if ($row['review_overdue']): ?>
                      <div><span class="badge text-bg-warning"><?= e(__('interventions.overdue')) ?></span></div>
                    <?php endif; ?>
                  <?php endif; ?>
                </td>
                <td data-label="<?= e(__('interventions.status')) ?>">
                  <span class="badge text-bg-<?= $badge ?>"><?= e(__('interventions.status_' . (string) $row['status'])) ?></span>
                  <div class="small text-muted"><?= (int) $row['update_count'] ?> <?= e(__('interventions.follow_ups')) ?></div>
                </td>
                <td data-label="<?= e(__('common.actions')) ?>" class="text-end">
                  <a href="/interventions/<?= $id ?>" class="btn btn-sm btn-outline-primary"><?= e(__('interventions.open_plan')) ?></a>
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
