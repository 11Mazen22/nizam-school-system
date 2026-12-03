<?php
/**
 * One learner, from the teacher's side: the recorded evidence, a practical next
 * step, and the teacher's own private follow-up record.
 *
 * The controller has already proved the learner is in one of this teacher's
 * classes. Every figure here comes from the same service that produced the
 * attention list, so the detail page cannot tell a different story.
 *
 * @var array $teacher @var array $insight @var array $observations @var array $thresholds
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = (string) $insight['full_name'];
$activeNav = 'portal-teacher';
// An administrator reviewing a teacher's workspace keeps that teacher through
// every link and form; an ordinary teacher's own id is not put in the URL.
$teacherQuery = hasPermission('users.manage') ? '?teacher_id=' . (int) $teacher['id'] : '';
$status = (string) $insight['status'];
$tone = teacherStatusTone($status);
ob_start(); ?>
<p class="n-hero-sub">
  <?= e(__('portal.teacher_title')) ?>
  <span class="mx-2" aria-hidden="true">·</span>
  <?= e((string) $insight['class_name']) ?>
</p>
<?php $pageSubtitleHtml = (string) ob_get_clean(); ob_start(); ?>
<a class="btn btn-outline-secondary" href="/portal/teacher<?= $teacherQuery ?>"><?= icon('chevron-left', 'me-1 n-flip-rtl') ?><?= e(__('common.back')) ?></a>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<section class="card mb-4 border-<?= e($tone) ?>">
  <div class="card-body">
    <div class="d-flex flex-wrap align-items-start gap-3">
      <span class="n-user-avatar-badge fs-4" aria-hidden="true"><?= e(mb_substr((string) $insight['full_name'], 0, 1)) ?></span>
      <div class="flex-grow-1">
        <div class="d-flex flex-wrap align-items-center gap-2">
          <h2 class="h5 mb-0"><?= e((string) $insight['full_name']) ?></h2>
          <span class="badge text-bg-<?= e($tone) ?>"><?= e(teacherStatusLabel($status)) ?></span>
          <span class="badge text-bg-light border" dir="ltr"><?= e((string) $insight['student_code']) ?></span>
        </div>
        <div class="small text-muted mt-1">
          <?= e(currentLocale() === 'ar' ? (string) $insight['grade_name_ar'] : (string) $insight['grade_name_en']) ?>
          <span class="mx-1" aria-hidden="true">·</span>
          <?= e((string) $insight['class_name']) ?>
        </div>
      </div>
      <div class="text-end small text-muted">
        <div><?= e(__('teacher.scored')) ?>: <strong dir="ltr"><?= (int) $insight['scored_count'] ?></strong></div>
        <div><?= e(__('teacher.absences')) ?>: <strong dir="ltr"><?= (int) $insight['absences'] ?></strong></div>
        <div><?= e(__('teacher.missing_homework')) ?>: <strong dir="ltr"><?= (int) $insight['missing_homework'] ?></strong></div>
      </div>
    </div>
  </div>
</section>

<div class="row row-cols-2 row-cols-lg-4 g-3 mb-4">
  <div class="col"><div class="card h-100"><div class="card-body">
    <div class="text-muted small"><?= e(__('teacher.recent_average')) ?></div>
    <div class="fs-3 fw-bold" dir="ltr"><?= $insight['recent_average'] === null ? '—' : e((string) $insight['recent_average']) . '%' ?></div>
  </div></div></div>
  <div class="col"><div class="card h-100"><div class="card-body">
    <div class="text-muted small"><?= e(__('teacher.previous_average')) ?></div>
    <div class="fs-3 fw-bold" dir="ltr"><?= $insight['previous_average'] === null ? '—' : e((string) $insight['previous_average']) . '%' ?></div>
  </div></div></div>
  <div class="col"><div class="card h-100"><div class="card-body">
    <div class="text-muted small"><?= e(__('teacher.change')) ?></div>
    <div class="fs-3 fw-bold <?= $insight['change'] !== null && $insight['change'] < 0 ? 'text-danger' : ($insight['change'] !== null && $insight['change'] > 0 ? 'text-success' : '') ?>" dir="ltr">
      <?= $insight['change'] === null ? '—' : ($insight['change'] > 0 ? '+' : '') . e((string) $insight['change']) ?>
    </div>
  </div></div></div>
  <div class="col"><div class="card h-100"><div class="card-body">
    <div class="text-muted small"><?= e(__('teacher.attendance_rate')) ?></div>
    <div class="fs-3 fw-bold" dir="ltr"><?= $insight['attendance_rate'] === null ? '—' : e((string) $insight['attendance_rate']) . '%' ?></div>
  </div></div></div>
</div>

<div class="row g-4 mb-4">
  <div class="col-lg-7">
    <section class="card h-100" aria-labelledby="teacher-evidence-title">
      <div class="card-header d-flex align-items-center gap-2">
        <?= icon('clipboard-check') ?><span id="teacher-evidence-title" class="fw-semibold"><?= e(__('teacher.evidence')) ?></span>
      </div>
      <div class="card-body">
        <?php if ($insight['reasons'] === []): ?>
          <p class="text-muted small mb-0"><?= e(__('teacher.attention_empty')) ?></p>
        <?php else: ?>
          <ul class="list-unstyled mb-0">
            <?php foreach ($insight['reasons'] as $reason): ?>
              <li class="d-flex gap-2 py-2 border-bottom">
                <span class="badge text-bg-<?= !empty($reason['high']) ? 'danger' : 'light border' ?> align-self-start" aria-hidden="true">
                  <?= icon(!empty($reason['high']) ? 'alert-triangle' : 'info-circle') ?>
                </span>
                <span class="small"><?= e(teacherReasonText($reason)) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <?php if (empty($insight['data_sufficient']['academic'])): ?>
          <p class="small text-muted mt-3 mb-0"><?= icon('info-circle', 'me-1') ?><?= e(__('teacher.no_academic_data')) ?></p>
        <?php endif; ?>
        <?php if (empty($insight['data_sufficient']['attendance'])): ?>
          <p class="small text-muted mt-1 mb-0"><?= icon('info-circle', 'me-1') ?><?= e(__('teacher.no_attendance_data')) ?></p>
        <?php endif; ?>
      </div>
    </section>
  </div>

  <div class="col-lg-5">
    <section class="card h-100" aria-labelledby="teacher-actions-title">
      <div class="card-header d-flex align-items-center gap-2">
        <?= icon('target') ?><span id="teacher-actions-title" class="fw-semibold"><?= e(__('teacher.suggested')) ?></span>
      </div>
      <div class="card-body">
        <?php $actionTexts = array_values(array_filter(array_map('teacherActionText', $insight['actions']))); ?>
        <?php if ($actionTexts === []): ?>
          <p class="text-muted small mb-0"><?= e(__('teacher.action_continue')) ?></p>
        <?php else: ?>
          <ul class="mb-0 small">
            <?php foreach ($actionTexts as $actionText): ?>
              <li class="mb-2"><?= e($actionText) ?></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <p class="small text-muted mt-3 mb-0"><?= e(__('teacher.attention_hint')) ?></p>
      </div>
    </section>
  </div>
</div>

<section class="card mb-4" aria-labelledby="teacher-observation-title">
  <div class="card-header d-flex align-items-center gap-2">
    <?= icon('lock') ?><span id="teacher-observation-title" class="fw-semibold"><?= e(__('teacher.observation')) ?></span>
  </div>
  <div class="card-body">
    <p class="small text-muted"><?= e(__('teacher.observation_hint')) ?></p>
    <form method="post" action="/portal/teacher/student/<?= (int) $insight['student_id'] ?>/observations<?= $teacherQuery ?>" class="row g-3">
      <?= CsrfMiddleware::field() ?>
      <div class="col-md-4">
        <label class="form-label" for="obs-category"><?= e(__('teacher.category')) ?></label>
        <select class="form-select" id="obs-category" name="category">
          <?php foreach (\App\Services\TeacherInsightService::CATEGORIES as $category): ?>
            <option value="<?= e($category) ?>"><?= e(__('teacher.category_' . $category)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-8">
        <label class="form-label" for="obs-follow-up"><?= e(__('teacher.follow_up_on')) ?></label>
        <input class="form-control" type="date" id="obs-follow-up" name="follow_up_on" dir="ltr">
      </div>
      <div class="col-12">
        <label class="form-label" for="obs-text"><?= e(__('teacher.observation')) ?></label>
        <textarea class="form-control" id="obs-text" name="observation" rows="3" required maxlength="4000"
                  placeholder="<?= e(__('teacher.observation_hint')) ?>"></textarea>
      </div>
      <div class="col-12">
        <label class="form-label" for="obs-action"><?= e(__('teacher.action_taken')) ?></label>
        <textarea class="form-control" id="obs-action" name="action_taken" rows="2" maxlength="2000"></textarea>
      </div>
      <div class="col-12 text-end">
        <button class="btn btn-primary" type="submit"><?= icon('plus', 'me-1') ?><?= e(__('teacher.save_observation')) ?></button>
      </div>
    </form>
  </div>
</section>

<section class="card" aria-labelledby="teacher-timeline-title">
  <div class="card-header d-flex align-items-center gap-2">
    <?= icon('activity') ?><span id="teacher-timeline-title" class="fw-semibold"><?= e(__('teacher.timeline')) ?></span>
    <span class="badge text-bg-light border ms-auto" dir="ltr"><?= count($observations) ?></span>
  </div>
  <?php if ($observations === []): ?>
    <div class="card-body"><p class="text-muted small mb-0"><?= e(__('teacher.no_observations')) ?></p></div>
  <?php else: ?>
    <div class="card-body">
      <?php foreach ($observations as $note): ?>
        <article class="border rounded-3 p-3 mb-3">
          <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
            <span class="badge text-bg-light border"><?= e(__('teacher.category_' . (string) $note['category'])) ?></span>
            <span class="small text-muted">
              <?= e((string) ($note['creator_name'] ?? $note['teacher_name'] ?? '')) ?>
              <span dir="ltr" class="ms-1"><?= e((string) $note['created_at']) ?></span>
            </span>
          </div>
          <p class="small mb-2"><?= nl2br(e((string) $note['observation'])) ?></p>
          <?php if (!empty($note['action_taken'])): ?>
            <p class="small mb-2"><strong><?= e(__('teacher.action_taken')) ?>:</strong> <?= nl2br(e((string) $note['action_taken'])) ?></p>
          <?php endif; ?>
          <?php if (!empty($note['outcome'])): ?>
            <p class="small mb-2"><strong><?= e(__('teacher.outcome')) ?>:</strong> <?= nl2br(e((string) $note['outcome'])) ?></p>
          <?php endif; ?>
          <div class="small text-muted mb-2">
            <span><?= e(__('platform.status')) ?>: <?= e(__('teacher.status_' . ((string) $note['status'] === 'closed' ? 'on_track' : 'monitor'))) ?></span>
            <?php if (!empty($note['follow_up_on'])): ?>
              <span class="ms-2"><?= e(__('teacher.follow_up_on')) ?>: <span dir="ltr"><?= e((string) $note['follow_up_on']) ?></span></span>
            <?php endif; ?>
          </div>
          <?php if ((int) $note['teacher_id'] === (int) $teacher['id']): ?>
            <form method="post" action="/portal/teacher/observations/<?= (int) $note['id'] ?>/follow-up<?= $teacherQuery ?>" class="row g-2 align-items-end">
              <?= CsrfMiddleware::field() ?>
              <div class="col-md-5">
                <label class="form-label small" for="outcome-<?= (int) $note['id'] ?>"><?= e(__('teacher.outcome')) ?></label>
                <input class="form-control form-control-sm" id="outcome-<?= (int) $note['id'] ?>" name="outcome"
                       value="<?= e((string) ($note['outcome'] ?? '')) ?>" placeholder="<?= e(__('teacher.outcome_hint')) ?>" maxlength="2000">
              </div>
              <div class="col-md-3">
                <label class="form-label small" for="status-<?= (int) $note['id'] ?>"><?= e(__('platform.status')) ?></label>
                <select class="form-select form-select-sm" id="status-<?= (int) $note['id'] ?>" name="status">
                  <?php foreach (\App\Services\TeacherInsightService::OBSERVATION_STATUSES as $obsStatus): ?>
                    <option value="<?= e($obsStatus) ?>" <?= (string) $note['status'] === $obsStatus ? 'selected' : '' ?>>
                      <?= e($obsStatus === 'closed' ? __('teacher.close_note') : ($obsStatus === 'monitoring' ? __('teacher.status_monitor') : __('teacher.timeline'))) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-3">
                <label class="form-label small" for="follow-<?= (int) $note['id'] ?>"><?= e(__('teacher.follow_up_on')) ?></label>
                <input class="form-control form-control-sm" type="date" id="follow-<?= (int) $note['id'] ?>"
                       name="follow_up_on" value="<?= e((string) ($note['follow_up_on'] ?? '')) ?>" dir="ltr">
              </div>
              <div class="col-md-1 text-end">
                <button class="btn btn-sm btn-outline-primary" type="submit" title="<?= e(__('teacher.update_follow_up')) ?>">
                  <?= icon('check-circle') ?>
                </button>
              </div>
            </form>
          <?php endif; ?>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
