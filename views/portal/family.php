<?php
/**
 * Family portal — mobile first.
 *
 * This is the screen a parent opens on a phone at the school gate. It is built
 * around three questions, in order: which child, how are they doing, and what
 * needs my attention today. It is deliberately not a shrunk desktop dashboard:
 * the child switcher is a horizontal strip, the headline is one card, and the
 * detail sections are anchors reached from a fixed bottom bar.
 *
 * Every figure comes from PortalService::childProfile(), which composes the
 * owning modules. The controller has already restricted the children to
 * verified guardian relationships, so no id in this page can widen access.
 *
 * @var array $guardians @var ?array $guardian @var array $children @var ?array $student
 * @var array<int,array<string,mixed>> $profiles @var ?array $profile
 * @var bool $canSwitchIdentity @var array $dayLabels @var ?array $familyReadiness
 */
$pageTitle = __('portal.mobile_title');
$activeNav = 'portal-family';
$p = $profile;
$w = $p['workspace'] ?? null;
$summary = $p['summary'] ?? null;
$childCount = count($children);
$attendanceRate = $summary['attendance_rate'] ?? null;
$ringRadius = 26;
$ringCircumference = 2 * M_PI * $ringRadius;
$ringOffset = $attendanceRate === null ? $ringCircumference : $ringCircumference * (1 - ((float) $attendanceRate / 100));
ob_start(); ?>
<p class="n-hero-sub"><?= e(__('portal.family_subtitle', ['name' => $guardian['full_name'] ?? 'Guardian'])) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean(); ob_start(); ?>
<?php if ($canSwitchIdentity && $guardians !== []): ?>
  <form method="get" action="/portal/family" class="d-flex gap-2 align-items-center">
    <label class="small text-muted text-nowrap" for="family-guardian"><?= e(__('guardians.guardian')) ?>:</label>
    <select class="form-select form-select-sm" id="family-guardian" name="guardian_id" data-auto-submit>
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
<div class="n-family">

  <?php if ($childCount > 1): ?>
    <nav class="nf-child-strip" aria-label="<?= e(__('portal.child_switch')) ?>">
      <?php foreach ($children as $c): ?>
        <?php
        $active = (int) ($student['id'] ?? 0) === (int) $c['id'];
        $cw = $profiles[(int) $c['id']]['summary'] ?? null;
        ?>
        <a class="nf-child-chip<?= $active ? ' is-active' : '' ?>"
           href="/portal/family?guardian_id=<?= (int) ($guardian['id'] ?? 0) ?>&student_id=<?= (int) $c['id'] ?>#overview"
           <?= $active ? 'aria-current="true"' : '' ?>>
          <span class="nf-child-avatar" aria-hidden="true"><?= e(mb_substr((string) $c['full_name'], 0, 1)) ?></span>
          <span class="nf-child-copy">
            <strong><?= e((string) $c['full_name']) ?></strong>
            <small><?= e((string) ($c['class_name'] ?? __('portal.class_label'))) ?></small>
          </span>
          <?php if ($cw !== null && $cw['attendance_rate'] !== null): ?>
            <span class="nf-child-rate" dir="ltr"><?= e((string) $cw['attendance_rate']) ?>%</span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
  <?php endif; ?>

  <?php if ($student !== null && $p !== null && $w !== null): ?>
    <section class="nf-hero" id="overview" aria-labelledby="nf-child-name">
      <div class="nf-hero-main">
        <span class="nf-avatar" aria-hidden="true"><?= e(mb_substr((string) $student['full_name'], 0, 1)) ?></span>
        <div class="nf-hero-copy">
          <h2 class="nf-child-name" id="nf-child-name"><?= e((string) $student['full_name']) ?></h2>
          <p class="nf-child-meta">
            <?php if (!empty($w['enrollment']['class_name'])): ?>
              <span class="nf-pill"><?= icon('chalkboard', 'n-icon-sm') ?><?= e((string) $w['enrollment']['class_name']) ?></span>
            <?php endif; ?>
            <?php if (!empty($student['student_code'])): ?>
              <span class="nf-pill" dir="ltr"><?= e((string) $student['student_code']) ?></span>
            <?php endif; ?>
          </p>
        </div>
        <div class="nf-ring" role="img"
             aria-label="<?= e(__('portal.overall_attendance_rate')) ?>: <?= $attendanceRate === null ? '—' : e((string) $attendanceRate) . '%' ?>">
          <svg viewBox="0 0 64 64" aria-hidden="true">
            <circle class="nf-ring-track" cx="32" cy="32" r="<?= $ringRadius ?>"></circle>
            <circle class="nf-ring-value" cx="32" cy="32" r="<?= $ringRadius ?>"
                    stroke-dasharray="<?= round($ringCircumference, 2) ?>"
                    stroke-dashoffset="<?= round($ringOffset, 2) ?>"></circle>
          </svg>
          <span class="nf-ring-label" dir="ltr"><?= $attendanceRate === null ? '—' : e((string) $attendanceRate) . '%' ?></span>
        </div>
      </div>
      <p class="nf-ring-caption"><?= e(__('portal.overall_attendance_rate')) ?></p>

      <div class="nf-metrics">
        <a class="nf-metric" href="#results">
          <span class="nf-metric-label"><?= e(__('portal.exam_average')) ?></span>
          <strong dir="ltr"><?= $summary['exam_average'] === null ? '—' : e((string) $summary['exam_average']) . '%' ?></strong>
          <small><?= (int) $summary['exams_published'] ?> <?= e(__('portal.published_exams')) ?></small>
        </a>
        <a class="nf-metric" href="#homework">
          <span class="nf-metric-label"><?= e(__('portal.homework_completion')) ?></span>
          <strong dir="ltr"><?= $summary['homework_completion'] === null ? '—' : e((string) $summary['homework_completion']) . '%' ?></strong>
          <small><?= (int) $summary['homework_pending'] ?> <?= e(__('portal.homework_pending')) ?></small>
        </a>
        <a class="nf-metric" href="#fees">
          <span class="nf-metric-label"><?= e(__('portal.finance_balance')) ?></span>
          <strong dir="ltr" class="<?= (float) $p['balance'] > 0 ? 'text-warning-emphasis' : '' ?>"><?= e(money($p['balance'])) ?></strong>
          <small><?= e(__('portal.outstanding')) ?></small>
        </a>
        <a class="nf-metric" href="#subjects">
          <span class="nf-metric-label"><?= e(__('portal.projects_active')) ?></span>
          <strong dir="ltr"><?= (int) $summary['projects_active'] ?></strong>
          <small><?= e(__('portal.projects')) ?></small>
        </a>
      </div>

      <nav class="nf-quick" aria-label="<?= e(__('portal.quick_actions')) ?>">
        <a href="#results"><?= icon('star') ?><span><?= e(__('portal.view_results')) ?></span></a>
        <a href="#attendance"><?= icon('check-circle') ?><span><?= e(__('portal.view_attendance')) ?></span></a>
        <a href="#homework"><?= icon('clipboard-list') ?><span><?= e(__('portal.view_homework')) ?></span></a>
        <a href="#fees"><?= icon('wallet') ?><span><?= e(__('portal.view_fees')) ?></span></a>
      </nav>
    </section>

    <?php if (!empty($p['announcements'])): ?>
      <section class="nf-section" aria-labelledby="nf-announcements">
        <div class="nf-section-head">
          <?= icon('bell') ?><h3 id="nf-announcements"><?= e(__('portal.announcements')) ?></h3>
        </div>
        <div class="nf-announcements">
          <?php foreach ($p['announcements'] as $notice): ?>
            <?php $priority = (string) $notice['priority']; ?>
            <article class="nf-announcement nf-priority-<?= e($priority) ?>">
              <div class="nf-announcement-top">
                <strong><?= e(currentLocale() === 'ar' ? (string) $notice['title_ar'] : (string) $notice['title_en']) ?></strong>
                <?php if ($priority !== 'normal'): ?>
                  <span class="nf-pill nf-pill-<?= e($priority) ?>"><?= e(__('announcements.priority.' . $priority)) ?></span>
                <?php endif; ?>
              </div>
              <p><?= nl2br(e(currentLocale() === 'ar' ? (string) $notice['body_ar'] : (string) $notice['body_en'])) ?></p>
              <?php if (!empty($notice['publish_at'])): ?>
                <time dir="ltr"><?= e(mb_substr((string) $notice['publish_at'], 0, 10)) ?></time>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; ?>

    <section class="nf-section" id="upcoming" aria-labelledby="family-calendar-title">
        <div class="nf-section-head">
          <?= icon('calendar') ?><h3 id="family-calendar-title"><?= e(__('portal.upcoming_calendar')) ?></h3>
        </div>
        <div class="card"><div class="card-body">
          <?php if (($p['calendar'] ?? []) === []): ?>
            <p class="text-muted small mb-0"><?= e(__('portal.no_upcoming_dates')) ?></p>
          <?php else: ?>
            <ul class="list-unstyled mb-0">
              <?php foreach ($p['calendar'] as $event): ?>
                <li class="py-2 border-bottom d-flex justify-content-between gap-2">
                  <span class="small"><?= e((string) $event['title']) ?></span>
                  <time class="small text-muted" dir="ltr"><?= e((string) $event['date']) ?></time>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div></div>
    </section>

    <?php if (!empty($w['support_goals'])): ?>
      <section class="nf-section" aria-labelledby="family-goals-title">
        <div class="nf-section-head">
          <?= icon('target') ?><h3 id="family-goals-title"><?= e(__('portal.support_goals')) ?></h3>
        </div>
        <div class="card"><div class="card-body">
          <ul class="list-unstyled mb-0">
            <?php foreach ($w['support_goals'] as $goal): ?>
              <li class="py-2 border-bottom d-flex justify-content-between gap-2">
                <span class="small fw-semibold"><?= e((string) $goal['target']) ?></span>
                <span class="small text-muted">
                  <span class="badge text-bg-light border"><?= e(__('interventions.status_' . $goal['status'])) ?></span>
                  <?php if ($goal['review_on'] !== null): ?><span dir="ltr"><?= e((string) $goal['review_on']) ?></span><?php endif; ?>
                </span>
              </li>
            <?php endforeach; ?>
          </ul>
        </div></div>
      </section>
    <?php endif; ?>

    <?php if (!empty($familyReadiness)): ?>
      <section class="nf-section" aria-labelledby="family-readiness-title">
        <div class="nf-section-head">
          <?= icon('graduation-cap') ?><h3 id="family-readiness-title"><?= e(__('baccalaureate.title')) ?></h3>
        </div>
        <div class="card">
          <div class="card-body">
            <?php
            $detail = $familyReadiness;
            $readinessShowIdentity = false;
            $readinessShowStaffNotes = false;
            $readinessShowStaffLinks = false;
            require dirname(__DIR__) . '/partials/readiness-detail.php';
            ?>
          </div>
        </div>
      </section>
    <?php endif; ?>

    <section class="nf-section" id="subjects" aria-labelledby="nf-subjects">
      <div class="nf-section-head">
        <?= icon('book-open') ?><h3 id="nf-subjects"><?= e(__('portal.subjects')) ?></h3>
      </div>
      <?php if (empty($p['subject_performance'])): ?>
        <div class="card"><div class="card-body"><p class="text-muted small mb-0"><?= e(__('portal.no_subject_data')) ?></p></div></div>
      <?php else: ?>
        <div class="nf-subjects">
          <?php foreach ($p['subject_performance'] as $subject): ?>
            <?php $avg = (float) $subject['average']; $tone = $avg < 50 ? 'danger' : ($avg < 65 ? 'warning' : ($avg >= 85 ? 'success' : 'primary')); ?>
            <div class="nf-subject">
              <div class="nf-subject-top">
                <span><?= e(currentLocale() === 'ar' ? (string) $subject['name_ar'] : (string) $subject['name_en']) ?></span>
                <strong dir="ltr"><?= e((string) $subject['average']) ?>%</strong>
              </div>
              <div class="nf-bar" role="img" aria-label="<?= e((string) $subject['average']) ?>%">
                <span class="nf-bar-fill bg-<?= e($tone) ?>" style="width: <?= max(2, min(100, $avg)) ?>%"></span>
              </div>
              <div class="nf-subject-meta">
                <span><?= (int) $subject['assessments'] ?> <?= e(__('portal.assessments')) ?></span>
                <span><?= e(__('portal.best_result')) ?>: <b dir="ltr"><?= e((string) $subject['best']) ?>%</b></span>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <section class="nf-section" id="attendance" aria-labelledby="nf-attendance">
      <div class="nf-section-head">
        <?= icon('check-circle') ?><h3 id="nf-attendance"><?= e(__('portal.attendance_history')) ?></h3>
      </div>
      <div class="card">
        <div class="card-body">
          <?php $att = $w['attendance']; ?>
          <?php if ($att !== null): ?>
            <div class="nf-att-summary">
              <span><b class="text-success" dir="ltr"><?= (int) $att['present_count'] ?></b> <?= e(__('attendance.status_present')) ?></span>
              <span><b class="text-warning" dir="ltr"><?= (int) $att['late_count'] ?></b> <?= e(__('attendance.status_late')) ?></span>
              <span><b class="text-danger" dir="ltr"><?= (int) $att['excused_count'] ?></b> <?= e(__('attendance.status_excused')) ?></span>
            </div>
          <?php endif; ?>
          <?php if (empty($p['attendance_history'])): ?>
            <p class="text-muted small mb-0"><?= e(__('portal.no_attendance_records')) ?></p>
          <?php else: ?>
            <ol class="nf-days" aria-label="<?= e(__('portal.attendance_history')) ?>">
              <?php foreach (array_slice(array_reverse($p['attendance_history']), -14) as $day): ?>
                <?php $st = (string) $day['status']; ?>
                <li class="nf-day nf-day-<?= e($st) ?>" title="<?= e(__('portal.status_' . $st)) ?>">
                  <span class="nf-day-dot" aria-hidden="true"></span>
                  <time dir="ltr"><?= e(date('d/m', strtotime((string) $day['record_date']))) ?></time>
                  <span class="visually-hidden"><?= e(__('portal.status_' . $st)) ?></span>
                </li>
              <?php endforeach; ?>
            </ol>
            <p class="nf-legend"><?= e(__('portal.attendance_legend')) ?></p>
          <?php endif; ?>
          <?php if (!empty($p['attendance_events'])): ?>
            <ul class="nf-events">
              <?php foreach ($p['attendance_events'] as $event): ?>
                <li>
                  <span class="nf-pill nf-pill-<?= e((string) $event['status']) ?>"><?= e(__('portal.status_' . (string) $event['status'])) ?></span>
                  <time dir="ltr"><?= e((string) $event['record_date']) ?></time>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <section class="nf-section" id="homework" aria-labelledby="nf-homework">
      <div class="nf-section-head">
        <?= icon('clipboard-list') ?><h3 id="nf-homework"><?= e(__('portal.homework')) ?></h3>
        <span class="nf-count" dir="ltr"><?= count($w['homework']['rows'] ?? []) ?></span>
      </div>
      <?php $hwRows = array_slice($w['homework']['rows'] ?? [], 0, 8); ?>
      <?php if ($hwRows === []): ?>
        <div class="card"><div class="card-body"><p class="text-muted small mb-0"><?= e(__('portal.no_homework')) ?></p></div></div>
      <?php else: ?>
        <div class="nf-homework">
          <?php foreach ($hwRows as $row): ?>
            <?php $rs = (string) ($row['review_status'] ?? 'pending'); ?>
            <article class="nf-hw">
              <div class="nf-hw-top">
                <strong><?= e((string) $row['title']) ?></strong>
                <span class="nf-pill nf-pill-<?= e($rs) ?>"><?= e(__('homework.review_' . $rs)) ?></span>
              </div>
              <p class="nf-hw-meta">
                <?= e(currentLocale() === 'ar' ? (string) $row['subject_ar'] : (string) $row['subject_en']) ?>
                <span aria-hidden="true">·</span>
                <?= e(__('homework.due_on')) ?> <time dir="ltr"><?= e((string) $row['due_on']) ?></time>
              </p>
              <?php if (!empty($row['feedback'])): ?>
                <p class="nf-hw-feedback"><?= icon('info-circle', 'n-icon-sm') ?><?= e((string) $row['feedback']) ?></p>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <section class="nf-section" id="results" aria-labelledby="nf-results">
      <div class="nf-section-head">
        <?= icon('star') ?><h3 id="nf-results"><?= e(__('portal.my_results')) ?></h3>
      </div>
      <?php if ($w['exams'] === []): ?>
        <div class="card"><div class="card-body"><p class="text-muted small mb-0"><?= e(__('portal.no_exam_scores')) ?></p></div></div>
      <?php else: ?>
        <div class="nf-results">
          <?php foreach ($w['exams'] as $sc): ?>
            <article class="nf-result">
              <div class="nf-result-main">
                <strong><?= e(currentLocale() === 'ar' ? (string) $sc['exam_name_ar'] : (string) $sc['exam_name_en']) ?></strong>
                <small><?= e(currentLocale() === 'ar' ? (string) $sc['subject_name_ar'] : (string) $sc['subject_name_en']) ?></small>
              </div>
              <div class="nf-result-score">
                <b dir="ltr"><?= (float) $sc['score'] ?> / <?= (float) $sc['max_score'] ?></b>
                <?php if (!empty($sc['band_label'])): ?>
                  <span class="nf-pill <?= ($sc['is_passing'] ?? true) === false ? 'nf-pill-absent' : 'nf-pill-present' ?>"><?= e((string) $sc['band_label']) ?></span>
                <?php endif; ?>
                <?php if ($sc['percentage'] !== null): ?>
                  <small dir="ltr"><?= number_format((float) $sc['percentage'], 1) ?>%</small>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <section class="nf-section" id="fees" aria-labelledby="nf-fees">
      <div class="nf-section-head">
        <?= icon('wallet') ?><h3 id="nf-fees"><?= e(__('portal.outstanding')) ?></h3>
        <span class="nf-count" dir="ltr"><?= e(money($p['balance'])) ?></span>
      </div>
      <?php if (empty($p['invoices'])): ?>
        <div class="card"><div class="card-body"><p class="text-muted small mb-0"><?= e(__('portal.no_invoices')) ?></p></div></div>
      <?php else: ?>
        <div class="nf-invoices">
          <?php foreach ($p['invoices'] as $invoice): ?>
            <article class="nf-invoice">
              <div>
                <strong><?= e((string) $invoice['title']) ?></strong>
                <small dir="ltr"><?= e((string) $invoice['invoice_number']) ?></small>
              </div>
              <div class="text-end">
                <b dir="ltr"><?= e(money((float) $invoice['total_amount'] - (float) $invoice['discount_amount'] - (float) $invoice['paid_amount'])) ?></b>
                <small><?= e(__('finance.status_' . (string) $invoice['status'])) ?></small>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <?php if (!empty($p['messages'])): ?>
      <section class="nf-section" aria-labelledby="nf-messages">
        <div class="nf-section-head">
          <?= icon('bell') ?><h3 id="nf-messages"><?= e(__('notifications.title')) ?></h3>
        </div>
        <div class="nf-messages">
          <?php foreach ($p['messages'] as $message): ?>
            <article class="nf-message">
              <strong><?= e((string) $message['title']) ?></strong>
              <p><?= e((string) $message['body']) ?></p>
              <time dir="ltr"><?= e((string) $message['created_at']) ?></time>
            </article>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; ?>

    <nav class="nf-bottom-nav" aria-label="<?= e(__('nav.menu')) ?>">
      <a href="#overview"><?= icon('home') ?><span><?= e(__('portal.overview')) ?></span></a>
      <a href="#results"><?= icon('star') ?><span><?= e(__('portal.view_results')) ?></span></a>
      <a href="#attendance"><?= icon('check-circle') ?><span><?= e(__('portal.view_attendance')) ?></span></a>
      <a href="#homework"><?= icon('clipboard-list') ?><span><?= e(__('portal.view_homework')) ?></span></a>
    </nav>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
