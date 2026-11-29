<?php
/**
 * One student's Baccalaureate readiness, explained.
 *
 * The body is the shared readiness partial, so this staff screen and the
 * learner's own portal render the same computed facts.
 *
 * @var array<string,mixed> $student
 * @var array<string,mixed> $detail
 */
$student = $student ?? [];
$pageTitle = __('baccalaureate.title');
$activeNav = 'baccalaureate';
$pageSubtitle = (string) ($student['full_name'] ?? '');

ob_start(); ?>
<a href="/baccalaureate" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('baccalaureate.return')) ?></span>
</a>
<?php
$docKey = 'baccalaureate-readiness';
$docParams = ['student_id' => (string) (int) $detail['student_id']];
$docCompact = true;
require dirname(__DIR__) . '/partials/export-menu.php';
?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';

$readinessShowIdentity = true;
$readinessShowStaffNotes = true;
require dirname(__DIR__) . '/partials/readiness-detail.php';

require dirname(__DIR__) . '/layout/end.php';
