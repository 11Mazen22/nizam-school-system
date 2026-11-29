<?php
/**
 * Classroom-performance rubrics: the configured rubrics and the observations
 * recorded against them. This is not the marks screen.
 *
 * @var bool $hasActiveYear
 * @var list<array<string,mixed>> $templates
 * @var list<array<string,mixed>> $observations
 * @var list<array<string,mixed>> $classes
 * @var list<array<string,mixed>> $subjects
 * @var int|null $activeClass
 * @var int|null $activeRubric
 * @var bool $canManage
 */
$pageTitle = __('rubrics.title');
$activeNav = 'rubrics';
$pageSubtitle = __('rubrics.subtitle');

ob_start(); ?>
<?php if ($canManage): ?>
  <a href="/rubrics/create" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
    <?= icon('plus') ?>
    <span><?= e(__('rubrics.new')) ?></span>
  </a>
  <a href="/rubrics/observe" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('clipboard-check') ?>
    <span><?= e(__('rubrics.new_observation')) ?></span>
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
  <div class="alert alert-info d-flex gap-2 align-items-start" role="status">
    <?= icon('info-circle', 'n-icon-lg flex-shrink-0') ?>
    <div class="small"><?= e(__('rubrics.not_grades_note')) ?></div>
  </div>

  <h2 class="h5 mt-4 mb-3"><?= e(__('rubrics.templates_title')) ?></h2>
  <?php if ($templates === []): ?>
    <div class="n-empty-state">
      <div class="n-empty-icon"><?= icon('clipboard-check', 'n-icon-xl') ?></div>
      <h2 class="n-empty-title"><?= e(__('rubrics.empty_templates')) ?></h2>
      <p class="n-empty-description"><?= e(__('rubrics.empty_templates_hint')) ?></p>
      <?php if ($canManage): ?>
        <a href="/rubrics/create" class="btn btn-primary mt-2"><?= icon('plus') ?><?= e(__('rubrics.new')) ?></a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="n-data-panel">
      <div class="table-responsive">
        <table class="table table-hover align-middle n-table-stack mb-0">
          <thead>
            <tr>
              <th><?= e(__('rubrics.name')) ?></th>
              <th><?= e(__('rubrics.subject')) ?></th>
              <th><?= e(__('rubrics.criteria')) ?></th>
              <th><?= e(__('rubrics.observations')) ?></th>
              <th><?= e(__('rubrics.state')) ?></th>
              <th class="text-end"><?= e(__('common.actions')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($templates as $template): ?>
              <?php $tid = (int) $template['id']; ?>
              <tr id="rubric-<?= $tid ?>">
                <td data-label="<?= e(__('rubrics.name')) ?>">
                  <span class="fw-semibold"><?= e(currentLocale() === 'ar' ? (string) $template['name_ar'] : (string) $template['name_en']) ?></span>
                  <?php if (!empty($template['grade_name_en'])): ?>
                    <div class="small text-muted"><?= e(currentLocale() === 'ar' ? (string) $template['grade_name_ar'] : (string) $template['grade_name_en']) ?></div>
                  <?php endif; ?>
                </td>
                <td data-label="<?= e(__('rubrics.subject')) ?>" class="small">
                  <?= $template['subject_id'] === null ? '—' : e(currentLocale() === 'ar' ? (string) $template['subject_ar'] : (string) $template['subject_en']) ?>
                </td>
                <td data-label="<?= e(__('rubrics.criteria')) ?>" dir="ltr"><?= (int) $template['criteria_count'] ?></td>
                <td data-label="<?= e(__('rubrics.observations')) ?>" dir="ltr"><?= (int) $template['observation_count'] ?></td>
                <td data-label="<?= e(__('rubrics.state')) ?>">
                  <?php if ((int) $template['is_active'] === 1): ?>
                    <span class="badge text-bg-success"><?= e(__('rubrics.active')) ?></span>
                  <?php else: ?>
                    <span class="badge text-bg-secondary"><?= e(__('rubrics.archived_state')) ?></span>
                  <?php endif; ?>
                </td>
                <td data-label="<?= e(__('common.actions')) ?>" class="text-end">
                  <?php if ($canManage && (int) $template['is_active'] === 1): ?>
                    <form method="post" action="/rubrics/<?= $tid ?>/archive" class="d-inline">
                      <?= \App\Middleware\CsrfMiddleware::field() ?>
                      <button type="submit" class="btn btn-sm btn-ghost"><?= icon('lock') ?><?= e(__('rubrics.archive')) ?></button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>

  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-5 mb-3">
    <h2 class="h5 mb-0"><?= e(__('rubrics.observations_title')) ?></h2>
    <form method="get" action="/rubrics" class="d-flex flex-wrap gap-2 no-print">
      <label class="visually-hidden" for="rubricFilterClass"><?= e(__('classes.class')) ?></label>
      <select id="rubricFilterClass" name="class_id" class="form-select form-select-sm">
        <option value=""><?= e(__('homework.filter_all_classes')) ?></option>
        <?php foreach ($classes as $class): ?>
          <option value="<?= (int) $class['id'] ?>" <?= $activeClass === (int) $class['id'] ? 'selected' : '' ?>>
            <?= e((string) $class['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <label class="visually-hidden" for="rubricFilterRubric"><?= e(__('rubrics.name')) ?></label>
      <select id="rubricFilterRubric" name="rubric_id" class="form-select form-select-sm">
        <option value=""><?= e(__('rubrics.all_rubrics')) ?></option>
        <?php foreach ($templates as $template): ?>
          <option value="<?= (int) $template['id'] ?>" <?= $activeRubric === (int) $template['id'] ? 'selected' : '' ?>>
            <?= e(currentLocale() === 'ar' ? (string) $template['name_ar'] : (string) $template['name_en']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-sm btn-outline-primary"><?= icon('search') ?><span><?= e(__('common.filter')) ?></span></button>
      <a href="/rubrics" class="btn btn-sm btn-light"><?= e(__('homework.filter_reset')) ?></a>
    </form>
  </div>

  <?php if ($observations === []): ?>
    <p class="text-muted small"><?= e(__('rubrics.empty_observations')) ?></p>
  <?php else: ?>
    <div class="n-data-panel">
      <div class="table-responsive">
        <table class="table table-hover align-middle n-table-stack mb-0">
          <thead>
            <tr>
              <th><?= e(__('rubrics.observed_on')) ?></th>
              <th><?= e(__('rubrics.name')) ?></th>
              <th><?= e(__('classes.class')) ?></th>
              <th><?= e(__('rubrics.observer')) ?></th>
              <th><?= e(__('rubrics.average')) ?></th>
              <th><?= e(__('rubrics.state')) ?></th>
              <th class="text-end"><?= e(__('common.actions')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($observations as $row): ?>
              <tr>
                <td data-label="<?= e(__('rubrics.observed_on')) ?>" dir="ltr"><?= e((string) $row['observed_on']) ?></td>
                <td data-label="<?= e(__('rubrics.name')) ?>">
                  <?= e(currentLocale() === 'ar' ? (string) $row['rubric_ar'] : (string) $row['rubric_en']) ?>
                  <?php if (!empty($row['subject_en'])): ?>
                    <div class="small text-muted"><?= e(currentLocale() === 'ar' ? (string) $row['subject_ar'] : (string) $row['subject_en']) ?></div>
                  <?php endif; ?>
                </td>
                <td data-label="<?= e(__('classes.class')) ?>"><?= e((string) $row['class_name']) ?></td>
                <td data-label="<?= e(__('rubrics.observer')) ?>" class="small"><?= e((string) ($row['observer_name'] ?? '—')) ?></td>
                <td data-label="<?= e(__('rubrics.average')) ?>" dir="ltr">
                  <?= $row['avg_score'] === null ? '—' : e((string) $row['avg_score']) ?>
                  <div class="small text-muted"><?= (int) $row['scored_students'] ?> <?= e(__('rubrics.students')) ?></div>
                </td>
                <td data-label="<?= e(__('rubrics.state')) ?>">
                  <span class="badge text-bg-<?= $row['is_final'] ? 'success' : 'secondary' ?>">
                    <?= e($row['is_final'] ? __('rubrics.final') : __('rubrics.draft')) ?>
                  </span>
                </td>
                <td data-label="<?= e(__('common.actions')) ?>" class="text-end">
                  <a href="/rubrics/observations/<?= (int) $row['id'] ?>" class="btn btn-sm btn-outline-primary"><?= e(__('common.view')) ?></a>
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
