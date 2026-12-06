<?php
/**
 * The device-local sync workspace. The shell is server-rendered; every
 * record and operation on it is read from IndexedDB by sync-workspace.js,
 * so the page keeps working offline after one online visit (the service
 * worker serves the cached shell). Queued operations are labelled local
 * until the server's inbox confirms them -- never before.
 *
 * @var bool $canResolve
 */
$pageTitle = __('sync.workspace_title');
$activeNav = '';
$pageScripts = ['/assets/js/sync-workspace.js'];

$syncI18n = [
    'never_synced' => __('sync.never_synced'),
    'no_device' => __('sync.no_device'),
    'lease_valid' => __('sync.lease_valid'),
    'lease_expired' => __('sync.lease_expired'),
    'no_data' => __('sync.no_data'),
    'truncated' => __('sync.truncated'),
    'status_queued' => __('sync.status_queued'),
    'status_accepted' => __('sync.status_accepted'),
    'status_rejected' => __('sync.status_rejected'),
    'status_conflicted' => __('sync.status_conflicted'),
    'status_closed' => __('sync.status_closed'),
    'discard' => __('sync.discard'),
    'discard_confirm' => __('sync.discard_confirm'),
    'accept_local' => __('sync.accept_local'),
    'keep_server' => __('sync.keep_server'),
    'conflict_reason' => __('sync.conflict_reason'),
    'server_row' => __('sync.server_row'),
    'server_id' => __('sync.server_id'),
    'error_label' => __('sync.error_label'),
];
$entityLabels = [
    'classes' => __('classes.title'),
    'subjects' => __('subjects.title'),
    'students' => __('students.title'),
    'student_enrollments' => __('students.title'),
    'teachers' => __('teachers.title'),
    'teacher_assignments' => __('teachers.title'),
    'timetables' => __('timetable.title'),
    'homework_assignments' => __('homework.title'),
    'attendance_records' => __('attendance.title'),
    'exam_sittings' => __('exams.title'),
    'exam_scores' => __('grades.title'),
    'announcements' => __('announcements.title'),
    'notifications' => __('notifications.title'),
];

ob_start(); ?>
<p class="n-hero-sub"><?= e(__('sync.workspace_subtitle')) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php'; ?>

<div data-sync-workspace
     data-can-resolve="<?= $canResolve ? '1' : '0' ?>"
     data-sync-i18n="<?= e(json_encode($syncI18n, JSON_UNESCAPED_UNICODE)) ?>"
     data-entity-labels="<?= e(json_encode($entityLabels, JSON_UNESCAPED_UNICODE)) ?>">

  <div class="alert alert-warning" data-sync-auth-warning hidden>
    <?= e(__('sync.needs_auth')) ?>
    <a href="/login" class="alert-link"><?= e(__('sync.sign_in')) ?></a>
  </div>
  <div class="alert alert-info" data-sync-offline-notice hidden>
    <?= e(__('sync.offline_notice')) ?>
  </div>

  <div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
      <span class="fw-semibold"><?= e(__('sync.status_title')) ?></span>
      <button type="button" class="btn btn-sm btn-primary" data-sync-now>
        <?= e(__('sync.sync_now')) ?>
      </button>
    </div>
    <div class="card-body" data-sync-status>
      <div class="row g-3 small">
        <div class="col-6 col-md-4">
          <div class="text-muted"><?= e(__('sync.device')) ?></div>
          <div class="mono" data-field="device">—</div>
        </div>
        <div class="col-6 col-md-4">
          <div class="text-muted"><?= e(__('sync.lease_expires')) ?></div>
          <div><span data-field="lease">—</span> <span class="badge bg-secondary" data-field="lease-state">—</span></div>
        </div>
        <div class="col-6 col-md-4">
          <div class="text-muted"><?= e(__('sync.last_sync')) ?></div>
          <div data-field="last-sync">—</div>
        </div>
        <div class="col-6 col-md-4">
          <div class="text-muted"><?= e(__('sync.sequence')) ?></div>
          <div class="mono" data-field="sequence">0</div>
        </div>
        <div class="col-6 col-md-4">
          <div class="text-muted"><?= e(__('sync.pending')) ?></div>
          <div class="fw-semibold" data-field="pending">0</div>
        </div>
      </div>
    </div>
  </div>

  <div class="card mb-3">
    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
      <span class="fw-semibold"><?= e(__('sync.local_data')) ?></span>
      <label class="visually-hidden" for="sync-entity-select"><?= e(__('sync.entity_type')) ?></label>
      <select id="sync-entity-select" class="form-select form-select-sm w-auto" data-sync-entity></select>
    </div>
    <div class="card-body" data-sync-entities>
      <p class="text-muted mb-0"><?= e(__('sync.no_data')) ?></p>
    </div>
  </div>

  <div class="card">
    <div class="card-header fw-semibold"><?= e(__('sync.outbox_title')) ?></div>
    <div class="card-body">
      <p class="text-muted mb-0" data-sync-outbox-empty><?= e(__('sync.outbox_empty')) ?></p>
      <ul class="list-group list-group-flush" data-sync-outbox></ul>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>