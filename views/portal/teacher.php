<?php
/**
 * Teacher workspace — a teacher's own year, assembled by PortalService.
 *
 * The controller has already proved that the teacher record belongs to this
 * account (or that an administrator is switching identity); every list below
 * is scoped to that teacher id by the service. Nothing here can widen the
 * scope: there is no class id in the query string that the page trusts.
 *
 * @var ?array $teacher @var ?array $workspace @var array $teachers
 * @var bool $canSwitchIdentity @var array $dayLabels
 */
$pageTitle = __('portal.teacher_title');
$activeNav = 'portal-teacher';
$w = $workspace;
$summary = $w['summary'] ?? null;
$todayDow = (int) date('w');
ob_start(); ?>
<p class="n-hero-sub"><?= e(__('portal.welcome_teacher', ['name' => $teacher['full_name'] ?? 'Teacher'])) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean(); ob_start(); ?>
<?php if ($canSwitchIdentity && $teachers !== []): ?>
  <form method="get" action="/portal/teacher" class="d-flex gap-2 align-items-center">
    <label class="small text-muted text-nowrap" for="portal-teacher-select"><?= e(__('teachers.name')) ?>:</label>
    <select class="form-select form-select-sm" id="portal-teacher-select" name="teacher_id" data-auto-submit>
      <?php foreach ($teachers as $option): ?><option value="<?= (int) $option['id'] ?>" <?= (int) ($teacher['id'] ?? 0) === (int) $option['id'] ? 'selected' : '' ?>><?= e((string) $option['full_name']) ?></option><?php endforeach; ?>
    </select>
  </form>
<?php endif; ?>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php if ($teacher === null): ?>
  <div class="card"><div class="card-body n-empty py-5"><div class="n-empty-icon"><?= icon('user') ?></div><p class="fw-semibold mb-1"><?= e(__('portal.identity_missing')) ?></p><p class="text-muted small mb-0"><?= e(__('portal.identity_missing_teacher')) ?></p></div></div>
<?php elseif ($summary === null): ?>
  <div class="card"><div class="card-body n-empty py-5"><div class="n-empty-icon"><?= icon('calendar') ?></div><p class="fw-semibold mb-1"><?= e(__('portal.no_active_year')) ?></p><p class="text-muted small mb-0"><?= e(__('students.no_active_year')) ?></p></div></div>
<?php else: ?>

  <div class="d-flex flex-wrap gap-2 mb-3">
    <span class="badge text-bg-light border"><?= e(__('portal.role_workspace')) ?></span>
    <span class="badge text-bg-light border" dir="ltr"><?= e((string) ($teacher['teacher_code'] ?? '')) ?></span>
  </div>

  <div class="row row-cols-2 row-cols-lg-4 g-3 mb-4">
    <div class="col"><div class="card h-100"><div class="card-body">
      <div class="text-muted small"><?= e(__('portal.assigned_classes')) ?></div>
      <div class="fs-3 fw-bold" dir="ltr"><?= (int) $summary['classes'] ?></div>
    </div></div></div>
    <div class="col"><div class="card h-100"><div class="card-body">
      <div class="text-muted small"><?= e(__('portal.learners')) ?></div>
      <div class="fs-3 fw-bold" dir="ltr"><?= (int) $summary['learners'] ?></div>
    </div></div></div>
    <div class="col"><div class="card h-100"><div class="card-body">
      <div class="text-muted small"><?= e(__('portal.periods_per_week')) ?></div>
      <div class="fs-3 fw-bold" dir="ltr"><?= (int) $summary['periods_per_week'] ?></div>
    </div></div></div>
    <div class="col"><div class="card h-100<?= (int) $summary['reviews_pending'] > 0 ? ' border-warning' : '' ?>"><div class="card-body">
      <div class="text-muted small"><?= e(__('portal.reviews_pending')) ?></div>
      <div class="fs-3 fw-bold" dir="ltr"><?= (int) $summary['reviews_pending'] ?></div>
    </div></div></div>
  </div>

  <?php $ins = $insights ?? ['students' => [], 'summary' => []]; $flagged = array_values(array_filter(
      $ins['students'],
      static fn (array $row): bool => in_array($row['status'], ['needs_attention', 'monitor'], true)
  )); ?>
  <section class="card mb-4" aria-labelledby="teacher-attention-title">
    <div class="card-header d-flex flex-wrap align-items-center gap-2">
      <?= icon('target') ?>
      <span id="teacher-attention-title" class="fw-semibold"><?= e(__('teacher.attention_title')) ?></span>
      <span class="badge text-bg-danger" dir="ltr"><?= (int) ($ins['summary']['needs_attention'] ?? 0) ?></span>
      <span class="badge text-bg-warning" dir="ltr"><?= (int) ($ins['summary']['monitor'] ?? 0) ?></span>
      <a class="btn btn-sm btn-outline-primary ms-auto" href="/portal/teacher"><?= e(__('portal.open_workspace')) ?></a>
    </div>
    <div class="card-body pb-0"><p class="small text-muted mb-2"><?= e(__('teacher.attention_subtitle')) ?></p></div>
    <?php if ($flagged === []): ?>
      <div class="card-body pt-0"><p class="text-muted small mb-0"><?= e(__('teacher.attention_empty')) ?></p></div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 n-table-stack">
          <thead class="table-light">
            <tr>
              <th><?= e(__('students.name')) ?></th>
              <th><?= e(__('classes.class')) ?></th>
              <th><?= e(__('teacher.recent_average')) ?></th>
              <th><?= e(__('teacher.attendance_rate')) ?></th>
              <th><?= e(__('platform.status')) ?></th>
              <th class="text-end"><?= e(__('common.action')) ?></th>
            </tr>
          </thead>
          <tbody>
          <?php foreach (array_slice($flagged, 0, 8) as $insight): ?>
            <tr>
              <td data-label="<?= e(__('students.name')) ?>" class="fw-semibold"><?= e($insight['full_name']) ?></td>
              <td data-label="<?= e(__('classes.class')) ?>"><?= e($insight['class_name']) ?></td>
              <td data-label="<?= e(__('teacher.recent_average')) ?>" dir="ltr">
                <?= $insight['recent_average'] === null ? '—' : e((string) $insight['recent_average']) . '%' ?>
              </td>
              <td data-label="<?= e(__('teacher.attendance_rate')) ?>" dir="ltr">
                <?= $insight['attendance_rate'] === null ? '—' : e((string) $insight['attendance_rate']) . '%' ?>
              </td>
              <td data-label="<?= e(__('platform.status')) ?>">
                <span class="badge text-bg-<?= e(teacherStatusTone((string) $insight['status'])) ?>">
                  <?= e(teacherStatusLabel((string) $insight['status'])) ?>
                </span>
              </td>
              <td data-label="<?= e(__('common.action')) ?>" class="text-end">
                <a class="btn btn-sm btn-outline-primary" href="/portal/teacher/student/<?= (int) $insight['student_id'] ?><?= $canSwitchIdentity ? '?teacher_id=' . (int) $teacher['id'] : '' ?>">
                  <?= e(__('teacher.open_profile')) ?>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <div class="row g-4 mb-4">
    <div class="col-lg-7">
      <section class="card h-100" aria-labelledby="teacher-today-title">
        <div class="card-header d-flex justify-content-between align-items-center">
          <span class="d-flex align-items-center gap-2"><?= icon('calendar') ?><span id="teacher-today-title" class="fw-semibold"><?= e(__('portal.today_schedule')) ?></span></span>
          <span class="badge text-bg-light border" dir="ltr"><?= date('Y-m-d') ?></span>
        </div>
        <div class="card-body p-0">
          <?php if ($w['today_timetable'] === []): ?>
            <div class="n-empty py-4"><div class="n-empty-icon"><?= icon('calendar') ?></div><p class="text-muted small mb-0"><?= e(__('portal.no_lessons_today')) ?></p></div>
          <?php else: ?>
            <div class="table-responsive"><table class="table table-hover align-middle mb-0 n-table-stack">
              <thead><tr><th><?= e(__('timetable.period')) ?></th><th><?= e(__('classes.class')) ?></th><th><?= e(__('subjects.subject')) ?></th><th class="text-end"><?= e(__('common.action')) ?></th></tr></thead>
              <tbody>
              <?php foreach ($w['today_timetable'] as $slot): ?>
                <tr>
                  <td data-label="<?= e(__('timetable.period')) ?>"><span class="badge text-bg-primary"><?= e(__('timetable.period_num', ['n' => (int) $slot['period_number']])) ?></span></td>
                  <td data-label="<?= e(__('classes.class')) ?>" class="fw-semibold"><?= e((string) $slot['class_name']) ?></td>
                  <td data-label="<?= e(__('subjects.subject')) ?>"><?= e(currentLocale() === 'ar' ? (string) $slot['subject_name_ar'] : (string) $slot['subject_name_en']) ?></td>
                  <td data-label="<?= e(__('common.action')) ?>" class="text-end">
                    <a href="/attendance?class_id=<?= (int) $slot['class_id'] ?>" class="btn btn-sm btn-outline-success"><?= icon('check-circle') ?><span class="d-none d-lg-inline ms-1"><?= e(__('attendance.mark_title')) ?></span></a>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table></div>
          <?php endif; ?>
        </div>
      </section>
    </div>

    <div class="col-lg-5">
      <section class="card h-100" aria-labelledby="teacher-plans-title">
        <div class="card-header d-flex align-items-center gap-2">
          <?= icon('target') ?><span id="teacher-plans-title" class="fw-semibold"><?= e(__('portal.support_plans')) ?></span>
          <span class="badge text-bg-light border ms-auto" dir="ltr"><?= count($w['support_plans']) ?></span>
        </div>
        <div class="card-body">
          <?php if ($w['support_plans'] === []): ?>
            <p class="text-muted small mb-0"><?= e(__('portal.no_support_plans')) ?></p>
          <?php else: ?>
            <ul class="list-unstyled mb-0">
              <?php foreach (array_slice($w['support_plans'], 0, 6) as $plan): ?>
                <li class="py-2 border-bottom">
                  <div class="d-flex justify-content-between gap-2">
                    <span class="small fw-semibold"><?= e((string) $plan['target']) ?></span>
                    <span class="badge text-bg-light border"><?= e(__('interventions.status_' . $plan['status'])) ?></span>
                  </div>
                  <div class="small text-muted d-flex justify-content-between gap-2">
                    <span><?= e((string) ($plan['student_name'] ?? '—')) ?></span>
                    <?php if ($plan['review_on'] !== null): ?><time dir="ltr"><?= e((string) $plan['review_on']) ?></time><?php endif; ?>
                  </div>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </section>
    </div>
  </div>

  <section class="card mb-4" aria-labelledby="teacher-review-title">
    <div class="card-header d-flex align-items-center gap-2">
      <?= icon('clipboard-check') ?><span id="teacher-review-title" class="fw-semibold"><?= e(__('portal.review_queue')) ?></span>
      <span class="badge text-bg-light border ms-auto" dir="ltr"><?= count($w['review_queue']) ?></span>
    </div>
    <div class="card-body pb-0"><p class="small text-muted"><?= e(__('portal.review_queue_hint')) ?></p></div>
    <?php if ($w['review_queue'] === []): ?>
      <div class="card-body pt-0"><p class="text-muted small mb-0"><?= e(__('portal.no_reviews')) ?></p></div>
    <?php else: ?>
      <div class="table-responsive"><table class="table table-hover align-middle mb-0 n-table-stack">
        <thead class="table-light"><tr><th><?= e(__('homework.title_field')) ?></th><th><?= e(__('classes.class')) ?></th><th><?= e(__('homework.due_on')) ?></th><th><?= e(__('portal.unreviewed')) ?></th><th class="text-end"><?= e(__('common.action')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($w['review_queue'] as $item): ?>
          <tr>
            <td data-label="<?= e(__('homework.title_field')) ?>" class="fw-semibold"><?= e((string) $item['title']) ?></td>
            <td data-label="<?= e(__('classes.class')) ?>"><?= e((string) $item['class_name']) ?></td>
            <td data-label="<?= e(__('homework.due_on')) ?>" dir="ltr"><?= e((string) $item['due_on']) ?></td>
            <td data-label="<?= e(__('portal.unreviewed')) ?>"><span class="badge text-bg-warning" dir="ltr"><?= (int) $item['unreviewed'] ?> / <?= (int) $item['expected'] ?></span></td>
            <td data-label="<?= e(__('common.action')) ?>" class="text-end"><a class="btn btn-sm btn-outline-primary" href="/homework/<?= (int) $item['id'] ?>"><?= e(__('homework.review')) ?></a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </section>

  <section class="card mb-4" aria-labelledby="teacher-rosters-title">
    <div class="card-header d-flex align-items-center gap-2">
      <?= icon('chalkboard') ?><span id="teacher-rosters-title" class="fw-semibold"><?= e(__('portal.rosters')) ?></span>
    </div>
    <?php if ($w['assignments'] === []): ?>
      <div class="card-body"><p class="text-muted small mb-0"><?= e(__('portal.no_assigned_classes')) ?></p></div>
    <?php else: ?>
      <div class="table-responsive"><table class="table table-hover align-middle mb-0 n-table-stack">
        <thead class="table-light"><tr><th><?= e(__('classes.class')) ?></th><th><?= e(__('subjects.subject')) ?></th><th><?= e(__('portal.learners')) ?></th><th><?= e(__('timetable.periods_per_week')) ?></th><th class="text-end"><?= e(__('common.actions')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($w['assignments'] as $assignment): ?>
          <tr>
            <td data-label="<?= e(__('classes.class')) ?>" class="fw-semibold"><?= e(currentLocale() === 'ar' ? (string) $assignment['grade_name_ar'] : (string) $assignment['grade_name_en']) ?> — <?= e((string) $assignment['class_name']) ?></td>
            <td data-label="<?= e(__('subjects.subject')) ?>"><?= e(currentLocale() === 'ar' ? (string) $assignment['subject_name_ar'] : (string) $assignment['subject_name_en']) ?></td>
            <td data-label="<?= e(__('portal.learners')) ?>" dir="ltr"><?= (int) ($w['learners_by_class'][(int) $assignment['class_id']] ?? 0) ?></td>
            <td data-label="<?= e(__('timetable.periods_per_week')) ?>" dir="ltr"><?= (int) $assignment['weekly_periods'] ?></td>
            <td data-label="<?= e(__('common.actions')) ?>" class="text-end">
              <div class="d-inline-flex gap-1">
                <a class="btn btn-sm btn-outline-success" href="/attendance?class_id=<?= (int) $assignment['class_id'] ?>" title="<?= e(__('attendance.title')) ?>"><?= icon('check-circle') ?></a>
                <a class="btn btn-sm btn-outline-primary" href="/assessments?class_id=<?= (int) $assignment['class_id'] ?>" title="<?= e(__('assessments.title')) ?>"><?= icon('clipboard-check') ?></a>
                <a class="btn btn-sm btn-outline-secondary" href="/homework?class_id=<?= (int) $assignment['class_id'] ?>" title="<?= e(__('portal.homework')) ?>"><?= icon('clipboard-list') ?></a>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </section>

  <div class="row g-4 mb-4">
    <div class="col-lg-6"><section class="card h-100"><div class="card-header"><?= icon('clipboard-list') ?><span><?= e(__('portal.homework')) ?></span><span class="badge text-bg-light border ms-auto" dir="ltr"><?= count($w['homework']) ?></span></div><div class="list-group list-group-flush">
      <?php if ($w['homework'] === []): ?><div class="card-body text-muted small"><?= e(__('portal.no_homework')) ?></div><?php else: ?><?php foreach (array_slice($w['homework'], 0, 8) as $item): ?><a class="list-group-item list-group-item-action d-flex justify-content-between gap-2" href="/homework/<?= (int) $item['id'] ?>"><span><strong class="d-block"><?= e((string) $item['title']) ?></strong><small class="text-muted"><?= e((string) $item['class_name']) ?> · <span dir="ltr"><?= (int) $item['submissions'] ?></span> <?= e(__('portal.submissions')) ?></small></span><time class="small" dir="ltr"><?= e((string) $item['due_on']) ?></time></a><?php endforeach; ?><?php endif; ?>
    </div></section></div>
    <div class="col-lg-6"><section class="card h-100"><div class="card-header"><?= icon('briefcase') ?><span><?= e(__('portal.projects')) ?></span><span class="badge text-bg-light border ms-auto" dir="ltr"><?= count($w['projects']) ?></span></div><div class="list-group list-group-flush">
      <?php if ($w['projects'] === []): ?><div class="card-body text-muted small"><?= e(__('portal.no_projects')) ?></div><?php else: ?><?php foreach (array_slice($w['projects'], 0, 8) as $project): ?><a class="list-group-item list-group-item-action d-flex justify-content-between gap-2" href="/projects/<?= (int) $project['id'] ?>"><span><strong class="d-block"><?= e(currentLocale() === 'ar' ? (string) $project['title_ar'] : (string) $project['title_en']) ?></strong><small class="text-muted"><?= e((string) ($project['class_name'] ?? '')) ?> · <span dir="ltr"><?= (int) $project['members'] ?></span> <?= e(__('portal.members')) ?></small></span><span class="badge text-bg-light border align-self-start"><?= e(__('projects.status_' . (string) $project['status'])) ?></span></a><?php endforeach; ?><?php endif; ?>
    </div></section></div>
  </div>

  <section class="card mb-4">
    <div class="card-header d-flex align-items-center gap-2"><?= icon('calendar') ?><span class="fw-semibold"><?= e(__('portal.assessment_plan')) ?></span></div>
    <?php if ($w['assessments'] === []): ?>
      <div class="card-body"><p class="text-muted small mb-0"><?= e(__('portal.no_assessment')) ?></p></div>
    <?php else: ?>
      <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 n-table-stack">
        <thead class="table-light"><tr><th><?= e(__('timetable.day')) ?></th><th><?= e(__('classes.class')) ?></th><th><?= e(__('portal.assessment_subjects')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($w['assessments'] as $row): ?>
          <tr>
            <td data-label="<?= e(__('timetable.day')) ?>"><?= e($dayLabels[(int) $row['day_of_week']] ?? ('#' . (int) $row['day_of_week'])) ?></td>
            <td data-label="<?= e(__('classes.class')) ?>" class="fw-semibold"><?= e((string) $row['class_name']) ?></td>
            <td data-label="<?= e(__('portal.assessment_subjects')) ?>">
              <?php if ((int) $row['no_assessment'] === 1): ?>
                <span class="badge text-bg-light border"><?= e(__('portal.no_assessment')) ?></span>
              <?php else: ?>
                <span class="small"><?= e((string) $row['subjects_raw']) ?></span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
