<?php
/**
 * Baccalaureate readiness roster.
 *
 * One row per actively enrolled Baccalaureate student. The requirement column
 * is the whole point: it shows recorded/expected for every component instead
 * of a single unexplained percentage.
 *
 * @var bool  $hasActiveYear
 * @var list<array<string,mixed>> $classes
 * @var list<array<string,mixed>> $rows
 * @var array<string,int|float|null> $summary
 * @var int|null $requiredPercent
 * @var list<array<string,mixed>> $policies
 * @var int   $activeClass
 * @var string $q
 */
$pageTitle = __('baccalaureate.title');
$activeNav = 'baccalaureate';
$pageSubtitle = __('baccalaureate.subtitle');

$statusTone = static fn (string $status): string => match ($status) {
    'eligible' => 'success',
    'not_eligible' => 'danger',
    'pending' => 'warning',
    default => 'secondary',
};
$statusLabel = static fn (string $status): string => __($status === 'eligible'
    ? 'baccalaureate.status_eligible'
    : ($status === 'not_eligible'
        ? 'baccalaureate.status_not_eligible'
        : ($status === 'pending' ? 'baccalaureate.status_pending' : 'baccalaureate.status_not_applicable')));

/** Policy component keys with a translated label; anything else prints its raw key. */
$knownComponents = [
    'project' => true,
    'weekly_assessment' => true,
    'homework_classwork' => true,
    'behavior_attendance' => true,
    'first_monthly_assessment' => true,
    'second_monthly_assessment' => true,
];

ob_start(); ?>
<?php if ($classes !== []): ?>
  <div class="d-flex flex-wrap gap-2">
    <a href="/assessments/weekly" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
      <?= icon('clipboard-check') ?>
      <span><?= e(__('nav.assessments')) ?></span>
    </a>
    <?php if ($activeClass > 0): ?>
      <?php
      $docKey = 'baccalaureate-readiness';
      $docParams = ['class_id' => (string) $activeClass];
      $docCompact = true;
      require dirname(__DIR__) . '/partials/export-menu.php';
      ?>
    <?php endif; ?>
  </div>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php if (!$hasActiveYear): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('calendar', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('classes.no_active_year_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('baccalaureate.no_active_year')) ?></p>
  </div>
<?php elseif ($classes === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('graduation-cap', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('baccalaureate.no_classes_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('baccalaureate.no_classes_text')) ?></p>
    <a href="/classes" class="btn btn-outline-secondary mt-2"><?= icon('chalkboard') ?><?= e(__('classes.title')) ?></a>
  </div>
<?php else: ?>
  <div class="d-flex flex-wrap gap-2 mb-3">
    <span class="badge text-bg-light border"><?= e(__('baccalaureate.total')) ?>: <?= (int) $summary['total'] ?></span>
    <span class="badge text-bg-success"><?= e(__('baccalaureate.eligible')) ?>: <?= (int) $summary['eligible'] ?></span>
    <span class="badge text-bg-danger"><?= e(__('baccalaureate.not_eligible')) ?>: <?= (int) $summary['not_eligible'] ?></span>
    <span class="badge text-bg-warning"><?= e(__('baccalaureate.pending')) ?>: <?= (int) $summary['pending'] ?></span>
    <?php if ($summary['eligible_percent'] !== null): ?>
      <span class="badge text-bg-light border"><?= e(__('baccalaureate.eligible_percent')) ?>: <span dir="ltr"><?= number_format((float) $summary['eligible_percent'], 1) ?>%</span></span>
    <?php endif; ?>
    <?php if ((int) ($summary['not_applicable'] ?? 0) > 0): ?>
      <span class="badge text-bg-secondary"><?= e(__('baccalaureate.not_applicable')) ?>: <?= (int) $summary['not_applicable'] ?></span>
    <?php endif; ?>
    <?php if ($requiredPercent !== null): ?>
      <span class="badge text-bg-light border"><?= e(__('baccalaureate.required_threshold')) ?>: <span dir="ltr"><?= (int) $requiredPercent ?>%</span></span>
    <?php endif; ?>
  </div>
  <p class="small text-muted mt-2 mb-0"><?= e(__('baccalaureate.rule_explain')) ?></p>

  <form method="get" action="/baccalaureate" class="n-filter-panel no-print">
    <div class="n-filter-row">
      <div class="n-filter-field">
        <label class="visually-hidden" for="bacClass"><?= e(__('baccalaureate.class')) ?></label>
        <select id="bacClass" name="class_id" class="form-select">
          <option value="0"><?= e(__('baccalaureate.all_classes')) ?></option>
          <?php foreach ($classes as $class): ?>
            <option value="<?= (int) $class['id'] ?>" <?= $activeClass === (int) $class['id'] ? 'selected' : '' ?>>
              <?= e((string) $class['name']) ?> — <?= e(currentLocale() === 'ar' ? (string) $class['pathway_label_ar'] : (string) $class['pathway_en']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="n-filter-field n-search-field">
        <?= icon('search') ?>
        <label class="visually-hidden" for="bacSearch"><?= e(__('common.search')) ?></label>
        <input id="bacSearch" type="search" class="form-control" name="q" value="<?= e($q) ?>"
               placeholder="<?= e(__('students.full_name')) ?>" autocomplete="off">
      </div>
      <button type="submit" class="btn btn-primary"><?= icon('filter') ?><?= e(__('common.filter')) ?></button>
    </div>
  </form>

  <?php if ($rows === []): ?>
    <div class="n-empty-state">
      <div class="n-empty-icon"><?= icon('users', 'n-icon-xl') ?></div>
      <h2 class="n-empty-title"><?= e(__('baccalaureate.no_students_title')) ?></h2>
      <p class="n-empty-description"><?= e(__('baccalaureate.no_students_text')) ?></p>
    </div>
  <?php else: ?>
    <div class="card">
      <div class="card-header d-flex align-items-center gap-2">
        <?= icon('graduation-cap') ?>
        <strong><?= e(__('baccalaureate.title')) ?></strong>
        <span class="badge text-bg-light border ms-auto"><?= count($rows) ?></span>
      </div>
      <div class="table-responsive">
        <table class="table align-middle mb-0 n-table-stack">
          <thead class="table-light">
            <tr>
              <th><?= e(__('baccalaureate.student')) ?></th>
              <th><?= e(__('baccalaureate.class')) ?></th>
              <th><?= e(__('baccalaureate.pathway')) ?></th>
              <th><?= e(__('baccalaureate.requirements')) ?></th>
              <th><?= e(__('baccalaureate.eligibility')) ?></th>
              <th><?= e(__('common.actions')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row): ?>
              <tr>
                <td data-label="<?= e(__('baccalaureate.student')) ?>">
                  <strong class="d-block"><?= e((string) $row['full_name']) ?></strong>
                  <small class="text-muted mono" dir="ltr"><?= e((string) $row['student_code']) ?></small>
                </td>
                <td data-label="<?= e(__('baccalaureate.class')) ?>">
                  <span class="fw-semibold"><?= e((string) $row['class_name']) ?></span>
                  <small class="d-block text-muted"><?= e(currentLocale() === 'ar' ? (string) $row['grade_ar'] : (string) $row['grade_en']) ?></small>
                </td>
                <td data-label="<?= e(__('baccalaureate.pathway')) ?>">
                  <span class="small"><?= e(currentLocale() === 'ar' ? (string) $row['pathway_ar'] : (string) $row['pathway_en']) ?></span>
                  <small class="d-block text-muted"><?= e((string) $row['class_pathway']) ?></small>
                </td>
                <td data-label="<?= e(__('baccalaureate.requirements')) ?>">
                  <?php if (!$row['year_work_enabled']): ?>
                    <span class="badge text-bg-secondary"><?= e(__('baccalaureate.status_not_applicable')) ?></span>
                  <?php else: ?>
                  <div class="d-flex flex-wrap gap-1 n-req-badges">
                    <?php foreach ((array) $row['component_keys'] as $key): ?>
                      <?php $component = $row['components'][$key] ?? null; ?>
                      <?php if ($component === null): continue; endif; ?>
                      <?php
                        $tone = $component['status'] === 'met' ? 'success'
                          : ($component['status'] === 'short' ? 'danger' : 'secondary');
                      ?>
                      <span class="badge text-bg-<?= $tone ?>" title="<?= e(__('baccalaureate.component_' . $key)) ?>">
                        <?= e(__('baccalaureate.component_' . $key)) ?>:
                        <?php if ($component['expected'] === 0): ?>
                          <?= e(__('baccalaureate.component_not_scheduled')) ?>
                        <?php else: ?>
                          <span dir="ltr"><?= (int) $component['recorded'] ?>/<?= (int) $component['expected'] ?> · <?= (int) $component['percent'] ?>%</span>
                        <?php endif; ?>
                      </span>
                    <?php endforeach; ?>
                  </div>
                  <?php endif; ?>
                </td>
                <td data-label="<?= e(__('baccalaureate.eligibility')) ?>">
                  <span class="badge text-bg-<?= e($statusTone((string) $row['eligibility'])) ?>">
                    <?= e($statusLabel((string) $row['eligibility'])) ?>
                  </span>
                  <?php if ((int) ($row['subject_scheduled_count'] ?? 0) > 0): ?>
                    <small class="d-block text-muted mt-1">
                      <?= e(__('baccalaureate.rule_subjects', [
                          'met' => (string) $row['subject_met_count'],
                          'scheduled' => (string) $row['subject_scheduled_count'],
                      ])) ?>
                    </small>
                  <?php else: ?>
                    <small class="d-block text-muted mt-1"><?= e(__('baccalaureate.rule_empty')) ?></small>
                  <?php endif; ?>
                  <?php if (($row['subject_short'] ?? []) !== []): ?>
                    <small class="d-block text-danger-emphasis mt-1">
                      <?= e(__('baccalaureate.rule_short_subjects', [
                          'subjects' => implode('، ', array_map('strval', (array) $row['subject_short'])),
                      ])) ?>
                    </small>
                  <?php endif; ?>
                </td>
                <td data-label="<?= e(__('common.actions')) ?>">
                  <a href="/baccalaureate/<?= (int) $row['student_id'] ?>" class="btn btn-sm btn-outline-secondary">
                    <?= icon('file-text') ?> <?= e(__('baccalaureate.open')) ?>
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($policies !== []): ?>
    <section class="card mt-4">
      <div class="card-header d-flex align-items-center gap-2">
        <?= icon('chart') ?>
        <strong><?= e(__('baccalaureate.weights_title')) ?></strong>
      </div>
      <div class="card-body">
        <?php foreach ($policies as $policy): ?>
          <?php if (count($policies) > 1): ?>
            <p class="small fw-semibold mb-1"><?= e(currentLocale() === 'ar' ? (string) $policy['grade_ar'] : (string) $policy['grade_en']) ?></p>
          <?php endif; ?>
          <?php if (!$policy['year_work_enabled']): ?>
            <p class="small text-muted mb-2"><?= e(__('baccalaureate.explain_not_applicable')) ?></p>
            <?php continue; ?>
          <?php endif; ?>
          <?php if ((string) $policy['policy_source'] !== ''): ?>
            <p class="small text-muted mb-2"><?= e(__('baccalaureate.policy_decree')) ?></p>
          <?php endif; ?>
          <div class="d-flex flex-wrap gap-2 mb-2">
            <?php foreach ((array) $policy['weights'] as $key => $weight): ?>
              <?php if ((int) $weight <= 0) { continue; } ?>
              <span class="badge text-bg-light border">
                <?= e(isset($knownComponents[$key])
                    ? __('baccalaureate.component_' . $key)
                    : $key) ?>: <span dir="ltr"><?= (int) $weight ?>%</span>
              </span>
            <?php endforeach; ?>
            <span class="badge text-bg-light border">
              <?= e(__('baccalaureate.required_threshold')) ?>: <span dir="ltr"><?= (int) $policy['completion_percent'] ?>%</span>
            </span>
          </div>
          <?php if ((array) $policy['unmeasured'] !== []): ?>
            <p class="small text-warning-emphasis mb-2">
              <?= e(__('baccalaureate.policy_unmeasured', ['components' => implode(', ', array_map('strval', (array) $policy['unmeasured']))])) ?>
            </p>
          <?php endif; ?>
        <?php endforeach; ?>
        <p class="text-muted small mb-0"><?= e(__('baccalaureate.weights_note')) ?></p>
      </div>
    </section>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
