<?php
/**
 * Student Affairs workspace — the office's school-wide daily picture.
 *
 * Every figure is assembled by PortalService::studentAffairsWorkspace from the
 * modules that own the records: attendance, discipline/rewards, support plans,
 * homework completion and class enrolment. The page holds no query of its own.
 *
 * Attendance is shown as bands and raw counts. The school has not activated an
 * authoritative attendance threshold in this system, so the screen states what
 * was recorded and does not present a policy verdict.
 *
 * @var ?array $workspace @var array $classes @var int $classId @var ?int $yearId
 */
$pageTitle = __('affairs.title');
$activeNav = 'student-affairs';
$w = $workspace;
$summary = $w['summary'] ?? null;
ob_start(); ?>
<p class="n-hero-sub"><?= e(__('affairs.subtitle')) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean(); ob_start(); ?>
<form method="get" action="/student-affairs" class="d-flex gap-2 align-items-center">
  <label class="small text-muted text-nowrap" for="affairs-class"><?= e(__('classes.class')) ?>:</label>
  <select class="form-select form-select-sm" id="affairs-class" name="class_id" data-auto-submit>
    <option value="0"><?= e(__('affairs.all_classes')) ?></option>
    <?php foreach ($classes as $class): ?>
      <option value="<?= (int) $class['id'] ?>" <?= $classId === (int) $class['id'] ? 'selected' : '' ?>><?= e((string) $class['name']) ?></option>
    <?php endforeach; ?>
  </select>
</form>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php if ($w === null || $summary === null): ?>
  <div class="card"><div class="card-body n-empty py-5">
    <div class="n-empty-icon"><?= icon('users') ?></div>
    <p class="fw-semibold mb-1"><?= e(__('students.no_active_year')) ?></p>
    <p class="text-muted small mb-0"><?= e(__('affairs.no_year_hint')) ?></p>
  </div></div>
<?php else: ?>

  <div class="d-flex flex-wrap gap-2 mb-3">
    <span class="badge text-bg-light border"><?= e(__('portal.role_workspace')) ?></span>
    <span class="badge text-bg-light border"><?= e(__('affairs.bands_note')) ?></span>
  </div>

  <div class="row row-cols-2 row-cols-lg-4 g-3 mb-4">
    <div class="col"><div class="card h-100"><div class="card-body">
      <div class="text-muted small"><?= e(__('affairs.learners')) ?></div>
      <div class="fs-3 fw-bold" dir="ltr"><?= (int) $summary['learners'] ?></div>
      <div class="small text-muted"><span dir="ltr"><?= (int) $summary['classes'] ?></span> <?= e(__('affairs.classes')) ?></div>
    </div></div></div>
    <div class="col"><div class="card h-100"><div class="card-body">
      <div class="text-muted small"><?= e(__('affairs.attendance_concerns')) ?></div>
      <div class="fs-3 fw-bold" dir="ltr"><?= (int) $summary['attendance_concerns'] ?></div>
      <div class="small text-muted"><?= e(__('affairs.three_or_more_absences')) ?></div>
    </div></div></div>
    <div class="col"><div class="card h-100"><div class="card-body">
      <div class="text-muted small"><?= e(__('affairs.open_plans')) ?></div>
      <div class="fs-3 fw-bold" dir="ltr"><?= (int) $summary['open_plans'] ?></div>
      <div class="small text-muted"><span dir="ltr" class="<?= (int) $summary['overdue_plans'] > 0 ? 'text-danger fw-semibold' : '' ?>"><?= (int) $summary['overdue_plans'] ?></span> <?= e(__('affairs.overdue_plans')) ?></div>
    </div></div></div>
    <div class="col"><div class="card h-100"><div class="card-body">
      <div class="text-muted small"><?= e(__('affairs.discipline_mix')) ?></div>
      <div class="fs-3 fw-bold" dir="ltr"><?= (int) $summary['infractions'] ?> / <?= (int) $summary['rewards'] ?></div>
      <div class="small text-muted"><?= e(__('affairs.infractions')) ?> / <?= e(__('affairs.rewards')) ?> · <span dir="ltr"><?= (int) $summary['high_severity'] ?></span> <?= e(__('welfare.severity_high')) ?></div>
    </div></div></div>
  </div>

  <div class="row g-4 mb-4">
    <div class="col-lg-7">
      <section class="card h-100" aria-labelledby="affairs-bands-title">
        <div class="card-header d-flex align-items-center gap-2">
          <?= icon('alert-triangle') ?><span id="affairs-bands-title" class="fw-semibold"><?= e(__('affairs.attendance_bands')) ?></span>
          <span class="badge text-bg-light border ms-auto"><?= e(__('affairs.bands_note')) ?></span>
        </div>
        <?php if ($w['attendance_bands'] === []): ?>
          <div class="card-body"><p class="text-muted small mb-0"><?= e(__('portal.no_attendance_records')) ?></p></div>
        <?php else: ?>
          <div class="table-responsive"><table class="table table-hover align-middle mb-0 n-table-stack">
            <thead class="table-light"><tr><th><?= e(__('students.name')) ?></th><th><?= e(__('classes.class')) ?></th><th><?= e(__('affairs.absences')) ?></th><th><?= e(__('affairs.lates')) ?></th><th><?= e(__('affairs.band')) ?></th></tr></thead>
            <tbody>
            <?php foreach ($w['attendance_bands'] as $row): ?>
              <tr>
                <td data-label="<?= e(__('students.name')) ?>"><a class="fw-semibold text-decoration-none" href="/students/<?= (int) $row['id'] ?>"><?= e((string) $row['full_name']) ?></a><div class="small text-muted" dir="ltr"><?= e((string) $row['student_code']) ?></div></td>
                <td data-label="<?= e(__('classes.class')) ?>"><?= e((string) ($row['class_name'] ?? '—')) ?></td>
                <td data-label="<?= e(__('affairs.absences')) ?>" dir="ltr" class="font-monospace"><?= (int) $row['absences'] ?></td>
                <td data-label="<?= e(__('affairs.lates')) ?>" dir="ltr" class="font-monospace"><?= (int) $row['lates'] ?></td>
                <td data-label="<?= e(__('affairs.band')) ?>"><span class="badge text-bg-light border" dir="ltr"><?= e((string) $row['band']) ?></span></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table></div>
        <?php endif; ?>
      </section>
    </div>

    <div class="col-lg-5">
      <section class="card h-100" aria-labelledby="affairs-plans-title">
        <div class="card-header d-flex align-items-center gap-2">
          <?= icon('target') ?><span id="affairs-plans-title" class="fw-semibold"><?= e(__('affairs.support_plans')) ?></span>
          <span class="badge text-bg-light border ms-auto" dir="ltr"><?= count($w['open_plans']) ?></span>
        </div>
        <div class="card-body">
          <?php if ($w['open_plans'] === []): ?>
            <p class="text-muted small mb-0"><?= e(__('portal.no_support_goals')) ?></p>
          <?php else: ?>
            <ul class="list-unstyled mb-0">
              <?php foreach (array_slice($w['open_plans'], 0, 6) as $plan): ?>
                <li class="py-2 border-bottom">
                  <div class="d-flex justify-content-between gap-2">
                    <a class="small fw-semibold text-decoration-none" href="/interventions/<?= (int) $plan['id'] ?>"><?= e((string) ($plan['full_name'] ?? ('#' . $plan['student_id']))) ?></a>
                    <span class="badge text-bg-light border"><?= e(__('interventions.status_' . $plan['status'])) ?></span>
                  </div>
                  <div class="small text-muted"><?= e((string) $plan['target']) ?></div>
                  <?php if (!empty($plan['concern'])): ?>
                    <div class="small text-body-secondary" dir="auto"><?= icon('shield', 'n-icon-sm me-1') ?><?= e((string) $plan['concern']) ?></div>
                  <?php endif; ?>
                  <div class="small <?= $plan['review_overdue'] ? 'text-danger fw-semibold' : 'text-muted' ?>" dir="ltr"><?= e((string) ($plan['review_on'] ?? '')) ?></div>
                </li>
              <?php endforeach; ?>
            </ul>
            <a class="small d-inline-block mt-2" href="/interventions"><?= e(__('affairs.all_plans')) ?></a>
          <?php endif; ?>
        </div>
      </section>
    </div>
  </div>

  <section class="card mb-4" aria-labelledby="affairs-classes-title">
    <div class="card-header d-flex align-items-center gap-2"><?= icon('grid') ?><span id="affairs-classes-title" class="fw-semibold"><?= e(__('affairs.class_overview')) ?></span></div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0 n-table-stack">
      <thead class="table-light"><tr><th><?= e(__('classes.class')) ?></th><th><?= e(__('affairs.learners')) ?></th><th><?= e(__('affairs.absences')) ?></th><th><?= e(__('affairs.lates')) ?></th><th><?= e(__('affairs.homework_completion')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($w['classes'] as $class): ?>
        <?php
          $cid = (int) $class['id'];
          $att = $w['attendance_by_class'][$cid] ?? ['absent' => 0, 'late' => 0, 'records' => 0];
          $hw = $w['homework_by_class'][$cid] ?? ['assignments' => 0, 'submissions' => 0, 'reviewed' => 0];
          $expected = (int) $class['learners'] * (int) $hw['assignments'];
        ?>
        <tr>
          <td data-label="<?= e(__('classes.class')) ?>" class="fw-semibold"><?= e((string) $class['name']) ?></td>
          <td data-label="<?= e(__('affairs.learners')) ?>" dir="ltr"><?= (int) $class['learners'] ?></td>
          <td data-label="<?= e(__('affairs.absences')) ?>" dir="ltr" class="font-monospace"><?= (int) $att['absent'] ?></td>
          <td data-label="<?= e(__('affairs.lates')) ?>" dir="ltr" class="font-monospace"><?= (int) $att['late'] ?></td>
          <td data-label="<?= e(__('affairs.homework_completion')) ?>" dir="ltr"><?= $expected === 0 ? '—' : e((string) round(((int) $hw['reviewed'] / $expected) * 100, 1)) . '%' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>

  <section class="card mb-4" aria-labelledby="affairs-log-title">
    <div class="card-header d-flex align-items-center gap-2">
      <?= icon('clipboard-list') ?><span id="affairs-log-title" class="fw-semibold"><?= e(__('affairs.discipline_log')) ?></span>
      <a class="btn btn-sm btn-outline-secondary ms-auto" href="/welfare/discipline"><?= e(__('welfare.add_discipline')) ?></a>
    </div>
    <?php if ($w['discipline'] === []): ?>
      <div class="card-body"><p class="text-muted small mb-0"><?= e(__('welfare.no_records')) ?></p></div>
    <?php else: ?>
      <div class="table-responsive"><table class="table table-hover align-middle mb-0 n-table-stack">
        <thead class="table-light"><tr><th><?= e(__('common.date')) ?></th><th><?= e(__('students.name')) ?></th><th><?= e(__('classes.class')) ?></th><th><?= e(__('welfare.type')) ?></th><th><?= e(__('welfare.severity')) ?></th><th><?= e(__('welfare.title')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($w['discipline'] as $row): ?>
          <tr>
            <td data-label="<?= e(__('common.date')) ?>" dir="ltr"><?= e((string) $row['incident_date']) ?></td>
            <td data-label="<?= e(__('students.name')) ?>"><a class="text-decoration-none fw-semibold" href="/students/<?= (int) $row['student_id'] ?>"><?= e((string) $row['full_name']) ?></a></td>
            <td data-label="<?= e(__('classes.class')) ?>"><?= e((string) ($row['class_name'] ?? '—')) ?></td>
            <td data-label="<?= e(__('welfare.type')) ?>"><span class="badge <?= (string) $row['type'] === 'reward' ? 'text-bg-success' : 'text-bg-warning' ?>"><?= e(__('welfare.type_' . (string) $row['type'])) ?></span></td>
            <td data-label="<?= e(__('welfare.severity')) ?>"><?= e(__('welfare.severity_' . (string) $row['severity'])) ?></td>
            <td data-label="<?= e(__('welfare.title')) ?>" class="small"><?= e((string) $row['title']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </section>

  <p class="small text-muted mb-0"><?= e(__('affairs.policy_note')) ?></p>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
