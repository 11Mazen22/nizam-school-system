<?php
/**
 * Family portal — one account, several children, one consistent picture.
 *
 * Every child profile is assembled by PortalService::childProfile. The
 * controller has already restricted the child list to the guardian
 * relationship table, so this view never receives an id it should not show.
 *
 * The guardian projection of a support plan shows the target, status and
 * review date. The staff concern and internal outcome notes stay in the
 * welfare office: a portal is not a case file.
 *
 * @var array $guardians @var ?array $guardian @var array $children @var ?array $student
 * @var array<int,array<string,mixed>> $profiles @var ?array $profile
 * @var bool $canSwitchIdentity @var array $dayLabels
 */
$pageTitle = __('portal.family_title');
$activeNav = 'portal-family';
$p = $profile;
$w = $p['workspace'] ?? null;
$summary = $p['summary'] ?? null;
$todayDow = (int) date('w');
ob_start(); ?>
<p class="n-hero-sub"><?= e(__('portal.family_subtitle', ['name' => $guardian['full_name'] ?? 'Guardian'])) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean(); ob_start(); ?>
<?php if ($canSwitchIdentity && $guardians !== []): ?>
  <form method="get" action="/portal/family" class="d-flex gap-2 align-items-center">
    <label class="small text-muted text-nowrap"><?= e(__('guardians.guardian')) ?>:</label>
    <select class="form-select form-select-sm" name="guardian_id" data-auto-submit>
      <?php foreach ($guardians as $g): ?>
        <option value="<?= (int) $g['id'] ?>" <?= (int) ($guardian['id'] ?? 0) === (int) $g['id'] ? 'selected' : '' ?>><?= e((string) $g['full_name']) ?></option>
      <?php endforeach; ?>
    </select>
  </form>
<?php endif; ?>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<?php if ($children === []): ?>
  <div class="card"><div class="card-body"><div class="n-empty py-5">
    <div class="n-empty-icon"><?= icon('users') ?></div>
    <p class="mb-1 fw-semibold"><?= e($guardian === null ? __('portal.identity_missing') : __('portal.no_children_linked')) ?></p>
    <p class="text-muted small mb-0"><?= e($guardian === null ? __('portal.identity_missing_family') : __('portal.no_children_hint')) ?></p>
  </div></div></div>
<?php else: ?>

  <ul class="nav nav-pills mb-4 gap-2 flex-wrap">
    <?php foreach ($children as $c): ?>
      <li class="nav-item">
        <a class="nav-link <?= (int) ($student['id'] ?? 0) === (int) $c['id'] ? 'active' : 'bg-white border' ?>"
           href="/portal/family?guardian_id=<?= (int) ($guardian['id'] ?? 0) ?>&student_id=<?= (int) $c['id'] ?>">
          <?= icon('user', 'me-1') ?><?= e((string) $c['full_name']) ?>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>

  <?php if (!empty($familyReadiness)): ?>
    <section class="card mb-4" aria-labelledby="family-readiness-title">
      <div class="card-header d-flex align-items-center gap-2">
        <?= icon('graduation-cap') ?>
        <span id="family-readiness-title"><?= e(__('baccalaureate.title')) ?></span>
      </div>
      <div class="card-body">
        <?php
        $detail = $familyReadiness;
        $readinessShowIdentity = false;
        $readinessShowStaffNotes = false;
        $readinessShowStaffLinks = false;
        require dirname(__DIR__) . '/partials/readiness-detail.php';
        ?>
      </div>
    </section>
  <?php endif; ?>

  <?php if ($profiles !== []): ?>
    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3 mb-4">
      <?php foreach ($children as $child): ?>
        <?php $cw = $profiles[(int) $child['id']]['summary'] ?? null; ?>
        <?php if ($cw === null) { continue; } ?>
        <div class="col">
          <div class="card h-100<?= (int) ($student['id'] ?? 0) === (int) $child['id'] ? ' border-primary' : '' ?>">
            <div class="card-body">
              <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                <a class="fw-semibold text-decoration-none" href="/portal/family?guardian_id=<?= (int) ($guardian['id'] ?? 0) ?>&student_id=<?= (int) $child['id'] ?>"><?= e((string) $child['full_name']) ?></a>
                <span class="badge text-bg-light border" dir="ltr"><?= $cw['attendance_rate'] === null ? '—' : e((string) $cw['attendance_rate']) . '%' ?></span>
              </div>
              <div class="small text-muted d-flex flex-wrap gap-3">
                <span><?= e(__('portal.homework')) ?>: <span dir="ltr"><?= $cw['homework_completion'] === null ? '—' : e((string) $cw['homework_completion']) . '%' ?></span></span>
                <span><?= e(__('portal.projects_active')) ?>: <span dir="ltr"><?= (int) $cw['projects_active'] ?></span></span>
                <span><?= e(__('portal.exam_average')) ?>: <span dir="ltr"><?= $cw['exam_average'] === null ? '—' : e((string) $cw['exam_average']) . '%' ?></span></span>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($student !== null && $p !== null && $w !== null): ?>
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
      <h2 class="h5 mb-0"><?= e((string) $student['full_name']) ?></h2>
      <?php if (!empty($w['enrollment']['class_name'])): ?>
        <span class="badge text-bg-light border"><?= icon('chalkboard') ?> <?= e((string) $w['enrollment']['class_name']) ?></span>
      <?php endif; ?>
      <?php if (!empty($student['student_code'])): ?>
        <span class="badge text-bg-light border" dir="ltr"><?= e((string) $student['student_code']) ?></span>
      <?php endif; ?>
      <span class="badge text-bg-light border"><?= e(__('portal.child_profile')) ?></span>
    </div>

    <div class="row row-cols-2 row-cols-lg-4 g-3 mb-4">
      <div class="col"><div class="card h-100"><div class="card-body">
        <div class="text-muted small"><?= e(__('portal.overall_attendance_rate')) ?></div>
        <div class="fs-3 fw-bold" dir="ltr"><?= $summary['attendance_rate'] === null ? '—' : e((string) $summary['attendance_rate']) . '%' ?></div>
      </div></div></div>
      <div class="col"><div class="card h-100"><div class="card-body">
        <div class="text-muted small"><?= e(__('portal.homework_completion')) ?></div>
        <div class="fs-3 fw-bold" dir="ltr"><?= $summary['homework_completion'] === null ? '—' : e((string) $summary['homework_completion']) . '%' ?></div>
        <div class="small text-muted"><?= (int) $summary['homework_pending'] ?> <?= e(__('portal.homework_pending')) ?></div>
      </div></div></div>
      <div class="col"><div class="card h-100"><div class="card-body">
        <div class="text-muted small"><?= e(__('portal.exam_average')) ?></div>
        <div class="fs-3 fw-bold" dir="ltr"><?= $summary['exam_average'] === null ? '—' : e((string) $summary['exam_average']) . '%' ?></div>
        <div class="small text-muted"><span dir="ltr"><?= (int) $summary['exams_published'] ?></span> <?= e(__('portal.published_exams')) ?></div>
      </div></div></div>
      <div class="col"><div class="card h-100<?= (float) $p['balance'] > 0 ? ' border-warning' : '' ?>"><div class="card-body">
        <div class="text-muted small"><?= e(__('portal.outstanding')) ?></div>
        <div class="fs-3 fw-bold" dir="ltr"><?= e(money($p['balance'])) ?></div>
      </div></div></div>
    </div>

    <section class="card mb-4" aria-labelledby="family-results-title">
      <div class="card-header d-flex align-items-center gap-2"><?= icon('star') ?><span id="family-results-title" class="fw-semibold"><?= e(__('portal.my_results')) ?></span></div>
      <?php if ($w['exams'] === []): ?>
        <div class="card-body"><p class="text-muted small mb-0"><?= e(__('portal.no_exam_scores')) ?></p></div>
      <?php else: ?>
        <div class="table-responsive"><table class="table table-hover align-middle mb-0 n-table-stack">
          <thead class="table-light"><tr><th><?= e(__('exams.exam')) ?></th><th><?= e(__('subjects.subject')) ?></th><th><?= e(__('exams.score')) ?></th><th><?= e(__('exams.grade_band')) ?></th></tr></thead>
          <tbody>
          <?php foreach ($w['exams'] as $sc): ?>
            <tr>
              <td data-label="<?= e(__('exams.exam')) ?>" class="fw-semibold"><?= e(currentLocale() === 'ar' ? (string) $sc['exam_name_ar'] : (string) $sc['exam_name_en']) ?></td>
              <td data-label="<?= e(__('subjects.subject')) ?>"><?= e(currentLocale() === 'ar' ? (string) $sc['subject_name_ar'] : (string) $sc['subject_name_en']) ?></td>
              <td data-label="<?= e(__('exams.score')) ?>" dir="ltr" class="font-monospace fw-bold"><?= (float) $sc['score'] ?> / <?= (float) $sc['max_score'] ?></td>
              <td data-label="<?= e(__('exams.grade_band')) ?>">
                <?php if (!empty($sc['band_label'])): ?><span class="badge <?= ($sc['is_passing'] ?? true) === false ? 'text-bg-danger' : 'text-bg-success' ?>"><?= e((string) $sc['band_label']) ?></span> <?php endif; ?>
                <span class="small text-body-secondary" dir="ltr"><?= $sc['percentage'] === null ? '—' : number_format((float) $sc['percentage'], 1) . '%' ?></span>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </section>

    <div class="row g-4 mb-4">
      <div class="col-lg-7">
        <section class="card h-100" aria-labelledby="family-hw-title">
          <div class="card-header d-flex align-items-center justify-content-between gap-2">
            <span class="d-flex align-items-center gap-2"><?= icon('clipboard-list') ?><span id="family-hw-title" class="fw-semibold"><?= e(__('portal.homework')) ?></span></span>
            <span class="small text-muted"><?= (int) ($w['homework']['summary']['assigned'] ?? 0) ?> <?= e(__('portal.assigned')) ?></span>
          </div>
          <?php $hwRows = array_slice($w['homework']['rows'] ?? [], 0, 10); ?>
          <?php if ($hwRows === []): ?>
            <div class="card-body"><p class="text-muted small mb-0"><?= e(__('portal.no_homework')) ?></p></div>
          <?php else: ?>
            <div class="table-responsive"><table class="table table-hover align-middle mb-0 n-table-stack">
              <thead class="table-light"><tr><th><?= e(__('homework.title_field')) ?></th><th><?= e(__('homework.due_on')) ?></th><th><?= e(__('homework.status')) ?></th><th><?= e(__('homework.feedback')) ?></th></tr></thead>
              <tbody>
              <?php foreach ($hwRows as $row): ?>
                <tr>
                  <td data-label="<?= e(__('homework.title_field')) ?>"><span class="fw-semibold"><?= e((string) $row['title']) ?></span><div class="small text-muted"><?= e(currentLocale() === 'ar' ? (string) $row['subject_ar'] : (string) $row['subject_en']) ?></div></td>
                  <td data-label="<?= e(__('homework.due_on')) ?>" dir="ltr"><?= e((string) $row['due_on']) ?></td>
                  <td data-label="<?= e(__('homework.status')) ?>">
                    <?php $rs = (string) ($row['review_status'] ?? 'pending'); ?>
                    <span class="badge text-bg-<?= $rs === 'missing' ? 'danger' : ($rs === 'submitted' ? 'info' : ($rs === 'reviewed' ? 'success' : 'secondary')) ?>"><?= e(__('homework.review_' . $rs)) ?></span>
                  </td>
                  <td data-label="<?= e(__('homework.feedback')) ?>" class="small"><?= e((string) ($row['feedback'] ?? '—')) ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table></div>
          <?php endif; ?>
        </section>
      </div>

      <div class="col-lg-5">
        <section class="card h-100" aria-labelledby="family-att-title">
          <div class="card-header d-flex align-items-center gap-2"><?= icon('check-circle') ?><span id="family-att-title" class="fw-semibold"><?= e(__('portal.attendance_detail')) ?></span></div>
          <div class="card-body">
            <?php $att = $w['attendance']; ?>
            <?php if ($att === null): ?>
              <p class="text-muted small mb-0"><?= e(__('portal.no_attendance_records')) ?></p>
            <?php else: ?>
              <ul class="list-group list-group-flush small mb-2">
                <li class="list-group-item d-flex justify-content-between"><span><?= e(__('attendance.status_present')) ?></span><strong class="text-success" dir="ltr"><?= (int) $att['present_count'] ?></strong></li>
                <li class="list-group-item d-flex justify-content-between"><span><?= e(__('attendance.status_late')) ?></span><strong class="text-warning" dir="ltr"><?= (int) $att['late_count'] ?></strong></li>
                <li class="list-group-item d-flex justify-content-between"><span><?= e(__('attendance.status_excused')) ?></span><strong class="text-info" dir="ltr"><?= (int) $att['excused_count'] ?></strong></li>
                <li class="list-group-item d-flex justify-content-between"><span><?= e(__('attendance.status_absent')) ?></span><strong class="text-danger" dir="ltr"><?= (int) $att['absent_count'] ?></strong></li>
              </ul>
              <?php if (($p['attendance_events'] ?? []) !== []): ?>
                <div class="small text-muted mb-1"><?= e(__('portal.recent_events')) ?></div>
                <ul class="list-unstyled small mb-0">
                  <?php foreach ($p['attendance_events'] as $event): ?>
                    <li class="d-flex justify-content-between border-bottom py-1"><time dir="ltr"><?= e((string) $event['record_date']) ?></time><span class="badge text-bg-light border"><?= e(__('attendance.status_' . (string) $event['status'])) ?></span></li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </section>
      </div>
    </div>

    <div class="row g-4 mb-4">
      <div class="col-lg-6">
        <section class="card h-100" aria-labelledby="family-project-title">
          <div class="card-header d-flex align-items-center gap-2"><?= icon('layers') ?><span id="family-project-title" class="fw-semibold"><?= e(__('portal.projects')) ?></span></div>
          <div class="card-body">
            <?php if ($w['projects']['rows'] === []): ?><p class="text-muted small mb-0"><?= e(__('portal.no_projects')) ?></p>
            <?php else: ?><ul class="list-unstyled mb-0">
              <?php foreach (array_slice($w['projects']['rows'], 0, 5) as $project): ?>
                <li class="py-2 border-bottom d-flex justify-content-between gap-2">
                  <span class="small fw-semibold"><?= e(currentLocale() === 'ar' ? (string) $project['title_ar'] : (string) $project['title_en']) ?></span>
                  <span class="small text-muted text-end">
                    <span class="badge text-bg-light border"><?= e(__('projects.status_' . (string) $project['status'])) ?></span>
                    <?php if (!empty($project['due_on'])): ?><span class="d-block" dir="ltr"><?= e((string) $project['due_on']) ?></span><?php endif; ?>
                  </span>
                </li>
              <?php endforeach; ?>
            </ul><?php endif; ?>
          </div>
        </section>
      </div>
      <div class="col-lg-6">
        <section class="card h-100" aria-labelledby="family-feedback-title">
          <div class="card-header d-flex align-items-center gap-2"><?= icon('clipboard-check') ?><span id="family-feedback-title" class="fw-semibold"><?= e(__('portal.classroom_feedback')) ?></span></div>
          <div class="card-body">
            <?php if ($w['rubrics']['rows'] === []): ?><p class="text-muted small mb-0"><?= e(__('portal.no_classroom_feedback')) ?></p>
            <?php else: ?>
              <ul class="list-unstyled mb-0">
                <?php foreach (array_slice($w['rubrics']['rows'], 0, 5) as $observation): ?>
                  <li class="py-2 border-bottom d-flex justify-content-between gap-2">
                    <span class="small"><?= e(currentLocale() === 'ar' ? (string) $observation['rubric_ar'] : (string) $observation['rubric_en']) ?></span>
                    <span class="small text-muted"><span dir="ltr"><?= e((string) $observation['observed_on']) ?></span><?php if ($observation['percent'] !== null): ?> · <span dir="ltr"><?= e((string) $observation['percent']) ?>%</span><?php endif; ?></span>
                  </li>
                <?php endforeach; ?>
              </ul>
              <p class="small text-muted mb-0 mt-2"><?= e(__('rubrics.not_grades_note')) ?></p>
            <?php endif; ?>
          </div>
        </section>
      </div>
    </div>

    <section class="card mb-4" aria-labelledby="family-assess-title">
      <div class="card-header d-flex align-items-center gap-2"><?= icon('clipboard-check') ?><span id="family-assess-title" class="fw-semibold"><?= e(__('portal.weekly_assessments')) ?></span><span class="badge text-bg-light border ms-auto" dir="ltr"><?= (int) ($w['weekly']['summary']['recorded'] ?? 0) ?></span></div>
      <?php $weeklyRows = $w['weekly']['rows'] ?? []; ?>
      <?php if ($weeklyRows === []): ?>
        <div class="card-body"><p class="text-muted small mb-0"><?= e(__('portal.no_weekly_assessments')) ?></p></div>
      <?php else: ?>
        <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 n-table-stack">
          <thead class="table-light"><tr><th><?= e(__('common.date')) ?></th><th><?= e(__('subjects.subject')) ?></th><th><?= e(__('assessments.title')) ?></th><th><?= e(__('common.status')) ?></th><th><?= e(__('exams.score')) ?></th></tr></thead>
          <tbody>
          <?php foreach ($weeklyRows as $row): ?>
            <tr>
              <td data-label="<?= e(__('common.date')) ?>" dir="ltr"><?= e((string) $row['assessment_date']) ?></td>
              <td data-label="<?= e(__('subjects.subject')) ?>"><?= e(currentLocale() === 'ar' ? (string) $row['subject_ar'] : (string) $row['subject_en']) ?></td>
              <td data-label="<?= e(__('assessments.title')) ?>"><?= e((string) $row['title']) ?></td>
              <td data-label="<?= e(__('common.status')) ?>"><span class="badge text-bg-light border"><?= e(__('assessments.status_' . (string) $row['status'])) ?></span></td>
              <td data-label="<?= e(__('exams.score')) ?>" dir="ltr" class="font-monospace"><?= $row['score'] === null ? '—' : e((string) $row['score']) . ' / ' . e((string) $row['max_score']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </section>

    <div class="row g-4 mb-4">
      <div class="col-lg-6">
        <section class="card h-100" aria-labelledby="family-messages-title">
          <div class="card-header d-flex align-items-center gap-2"><?= icon('bell') ?><span id="family-messages-title" class="fw-semibold"><?= e(__('portal.communication')) ?></span></div>
          <div class="card-body">
            <?php if (($p['messages'] ?? []) === []): ?><p class="text-muted small mb-0"><?= e(__('portal.no_messages')) ?></p>
            <?php else: ?><ul class="list-unstyled mb-0">
              <?php foreach ($p['messages'] as $message): ?>
                <li class="py-2 border-bottom">
                  <div class="d-flex justify-content-between gap-2">
                    <span class="small fw-semibold"><?= e(currentLocale() === 'ar' ? (string) $message['title_ar'] : (string) $message['title_en']) ?></span>
                    <time class="small text-muted" dir="ltr"><?= e(substr((string) $message['created_at'], 0, 10)) ?></time>
                  </div>
                  <div class="small text-muted"><?= e(currentLocale() === 'ar' ? (string) $message['body_ar'] : (string) $message['body_en']) ?></div>
                </li>
              <?php endforeach; ?>
            </ul>
            <a class="small d-inline-block mt-2" href="/notifications"><?= e(__('notifications.title')) ?></a><?php endif; ?>
          </div>
        </section>
      </div>
      <div class="col-lg-6">
        <section class="card h-100" aria-labelledby="family-calendar-title">
          <div class="card-header d-flex align-items-center gap-2"><?= icon('calendar') ?><span id="family-calendar-title" class="fw-semibold"><?= e(__('portal.upcoming_calendar')) ?></span></div>
          <div class="card-body">
            <?php if (($p['calendar'] ?? []) === []): ?><p class="text-muted small mb-0"><?= e(__('portal.no_upcoming_dates')) ?></p>
            <?php else: ?><ul class="list-unstyled mb-0">
              <?php foreach ($p['calendar'] as $event): ?>
                <li class="py-2 border-bottom d-flex justify-content-between gap-2">
                  <span class="small"><?= e((string) $event['title']) ?></span>
                  <time class="small text-muted" dir="ltr"><?= e((string) $event['date']) ?></time>
                </li>
              <?php endforeach; ?>
            </ul><?php endif; ?>
          </div>
        </section>
      </div>
    </div>

    <?php if (($w['support_goals'] ?? []) !== []): ?>
      <section class="card mb-4" aria-labelledby="family-goals-title">
        <div class="card-header d-flex align-items-center gap-2"><?= icon('target') ?><span id="family-goals-title" class="fw-semibold"><?= e(__('portal.support_goals')) ?></span></div>
        <div class="card-body"><ul class="list-unstyled mb-0">
          <?php foreach ($w['support_goals'] as $goal): ?>
            <li class="py-2 border-bottom d-flex justify-content-between gap-2">
              <span class="small fw-semibold"><?= e((string) $goal['target']) ?></span>
              <span class="small text-muted"><span class="badge text-bg-light border"><?= e(__('interventions.status_' . $goal['status'])) ?></span><?php if ($goal['review_on'] !== null): ?> <span dir="ltr"><?= e((string) $goal['review_on']) ?></span><?php endif; ?></span>
            </li>
          <?php endforeach; ?>
        </ul></div>
      </section>
    <?php endif; ?>

    <?php if (($p['invoices'] ?? []) !== []): ?>
      <section class="card mb-4" aria-labelledby="family-billing-title">
        <div class="card-header d-flex align-items-center justify-content-between gap-2">
          <span class="d-flex align-items-center gap-2"><?= icon('wallet') ?><span id="family-billing-title" class="fw-semibold"><?= e(__('portal.fees')) ?></span></span>
          <span class="small"><span class="text-body-secondary"><?= e(__('portal.outstanding')) ?>:</span> <strong class="text-primary" dir="ltr"><?= e(money($p['balance'])) ?></strong></span>
        </div>
        <div class="table-responsive"><table class="table table-hover align-middle mb-0 n-table-stack">
          <thead class="table-light"><tr><th><?= e(__('finance.fee_title')) ?></th><th><?= e(__('finance.due_date')) ?></th><th><?= e(__('finance.amount')) ?></th><th><?= e(__('finance.paid')) ?></th><th><?= e(__('finance.status')) ?></th></tr></thead>
          <tbody>
          <?php foreach ($p['invoices'] as $invoice): ?>
            <tr>
              <td data-label="<?= e(__('finance.fee_title')) ?>" class="fw-semibold"><?= e((string) $invoice['title']) ?></td>
              <td data-label="<?= e(__('finance.due_date')) ?>" dir="ltr" class="small"><?= e((string) $invoice['due_date']) ?></td>
              <td data-label="<?= e(__('finance.amount')) ?>" dir="ltr" class="font-monospace"><?= e(money($invoice['total_amount'])) ?></td>
              <td data-label="<?= e(__('finance.paid')) ?>" dir="ltr" class="font-monospace"><?= e(money($invoice['paid_amount'])) ?></td>
              <td data-label="<?= e(__('finance.status')) ?>">
                <span class="badge <?= ((string) $invoice['status']) === 'paid' ? 'text-bg-success' : (((string) $invoice['status']) === 'cancelled' ? 'text-bg-secondary' : 'text-bg-warning') ?>"><?= e(__('finance.status_' . (string) $invoice['status'])) ?></span>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      </section>
    <?php endif; ?>
  <?php endif; ?>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
