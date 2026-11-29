<?php
/**
 * @var array  $exam
 * @var array  $classes
 * @var int    $classId
 * @var array  $subjects
 * @var int    $subjectId
 * @var array  $sheet      student_id => score row (score = effective result)
 * @var array  $attempts   "student:subject" => list of attempt rows
 * @var string $rule
 * @var array  $rules
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('exams.retakes_title');
$activeNav = 'exams';
ob_start(); ?>
<p class="n-hero-sub"><?= e(currentLocale() === 'ar' ? $exam['name_ar'] : $exam['name_en']) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean(); ob_start(); ?>
<a href="/exams/<?= (int) $exam['id'] ?>/scores?class_id=<?= (int) $classId ?>&subject_id=<?= (int) $subjectId ?>" class="btn btn-outline-secondary">
  <?= icon('chevron-left', 'n-flip-rtl') ?> <?= e(__('exams.back_to_scores')) ?>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';

$num = static function (?float $value): string {
    return $value === null ? '—' : rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
};
?>

<form method="get" class="n-filter-panel">
  <div class="n-filter-row">
    <div class="flex-grow-1" style="min-width:200px;">
      <label class="form-label fw-semibold"><?= e(__('attendance.class')) ?></label>
      <select name="class_id" class="form-select" data-auto-submit>
        <option value="0"><?= e(__('attendance.choose_class')) ?></option>
        <?php foreach ($classes as $cls): ?>
          <option value="<?= (int) $cls['id'] ?>" <?= (int) $cls['id'] === $classId ? 'selected' : '' ?>>
            <?= e(currentLocale() === 'ar' ? $cls['grade_name_ar'] : $cls['grade_name_en']) ?> — <?= e($cls['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php if ($subjects !== []): ?>
    <div class="flex-grow-1">
      <label class="form-label" for="retake-subject"><?= e(__('exams.subject')) ?></label>
      <select id="retake-subject" name="subject_id" class="form-select" data-auto-submit>
        <?php foreach ($subjects as $sub): ?>
          <option value="<?= (int) $sub['id'] ?>" <?= (int) $sub['id'] === $subjectId ? 'selected' : '' ?>>
            <?= e(currentLocale() === 'ar' ? $sub['name_ar'] : $sub['name_en']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>
  </div>
</form>

<div class="card mb-3">
  <div class="card-body">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
      <div>
        <div class="fw-semibold"><?= e(__('exams.retake_rule')) ?></div>
        <div class="small text-muted"><?= e(__('exams.retake_rule_hint')) ?></div>
        <div class="small mt-1">
          <?= e(__('exams.retake_rule_current', ['rule' => __('exams.retake_rule_' . $rule)])) ?>
        </div>
      </div>
      <?php if (hasPermission('exams.manage')): ?>
        <form method="post" action="/exams/retake-rule" class="d-flex gap-2 align-items-end">
          <?= CsrfMiddleware::field() ?>
          <div>
            <label class="form-label small mb-1" for="retake-rule"><?= e(__('exams.retake_rule_choose')) ?></label>
            <select id="retake-rule" name="rule" class="form-select form-select-sm">
              <?php foreach ($rules as $option): ?>
                <option value="<?= e($option) ?>" <?= $option === $rule ? 'selected' : '' ?>>
                  <?= e(__('exams.retake_rule_' . $option)) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <button class="btn btn-sm btn-primary"><?= icon('check') ?> <?= e(__('common.save')) ?></button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if ($classId > 0 && $subjectId > 0 && $sheet !== []): ?>
  <div class="card">
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th><?= e(__('exams.student')) ?></th>
            <th><?= e(__('students.code')) ?></th>
            <th class="text-end"><?= e(__('exams.first_sitting')) ?></th>
            <th><?= e(__('exams.retakes')) ?></th>
            <th class="text-end"><?= e(__('exams.effective_score')) ?></th>
            <?php if (hasPermission('exams.manage')): ?>
              <th><?= e(__('exams.record_retake')) ?></th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($sheet as $studentId => $row): ?>
          <?php
          $studentId = (int) $studentId;
          $key = $studentId . ':' . $subjectId;
          $list = $attempts[$key] ?? [];
          $base = $row['base_score'] !== null ? (float) $row['base_score'] : ($row['score'] !== null ? (float) $row['score'] : null);
          ?>
          <tr>
            <td class="fw-semibold"><?= e($row['full_name']) ?></td>
            <td class="mono small"><?= e($row['student_code']) ?></td>
            <td class="text-end" dir="ltr"><?= e($num($base)) ?></td>
            <td class="small">
              <?php if ($list === []): ?>
                <span class="text-muted"><?= e(__('exams.no_retakes')) ?></span>
              <?php else: ?>
                <?php foreach ($list as $attempt): ?>
                  <span class="badge text-bg-light border me-1" dir="ltr">
                    #<?= (int) $attempt['attempt_number'] ?>: <?= e($num((float) $attempt['score'])) ?>
                  </span>
                <?php endforeach; ?>
              <?php endif; ?>
            </td>
            <td class="text-end fw-semibold" dir="ltr"><?= e($num($row['score'] === null ? null : (float) $row['score'])) ?></td>
            <?php if (hasPermission('exams.manage')): ?>
              <td>
                <form method="post" action="/exams/<?= (int) $exam['id'] ?>/attempts" class="d-flex flex-wrap gap-1">
                  <?= CsrfMiddleware::field() ?>
                  <input type="hidden" name="class_id" value="<?= $classId ?>">
                  <input type="hidden" name="subject_id" value="<?= $subjectId ?>">
                  <input type="hidden" name="student_id" value="<?= $studentId ?>">
                  <input type="number" class="form-control form-control-sm" style="width:6.5rem;"
                         name="score" min="0" max="<?= e($exam['max_score']) ?>" step="0.01" required
                         aria-label="<?= e(__('exams.retake_score')) ?>" placeholder="<?= e(__('exams.score')) ?>">
                  <input type="text" class="form-control form-control-sm" style="width:10rem;" name="notes"
                         maxlength="255" aria-label="<?= e(__('common.notes')) ?>" placeholder="<?= e(__('common.optional')) ?>">
                  <button class="btn btn-sm btn-outline-primary"><?= icon('plus') ?> <?= e(__('exams.record')) ?></button>
                </form>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="alert alert-info d-flex gap-2 align-items-start mt-3">
    <?= icon('info-circle', 'n-icon-lg flex-shrink-0') ?>
    <div class="small"><?= e(__('exams.retakes_note')) ?></div>
  </div>
<?php elseif ($classId > 0): ?>
  <div class="n-empty-powerful">
    <div class="n-empty-powerful-content">
      <div class="n-empty-powerful-icon"><?= icon('users', 'n-icon-massive') ?></div>
      <h2 class="n-empty-powerful-title"><?= e(__('attendance.no_students')) ?></h2>
    </div>
  </div>
<?php else: ?>
  <div class="n-empty-powerful">
    <div class="n-empty-powerful-content">
      <div class="n-empty-powerful-icon"><?= icon('edit', 'n-icon-massive') ?></div>
      <h2 class="n-empty-powerful-title"><?= e(__('attendance.choose_class_prompt')) ?></h2>
    </div>
  </div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
