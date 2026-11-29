<?php
/**
 * Two halves of the same module: the official distribution and what the
 * school actually recorded. Kept in one partial so neither screen can
 * advertise a destination the other does not.
 *
 * @var string $assessmentTab 'schedule' or 'records'
 */
$assessmentTab = $assessmentTab ?? 'schedule';
?>
<div class="d-flex flex-wrap gap-2 mb-3 no-print" role="navigation" aria-label="<?= e(__('assessments.title')) ?>">
  <a href="/assessments"
     class="btn btn-sm <?= $assessmentTab === 'schedule' ? 'btn-primary' : 'btn-outline-secondary' ?>"
     <?= $assessmentTab === 'schedule' ? 'aria-current="page"' : '' ?>>
    <?= icon('calendar') ?>
    <span><?= e(__('assessments.schedule_tab')) ?></span>
  </a>
  <a href="/assessments/weekly"
     class="btn btn-sm <?= $assessmentTab === 'records' ? 'btn-primary' : 'btn-outline-secondary' ?>"
     <?= $assessmentTab === 'records' ? 'aria-current="page"' : '' ?>>
    <?= icon('clipboard-check') ?>
    <span><?= e(__('assessments.records_tab')) ?></span>
  </a>
</div>
