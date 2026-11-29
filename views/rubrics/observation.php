<?php
/**
 * One observation sheet: each student against each criterion on the rubric's
 * own scale. Draft until finalised; a final sheet is history and is read-only.
 *
 * @var array<string,mixed> $observation
 * @var array<string,mixed> $rubric
 * @var list<array<string,mixed>> $criteria
 * @var list<array<string,mixed>> $levels
 * @var list<array<string,mixed>> $students
 * @var int $max_score
 * @var array{scored_students:int,roster:int,average:float|null,level_counts:array<int,int>} $summary
 * @var bool $editable
 * @var bool $canManage
 */
use App\Middleware\CsrfMiddleware;

$id = (int) $observation['id'];
$pageTitle = (string) $observation['class_name'];
$activeNav = 'rubrics';
$pageSubtitle = __('rubrics.observation_subtitle');

ob_start(); ?>
<a href="/rubrics" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('rubrics.title')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
  <span class="badge text-bg-<?= $observation['is_final'] ? 'success' : 'secondary' ?>">
    <?= e($observation['is_final'] ? __('rubrics.final') : __('rubrics.draft')) ?>
  </span>
  <span class="badge text-bg-light border"><?= e(currentLocale() === 'ar' ? (string) $rubric['name_ar'] : (string) $rubric['name_en']) ?></span>
  <span class="badge text-bg-light border" dir="ltr"><?= e((string) $observation['observed_on']) ?></span>
  <?php if (!empty($observation['subject_en'])): ?>
    <span class="badge text-bg-light border"><?= e(currentLocale() === 'ar' ? (string) $observation['subject_ar'] : (string) $observation['subject_en']) ?></span>
  <?php endif; ?>
  <?php if (!empty($observation['teacher_name'])): ?>
    <span class="badge text-bg-light border"><?= e(__('rubrics.teacher')) ?>: <?= e((string) $observation['teacher_name']) ?></span>
  <?php endif; ?>
  <span class="badge text-bg-light border"><?= e(__('rubrics.average')) ?>: <span dir="ltr"><?= $summary['average'] === null ? '—' : e((string) $summary['average']) ?></span> / <span dir="ltr"><?= $max_score ?></span></span>
  <span class="badge text-bg-light border"><?= (int) $summary['scored_students'] ?> / <?= (int) $summary['roster'] ?> <?= e(__('rubrics.students')) ?></span>
</div>

<?php if (!empty($observation['notes'])): ?>
  <div class="card mb-3">
    <div class="card-body small"><?= nl2br(e((string) $observation['notes'])) ?></div>
  </div>
<?php endif; ?>

<?php if ($summary['level_counts'] !== []): ?>
  <div class="d-flex flex-wrap gap-2 mb-3">
    <?php foreach ($levels as $level): ?>
      <span class="badge text-bg-light border">
        <?= e(currentLocale() === 'ar' ? (string) $level['name_ar'] : (string) $level['name_en']) ?>:
        <?= (int) ($summary['level_counts'][(int) $level['score']] ?? 0) ?>
      </span>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if ($students === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('users', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('rubrics.no_roster')) ?></h2>
    <p class="n-empty-description"><?= e(__('rubrics.no_roster_hint')) ?></p>
  </div>
<?php else: ?>
  <form method="post" action="/rubrics/observations/<?= $id ?>/scores">
    <?= CsrfMiddleware::field() ?>
    <div class="n-data-panel">
      <div class="table-responsive">
        <table class="table align-middle n-table-stack mb-0">
          <thead>
            <tr>
              <th scope="col"><?= e(__('rubrics.student')) ?></th>
              <?php foreach ($criteria as $criterion): ?>
                <th scope="col" class="small">
                  <?= e(currentLocale() === 'ar' ? (string) $criterion['name_ar'] : (string) $criterion['name_en']) ?>
                </th>
              <?php endforeach; ?>
              <th scope="col" class="text-end"><?= e(__('rubrics.average')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($students as $student): ?>
              <?php $sid = (int) $student['id']; ?>
              <tr>
                <td data-label="<?= e(__('rubrics.student')) ?>">
                  <span class="fw-semibold"><?= e((string) $student['full_name']) ?></span>
                  <div class="small text-muted mono" dir="ltr"><?= e((string) $student['student_code']) ?></div>
                </td>
                <?php foreach ($criteria as $criterion): ?>
                  <?php
                    $cid = (int) $criterion['id'];
                    $current = $student['scores'][$cid] ?? null;
                    $currentLevel = $current === null ? 0 : (int) $current['level_id'];
                  ?>
                  <td data-label="<?= e(currentLocale() === 'ar' ? (string) $criterion['name_ar'] : (string) $criterion['name_en']) ?>">
                    <?php if ($editable): ?>
                      <label class="visually-hidden" for="level-<?= $sid ?>-<?= $cid ?>">
                        <?= e((string) $student['full_name']) ?> — <?= e(currentLocale() === 'ar' ? (string) $criterion['name_ar'] : (string) $criterion['name_en']) ?>
                      </label>
                      <select id="level-<?= $sid ?>-<?= $cid ?>" name="levels[<?= $sid ?>][<?= $cid ?>]" class="form-select form-select-sm">
                        <option value="">—</option>
                        <?php foreach ($levels as $level): ?>
                          <option value="<?= (int) $level['id'] ?>" <?= $currentLevel === (int) $level['id'] ? 'selected' : '' ?>>
                            <?= (int) $level['score'] ?> · <?= e(currentLocale() === 'ar' ? (string) $level['name_ar'] : (string) $level['name_en']) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    <?php else: ?>
                      <?= $current === null ? '—' : e(currentLocale() === 'ar' ? (string) $current['level_ar'] : (string) $current['level_en']) ?>
                    <?php endif; ?>
                  </td>
                <?php endforeach; ?>
                <td data-label="<?= e(__('rubrics.average')) ?>" class="text-end" dir="ltr">
                  <?= $student['average'] === null ? '—' : e((string) $student['average']) ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <?php if ($editable): ?>
      <div class="d-flex flex-wrap gap-2 mt-3">
        <button type="submit" class="btn btn-primary"><?= icon('check') ?><?= e(__('rubrics.save_scores')) ?></button>
        <span class="small text-muted align-self-center"><?= e(__('rubrics.draft_note')) ?></span>
      </div>
    <?php endif; ?>
  </form>

  <?php if ($editable): ?>
    <form method="post" action="/rubrics/observations/<?= $id ?>/finalise" class="mt-3">
      <?= CsrfMiddleware::field() ?>
      <button type="submit" class="btn btn-outline-dark"><?= icon('lock') ?><?= e(__('rubrics.finalise')) ?></button>
      <span class="small text-muted ms-2"><?= e(__('rubrics.finalise_note')) ?></span>
    </form>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
