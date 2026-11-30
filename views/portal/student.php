<?php
/**
 * Student portal — the learner's own year, in one place.
 *
 * Every section reads a record that another module owns: the timetable from the
 * timetable module, homework from homework, results from the shared calculator,
 * classroom feedback from rubrics, support goals from interventions. Nothing is
 * copied and nothing is editable here.
 *
 * The controller supplies one aggregation (`$workspace`) and nothing else that
 * is academic: the variables the shared partials expect are read out of it, so
 * a section cannot quietly query a second, different answer.
 *
 * @var array $students @var ?array $student @var array $dayLabels
 * @var bool $canSwitchIdentity @var ?array $workspace @var ?array $academicLife
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('portal.student_title');
$activeNav = 'portal-student';
$w = $workspace;
$summary = $w['summary'] ?? null;
$scores = $w['exams'] ?? [];
$timetable = $w['timetable'] ?? [];
$assessments = $w['assessment_schedule'] ?? [];
$homework = $w['homework']['rows'] ?? [];
$projects = $w['projects']['rows'] ?? [];
$calendar = $w['calendar'] ?? [];
$todayDow = (int) date('w');

ob_start(); ?>
<p class="n-hero-sub"><?= e(__('portal.student_subtitle', ['name' => $student['full_name'] ?? 'Student'])) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean(); ob_start(); ?>
<?php if ($canSwitchIdentity && $students !== []): ?>
  <form method="get" action="/portal/student" class="d-flex gap-2 align-items-center">
    <label class="small text-muted text-nowrap" for="portal-student-select"><?= e(__('students.name')) ?>:</label>
    <select class="form-select form-select-sm" id="portal-student-select" name="student_id" data-auto-submit>
      <?php foreach ($students as $option): ?><option value="<?= (int) $option['id'] ?>" <?= (int) ($student['id'] ?? 0) === (int) $option['id'] ? 'selected' : '' ?>><?= e((string) $option['full_name']) ?></option><?php endforeach; ?>
    </select>
  </form>
<?php endif; ?>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php if ($student === null): ?>
  <div class="card"><div class="card-body n-empty py-5"><div class="n-empty-icon"><?= icon('user') ?></div><p class="fw-semibold mb-1"><?= e(__('portal.identity_missing')) ?></p><p class="text-muted small mb-0"><?= e(__('portal.identity_missing_student')) ?></p></div></div>
<?php else: ?>

  <div class="d-flex flex-wrap gap-2 mb-3">
    <?php if (!empty($w['enrollment']['class_name'])): ?>
      <span class="badge text-bg-light border"><?= icon('chalkboard') ?> <?= e((string) $w['enrollment']['class_name']) ?></span>
    <?php endif; ?>
    <span class="badge text-bg-light border"><?= e(__('portal.role_workspace')) ?></span>
  </div>

  <div class="mb-3">
    <a href="/reflections" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1">
      <?= icon('book-open') ?><span><?= e(__('reflections.open')) ?></span>
    </a>
  </div>

  <?php if ($summary !== null): ?>
    <div class="row row-cols-2 row-cols-lg-4 g-3 mb-4">
      <div class="col">
        <div class="card h-100"><div class="card-body">
          <div class="text-muted small"><?= e(__('portal.overall_attendance_rate')) ?></div>
          <div class="fs-3 fw-bold" dir="ltr"><?= $summary['attendance_rate'] === null ? '—' : e((string) $summary['attendance_rate']) . '%' ?></div>
        </div></div>
      </div>
      <div class="col">
        <div class="card h-100"><div class="card-body">
          <div class="text-muted small"><?= e(__('portal.homework')) ?></div>
          <div class="fs-3 fw-bold" dir="ltr"><?= $summary['homework_completion'] === null ? '—' : e((string) $summary['homework_completion']) . '%' ?></div>
          <div class="small text-muted"><?= (int) $summary['homework_pending'] ?> <?= e(__('portal.homework_pending')) ?></div>
        </div></div>
      </div>
      <div class="col">
        <div class="card h-100"><div class="card-body">
          <div class="text-muted small"><?= e(__('portal.projects')) ?></div>
          <div class="fs-3 fw-bold" dir="ltr"><?= (int) $summary['projects_active'] ?></div>
          <div class="small text-muted"><?= e(__('portal.projects_active')) ?></div>
        </div></div>
      </div>
      <div class="col">
        <div class="card h-100"><div class="card-body">
          <div class="text-muted small"><?= e(__('portal.weekly_assessments')) ?></div>
          <div class="fs-3 fw-bold" dir="ltr"><?= $summary['assessments_average'] === null ? '—' : e((string) $summary['assessments_average']) . '%' ?></div>
          <div class="small text-muted"><?= e(__('portal.average_percent')) ?></div>
        </div></div>
      </div>
    </div>
  <?php endif; ?>

  <section class="card mb-4" aria-labelledby="portal-attendance-title">
    <div class="card-header d-flex align-items-center gap-2">
      <?= icon('check-circle') ?><span id="portal-attendance-title" class="fw-semibold"><?= e(__('portal.attendance_detail')) ?></span>
      <?php if (!empty($w['attendance']['total_records'])): ?>
        <span class="badge text-bg-light border ms-auto" dir="ltr"><?= (int) $w['attendance']['total_records'] ?></span>
      <?php endif; ?>
    </div>
    <div class="card-body">
      <?php if (empty($w['attendance'])): ?>
        <p class="text-muted small mb-0"><?= e(__('portal.no_attendance_records')) ?></p>
      <?php else: ?>
        <div class="row row-cols-2 row-cols-lg-4 g-2 mb-3">
          <div class="col"><div class="border rounded p-2"><div class="small text-muted"><?= e(__('attendance.status_present')) ?></div><strong dir="ltr"><?= (int) $w['attendance']['present_count'] ?></strong></div></div>
          <div class="col"><div class="border rounded p-2"><div class="small text-muted"><?= e(__('attendance.status_late')) ?></div><strong dir="ltr"><?= (int) $w['attendance']['late_count'] ?></strong></div></div>
          <div class="col"><div class="border rounded p-2"><div class="small text-muted"><?= e(__('attendance.status_excused')) ?></div><strong dir="ltr"><?= (int) $w['attendance']['excused_count'] ?></strong></div></div>
          <div class="col"><div class="border rounded p-2"><div class="small text-muted"><?= e(__('attendance.status_absent')) ?></div><strong dir="ltr"><?= (int) $w['attendance']['absent_count'] ?></strong></div></div>
        </div>
        <?php if (($w['attendance_events'] ?? []) === []): ?>
          <p class="text-muted small mb-0"><?= e(__('portal.no_attendance_events')) ?></p>
        <?php else: ?>
          <h3 class="h6"><?= e(__('portal.attendance_events_title')) ?></h3>
          <ul class="list-unstyled mb-0">
            <?php foreach ($w['attendance_events'] as $event): ?>
              <li class="d-flex justify-content-between border-bottom py-1">
                <time dir="ltr"><?= e((string) $event['record_date']) ?></time>
                <span class="badge text-bg-light border"><?= e(__('attendance.status_' . (string) $event['status'])) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </section>

  <div class="row g-4 mb-4">
    <div class="col-lg-7">
      <section class="card h-100" aria-labelledby="portal-today-title">
        <div class="card-header d-flex justify-content-between align-items-center">
          <span class="d-flex align-items-center gap-2"><?= icon('calendar') ?><span id="portal-today-title" class="fw-semibold"><?= e(__('portal.today_schedule')) ?></span></span>
          <span class="badge text-bg-light border" dir="ltr"><?= date('Y-m-d') ?></span>
        </div>
        <div class="card-body p-0">
          <?php $todaySlots = array_values(array_filter($timetable, static fn (array $slot): bool => (int) $slot['day_of_week'] === $todayDow)); ?>
          <?php if ($todaySlots === []): ?>
            <div class="n-empty py-4"><div class="n-empty-icon"><?= icon('calendar') ?></div><p class="text-muted small mb-0"><?= e(__('portal.no_lessons_today')) ?></p></div>
          <?php else: ?>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0 n-table-stack">
              <thead><tr><th><?= e(__('timetable.period')) ?></th><th><?= e(__('subjects.subject')) ?></th><th><?= e(__('teachers.name')) ?></th></tr></thead>
              <tbody>
              <?php foreach ($todaySlots as $slot): ?>
                <tr>
                  <td data-label="<?= e(__('timetable.period')) ?>" dir="ltr"><span class="badge text-bg-primary"><?= (int) $slot['period_number'] ?></span></td>
                  <td data-label="<?= e(__('subjects.subject')) ?>" class="fw-semibold"><?= e(currentLocale() === 'ar' ? (string) $slot['subject_name_ar'] : (string) $slot['subject_name_en']) ?></td>
                  <td data-label="<?= e(__('teachers.name')) ?>"><?= e((string) ($slot['teacher_name'] ?? $slot['printed_teacher'] ?? '—')) ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table></div>
          <?php endif; ?>
        </div>
      </section>
    </div>

    <div class="col-lg-5">
      <section class="card h-100" aria-labelledby="portal-goals-title">
        <div class="card-header d-flex align-items-center gap-2">
          <?= icon('target') ?><span id="portal-goals-title" class="fw-semibold"><?= e(__('portal.support_goals')) ?></span>
        </div>
        <div class="card-body">
          <?php if (($w['support_goals'] ?? []) === []): ?>
            <p class="text-muted small mb-0"><?= e(__('portal.no_support_goals')) ?></p>
          <?php else: ?>
            <ul class="list-unstyled mb-0">
              <?php foreach ($w['support_goals'] as $goal): ?>
                <li class="py-2 border-bottom">
                  <div class="d-flex justify-content-between gap-2">
                    <span class="small fw-semibold"><?= e((string) $goal['target']) ?></span>
                    <span class="badge text-bg-light border"><?= e(__('interventions.status_' . $goal['status'])) ?></span>
                  </div>
                  <?php if ($goal['review_on'] !== null): ?>
                    <div class="small text-muted" dir="ltr"><?= e((string) $goal['review_on']) ?></div>
                  <?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </section>
    </div>
  </div>

  <section class="card mb-4" id="homework" aria-labelledby="portal-hw-title">
    <div class="card-header d-flex align-items-center justify-content-between gap-2">
      <span class="d-flex align-items-center gap-2"><?= icon('clipboard-list') ?><span id="portal-hw-title" class="fw-semibold"><?= e(__('portal.homework')) ?></span></span>
      <span class="small text-muted"><?= (int) ($w['homework']['summary']['assigned'] ?? 0) ?> <?= e(__('portal.assigned')) ?></span>
    </div>
    <?php $hwRows = array_slice($w['homework']['rows'] ?? [], 0, 8); ?>
    <?php if ($hwRows === []): ?>
      <div class="card-body"><p class="text-muted small mb-0"><?= e(__('portal.no_homework')) ?></p></div>
    <?php else: ?>
      <div class="table-responsive"><table class="table table-hover align-middle mb-0 n-table-stack">
        <thead><tr><th><?= e(__('homework.title_field')) ?></th><th><?= e(__('homework.due_on')) ?></th><th><?= e(__('homework.status')) ?></th><th><?= e(__('homework.feedback')) ?></th><th><?= e(__('portal.hw_hand_in')) ?></th></tr></thead>
        <tbody>
        <?php foreach ($hwRows as $row): ?>
          <?php $rs = (string) ($row['review_status'] ?? 'pending'); ?>
          <tr>
            <td data-label="<?= e(__('homework.title_field')) ?>">
              <span class="fw-semibold"><?= e((string) $row['title']) ?></span>
              <div class="small text-muted"><?= e(currentLocale() === 'ar' ? (string) ($row['subject_name_ar'] ?? '') : (string) ($row['subject_name_en'] ?? '')) ?></div>
            </td>
            <td data-label="<?= e(__('homework.due_on')) ?>" dir="ltr"><?= e((string) $row['due_on']) ?></td>
            <td data-label="<?= e(__('homework.status')) ?>">
              <span class="badge text-bg-<?= $rs === 'missing' ? 'danger' : ($rs === 'submitted' ? 'info' : ($rs === 'late' ? 'warning' : 'secondary')) ?>">
                <?= e(__('homework.status_' . $rs)) ?>
              </span>
            </td>
            <td data-label="<?= e(__('homework.feedback')) ?>" class="small"><?= e((string) ($row['feedback'] ?? '—')) ?></td>
            <td data-label="<?= e(__('portal.hw_hand_in')) ?>">
              <?php if ($rs === 'pending' && (string) ($row['homework_status'] ?? '') === 'published'): ?>
                <form method="post" action="/portal/homework/<?= (int) $row['id'] ?>/submit" enctype="multipart/form-data" class="d-flex flex-column gap-1">
                  <?= CsrfMiddleware::field() ?>
                  <label class="visually-hidden" for="hw-file-<?= (int) $row['id'] ?>"><?= e(__('portal.hw_file')) ?></label>
                  <input class="form-control form-control-sm" type="file" id="hw-file-<?= (int) $row['id'] ?>" name="file" accept=".pdf,.txt,.csv,.jpg,.png,.docx,.xlsx,.pptx">
                  <label class="visually-hidden" for="hw-note-<?= (int) $row['id'] ?>"><?= e(__('portal.hw_note')) ?></label>
                  <input class="form-control form-control-sm" type="text" id="hw-note-<?= (int) $row['id'] ?>" name="note" maxlength="255" placeholder="<?= e(__('portal.hw_note')) ?>">
                  <button type="submit" class="btn btn-sm btn-outline-primary"><?= icon('upload') ?><span class="ms-1"><?= e(__('portal.hw_submit')) ?></span></button>
                </form>
              <?php elseif ($rs === 'pending'): ?>
                <span class="small text-muted"><?= e(__('portal.hw_closed')) ?></span>
              <?php else: ?>
                <span class="small text-muted"><?= e(__('portal.hw_recorded')) ?></span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    <?php endif; ?>
  </section>

  <div class="row g-4 mb-4">
    <div class="col-lg-6">
      <section class="card h-100" aria-labelledby="portal-projects-title">
        <div class="card-header d-flex align-items-center gap-2"><?= icon('layers') ?><span id="portal-projects-title" class="fw-semibold"><?= e(__('portal.projects')) ?></span></div>
        <div class="card-body">
          <?php if (($w['projects']['rows'] ?? []) === []): ?>
            <p class="text-muted small mb-0"><?= e(__('portal.no_projects')) ?></p>
          <?php else: ?>
            <ul class="list-unstyled mb-0">
              <?php foreach (array_slice($w['projects']['rows'], 0, 5) as $project): ?>
                <li class="py-2 border-bottom">
                  <div class="d-flex justify-content-between gap-2">
                    <span class="small fw-semibold"><?= e(currentLocale() === 'ar' ? (string) $project['title_ar'] : (string) $project['title_en']) ?></span>
                    <span class="badge text-bg-light border"><?= e(__('projects.status_' . (string) $project['status'])) ?></span>
                  </div>
                  <div class="small text-muted">
                    <?php if (!empty($project['due_on'])): ?><span dir="ltr"><?= e((string) $project['due_on']) ?></span><?php endif; ?>
                    <?php if ($project['is_final'] && $project['score'] !== null): ?>
                      · <?= e(__('portal.project_evaluation')) ?>: <span dir="ltr"><?= e((string) $project['score']) ?></span>
                    <?php endif; ?>
                  </div>
                  <?php if (!empty($project['contribution']) || !empty($project['role']) || !empty($project['team_name'])): ?>
                    <div class="small text-muted mt-1">
                      <?php if (!empty($project['team_name'])): ?>
                        <span><?= e(__('portal.project_team')) ?>: <?= e((string) $project['team_name']) ?></span>
                      <?php endif; ?>
                      <?php if (!empty($project['role'])): ?>
                        <span class="ms-2"><?= e(__('portal.project_role')) ?>: <?= e((string) $project['role']) ?></span>
                      <?php endif; ?>
                      <?php if (!empty($project['contribution'])): ?>
                        <span class="d-block"><?= e(__('portal.project_contribution')) ?>: <?= e((string) $project['contribution']) ?></span>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </section>
    </div>

    <div class="col-lg-6">
      <section class="card h-100" aria-labelledby="portal-feedback-title">
        <div class="card-header d-flex align-items-center gap-2"><?= icon('clipboard-check') ?><span id="portal-feedback-title" class="fw-semibold"><?= e(__('portal.classroom_feedback')) ?></span></div>
        <div class="card-body">
          <?php if (($w['rubrics']['rows'] ?? []) === []): ?>
            <p class="text-muted small mb-0"><?= e(__('portal.no_classroom_feedback')) ?></p>
          <?php else: ?>
            <ul class="list-unstyled mb-0">
              <?php foreach (array_slice($w['rubrics']['rows'], 0, 5) as $observation): ?>
                <li class="py-2 border-bottom d-flex justify-content-between gap-2">
                  <span class="small"><?= e(currentLocale() === 'ar' ? (string) $observation['rubric_ar'] : (string) $observation['rubric_en']) ?></span>
                  <span class="small text-muted">
                    <span dir="ltr"><?= e((string) $observation['observed_on']) ?></span>
                    <?php if ($observation['percent'] !== null): ?> · <span dir="ltr"><?= e((string) $observation['percent']) ?>%</span><?php endif; ?>
                  </span>
                </li>
              <?php endforeach; ?>
            </ul>
            <p class="small text-muted mb-0 mt-2"><?= e(__('rubrics.not_grades_note')) ?></p>
          <?php endif; ?>
        </div>
      </section>
    </div>
  </div>

  <section class="card mb-4" aria-labelledby="portal-results-title">
    <div class="card-header d-flex align-items-center gap-2"><?= icon('star') ?><span id="portal-results-title" class="fw-semibold"><?= e(__('portal.my_results')) ?></span></div>
    <div class="card-body p-0">
      <?php if (empty($scores)): ?>
        <div class="n-empty py-4"><div class="n-empty-icon"><?= icon('star') ?></div><p class="text-muted small mb-0"><?= e(__('portal.no_exam_scores')) ?></p></div>
      <?php else: ?>
        <div class="table-responsive"><table class="table table-hover align-middle mb-0 n-table-stack">
          <thead class="table-light"><tr><th><?= e(__('exams.exam')) ?></th><th><?= e(__('subjects.subject')) ?></th><th><?= e(__('exams.score')) ?></th><th><?= e(__('exams.grade_band')) ?></th></tr></thead>
          <tbody>
          <?php foreach ($scores as $sc): ?>
            <tr>
              <td data-label="<?= e(__('exams.exam')) ?>" class="fw-semibold"><?= e(currentLocale() === 'ar' ? (string) $sc['exam_name_ar'] : (string) $sc['exam_name_en']) ?></td>
              <td data-label="<?= e(__('subjects.subject')) ?>"><?= e(currentLocale() === 'ar' ? (string) $sc['subject_name_ar'] : (string) $sc['subject_name_en']) ?></td>
              <td data-label="<?= e(__('exams.score')) ?>" dir="ltr" class="font-monospace fw-bold"><?= (float) $sc['score'] ?> / <?= (float) $sc['max_score'] ?></td>
              <td data-label="<?= e(__('exams.grade_band')) ?>">
                <?php if (!empty($sc['band_label'])): ?>
                  <span class="badge <?= ($sc['is_passing'] ?? true) === false ? 'text-bg-danger' : 'text-bg-success' ?>"><?= e((string) $sc['band_label']) ?></span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </div>
  </section>

  <?php require __DIR__ . '/_assessments.php'; ?>

  <?php if ($timetable !== []): ?>
    <section class="card mb-4" aria-labelledby="portal-timetable-title">
      <div class="card-header d-flex align-items-center gap-2"><?= icon('grid') ?><span id="portal-timetable-title" class="fw-semibold"><?= e(__('portal.my_timetable')) ?></span></div>
      <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 n-table-stack">
        <thead><tr><th><?= e(__('timetable.day')) ?></th><th><?= e(__('timetable.period')) ?></th><th><?= e(__('subjects.subject')) ?></th><th><?= e(__('teachers.name')) ?></th></tr></thead>
        <tbody><?php foreach ($timetable as $slot): ?><tr>
          <td data-label="<?= e(__('timetable.day')) ?>"><?= e($dayLabels[(int) $slot['day_of_week']] ?? '—') ?></td>
          <td data-label="<?= e(__('timetable.period')) ?>" dir="ltr"><?= (int) $slot['period_number'] ?></td>
          <td data-label="<?= e(__('subjects.subject')) ?>"><?= e(currentLocale() === 'ar' ? (string) $slot['subject_name_ar'] : (string) $slot['subject_name_en']) ?></td>
          <td data-label="<?= e(__('teachers.name')) ?>"><?= e((string) ($slot['teacher_name'] ?? $slot['printed_teacher'] ?? '—')) ?></td>
        </tr><?php endforeach; ?></tbody>
      </table></div>
    </section>
  <?php endif; ?>

  <?php require __DIR__ . '/_learning.php'; ?>

  <?php if (($academicLife ?? null) !== null): ?>
    <h2 class="h5 mt-4 mb-3"><?= e(__('portal.academic_life')) ?></h2>
    <?php
    $detail = $academicLife;
    $readinessShowIdentity = true;
    $readinessShowStaffNotes = false;
    $readinessShowStaffLinks = false;
    require dirname(__DIR__) . '/partials/readiness-detail.php';
    ?>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
