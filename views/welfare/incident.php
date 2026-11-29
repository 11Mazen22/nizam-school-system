<?php
/**
 * One disciplinary incident and its append-only lifecycle history (REQ-E.2).
 *
 * @var array<string,mixed>        $record
 * @var list<array<string,mixed>>  $events
 * @var list<string>               $next
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('welfare.incident_title');
$activeNav = 'welfare-discipline';

$statusClass = [
    'reported'  => 'secondary',
    'assessed'  => 'info',
    'responded' => 'primary',
    'resolved'  => 'success',
    'reviewed'  => 'success',
    'voided'    => 'danger',
];

ob_start(); ?>
<p class="n-hero-sub">
  <?= e(__('welfare.incident_subtitle')) ?>
  · <?= e((string) $record['incident_date']) ?>
  · <?= e((string) $record['title']) ?>
</p>
<?php $pageSubtitleHtml = (string) ob_get_clean(); ob_start(); ?>
<a class="btn btn-outline-secondary" href="/welfare/discipline"><?= e(__('welfare.back_to_log')) ?></a>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold"><?= e(__('welfare.incident_record')) ?></span>
        <span class="badge bg-<?= e($statusClass[(string) $record['status']] ?? 'secondary') ?>">
          <?= e(__('welfare.status_' . $record['status'])) ?>
        </span>
      </div>
      <div class="card-body">
        <dl class="row mb-0">
          <dt class="col-sm-4"><?= e(__('students.full_name')) ?></dt>
          <dd class="col-sm-8"><a href="/students/<?= (int) $record['student_id'] ?>"><?= e((string) ($record['full_name'] ?? ('#' . $record['student_id']))) ?></a></dd>
          <?php if (!empty($record['student_code'])): ?>
            <dt class="col-sm-4"><?= e(__('students.code')) ?></dt>
            <dd class="col-sm-8"><?= e((string) $record['student_code']) ?></dd>
          <?php endif; ?>
          <dt class="col-sm-4"><?= e(__('welfare.type')) ?></dt>
          <dd class="col-sm-8"><?= e(__('welfare.type_' . $record['type'])) ?></dd>
          <dt class="col-sm-4"><?= e(__('welfare.severity')) ?></dt>
          <dd class="col-sm-8"><?= e(__('welfare.severity_' . $record['severity'])) ?></dd>
          <dt class="col-sm-4"><?= e(__('welfare.description')) ?></dt>
          <dd class="col-sm-8" style="white-space:pre-wrap"><?= e((string) $record['description']) ?></dd>
          <?php if (!empty($record['action_taken'])): ?>
            <dt class="col-sm-4"><?= e(__('welfare.action_taken')) ?></dt>
            <dd class="col-sm-8"><?= e((string) $record['action_taken']) ?></dd>
          <?php endif; ?>
          <?php if (!empty($record['assessment_note'])): ?>
            <dt class="col-sm-4"><?= e(__('welfare.assessment_note')) ?></dt>
            <dd class="col-sm-8" style="white-space:pre-wrap"><?= e((string) $record['assessment_note']) ?></dd>
          <?php endif; ?>
          <?php if (!empty($record['response_summary'])): ?>
            <dt class="col-sm-4"><?= e(__('welfare.response_summary')) ?></dt>
            <dd class="col-sm-8" style="white-space:pre-wrap"><?= e((string) $record['response_summary']) ?></dd>
          <?php endif; ?>
          <?php if (!empty($record['resolution_summary'])): ?>
            <dt class="col-sm-4"><?= e(__('welfare.resolution_summary')) ?></dt>
            <dd class="col-sm-8" style="white-space:pre-wrap"><?= e((string) $record['resolution_summary']) ?></dd>
          <?php endif; ?>
          <?php if (!empty($record['review_outcome'])): ?>
            <dt class="col-sm-4"><?= e(__('welfare.review_outcome')) ?></dt>
            <dd class="col-sm-8" style="white-space:pre-wrap"><?= e((string) $record['review_outcome']) ?></dd>
          <?php endif; ?>
          <?php if (!empty($record['void_reason'])): ?>
            <dt class="col-sm-4"><?= e(__('welfare.void_reason')) ?></dt>
            <dd class="col-sm-8" style="white-space:pre-wrap"><?= e((string) $record['void_reason']) ?></dd>
          <?php endif; ?>
        </dl>
      </div>
    </div>

    <?php if (hasPermission('welfare.manage') && $next !== []): ?>
      <div class="card mt-3">
        <div class="card-header fw-semibold"><?= e(__('welfare.next_step')) ?></div>
        <div class="card-body">
          <form method="post" action="/welfare/discipline/<?= (int) $record['id'] ?>/transition">
            <?= CsrfMiddleware::field() ?>
            <div class="mb-3">
              <label for="incidentNextStatus" class="form-label"><?= e(__('welfare.next_status')) ?></label>
              <select id="incidentNextStatus" name="to" class="form-select" required>
                <?php foreach ($next as $state): ?>
                  <option value="<?= e($state) ?>"><?= e(__('welfare.status_' . $state)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="mb-3">
              <label for="incidentNote" class="form-label"><?= e(__('welfare.transition_note')) ?> <span class="text-danger">*</span></label>
              <textarea id="incidentNote" name="note" class="form-control" rows="3" required maxlength="2000"></textarea>
              <div class="form-text"><?= e(__('welfare.transition_note_hint')) ?></div>
            </div>
            <button type="submit" class="btn btn-primary"><?= icon('check') ?> <?= e(__('welfare.record_transition')) ?></button>
          </form>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <div class="col-lg-5">
    <div class="card">
      <div class="card-header fw-semibold"><?= e(__('welfare.lifecycle_history')) ?></div>
      <div class="card-body">
        <?php if ($events === []): ?>
          <p class="text-muted mb-0"><?= e(__('welfare.no_history')) ?></p>
        <?php else: ?>
          <ol class="list-unstyled mb-0">
            <?php foreach ($events as $event): ?>
              <li class="mb-3 pb-3 border-bottom">
                <div class="d-flex justify-content-between">
                  <span class="fw-semibold"><?= e(__('welfare.status_' . $event['to_status'])) ?></span>
                  <span class="text-muted small"><?= e((string) $event['created_at']) ?></span>
                </div>
                <div class="small text-muted"><?= e((string) ($event['actor_name'] ?? __('common.system'))) ?></div>
                <div class="mt-1" style="white-space:pre-wrap"><?= e((string) $event['note']) ?></div>
              </li>
            <?php endforeach; ?>
          </ol>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
