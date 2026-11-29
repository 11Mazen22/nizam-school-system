<?php
/**
 * The identity strip shared by the score sheet and the correction screen, so
 * the two can never describe the same assessment differently.
 *
 * @var array<string,mixed> $assessment
 */
$subjectName = currentLocale() === 'ar' ? (string) $assessment['subject_ar'] : (string) $assessment['subject_en'];
?>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <span class="badge text-bg-dark" dir="ltr"><?= e((string) $assessment['class_name']) ?></span>
  <span class="badge text-bg-light border"><?= e($subjectName) ?></span>
  <span class="badge text-bg-light border"><?= e(__('assessments.type_' . $assessment['assessment_type'])) ?></span>
  <span class="badge text-bg-light border" dir="ltr"><?= e((string) $assessment['assessment_date']) ?></span>
  <?php if ($assessment['week_number'] !== null): ?>
    <span class="badge text-bg-light border"><?= e(__('assessments.week')) ?> <?= (int) $assessment['week_number'] ?></span>
  <?php endif; ?>
  <span class="badge text-bg-primary"><?= e(__('assessments.max_score')) ?>: <span dir="ltr"><?= e(number_format((float) $assessment['max_score'], 2, '.', '')) ?></span></span>
  <?php if (!empty($assessment['teacher_name'])): ?>
    <span class="badge text-bg-light border"><?= e(__('assessments.teacher')) ?>: <?= e((string) $assessment['teacher_name']) ?></span>
  <?php endif; ?>
</div>
