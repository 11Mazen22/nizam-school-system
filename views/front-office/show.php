<?php
/**
 * One front office request: what was said, who owns it, the SLA clock, the
 * append-only trail and the one legal next action.
 *
 * @var array<string,mixed> $requestRecord
 * @var list<array<string,mixed>> $events
 * @var list<array<string,mixed>> $users
 * @var list<array<string,mixed>> $managers
 * @var bool $canManage
 * @var list<string> $priorities
 * @var array<string,int> $slaHours
 */
use App\Middleware\CsrfMiddleware;

$r = $requestRecord;
$pageTitle = (string) $r['reference'];
$activeNav = 'front-office';
$statusTone = ['new' => 'info', 'assigned' => 'warning', 'in_progress' => 'primary', 'resolved' => 'success', 'closed' => 'secondary'];
$isOverdue = $r['due_at'] !== null
    && in_array($r['status'], ['new', 'assigned', 'in_progress'], true)
    && strtotime((string) $r['due_at']) < time();

ob_start(); ?>
<a href="/front-office" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('inbox') ?><span><?= e(__('front_office.back_to_register')) ?></span>
</a>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-4">
  <div class="col-12 col-lg-8">
    <div class="card card-body mb-4">
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
          <h2 class="h5 mb-1"><?= e((string) $r['subject']) ?></h2>
          <div class="small text-muted" dir="ltr"><?= e((string) $r['reference']) ?></div>
        </div>
        <div class="d-flex flex-wrap gap-2">
          <span class="badge text-bg-<?= e($statusTone[$r['status']] ?? 'secondary') ?>"><?= e(__('front_office.status.' . $r['status'])) ?></span>
          <span class="badge text-bg-<?= $r['priority'] === 'urgent' ? 'danger' : ($r['priority'] === 'high' ? 'warning' : 'secondary') ?>"><?= e(__('front_office.priority.' . $r['priority'])) ?></span>
          <?php if ($isOverdue): ?><span class="badge text-bg-danger"><?= e(__('front_office.overdue')) ?></span><?php endif; ?>
        </div>
      </div>

      <dl class="row small mb-0">
        <dt class="col-5 col-md-3"><?= e(__('front_office.requester')) ?></dt>
        <dd class="col-7 col-md-9"><?= e((string) $r['requester_name']) ?></dd>

        <dt class="col-5 col-md-3"><?= e(__('front_office.phone')) ?></dt>
        <dd class="col-7 col-md-9" dir="ltr"><?= e((string) ($r['requester_phone'] ?? '—')) ?></dd>

        <dt class="col-5 col-md-3"><?= e(__('front_office.email')) ?></dt>
        <dd class="col-7 col-md-9" dir="ltr"><?= e((string) ($r['requester_email'] ?? '—')) ?></dd>

        <dt class="col-5 col-md-3"><?= e(__('front_office.channel')) ?></dt>
        <dd class="col-7 col-md-9"><?= e(__('front_office.channel.' . $r['channel'])) ?></dd>

        <dt class="col-5 col-md-3"><?= e(__('front_office.category')) ?></dt>
        <dd class="col-7 col-md-9"><?= e(__('front_office.category.' . $r['category'])) ?></dd>

        <?php if (!empty($r['student_name'])): ?>
          <dt class="col-5 col-md-3"><?= e(__('front_office.student')) ?></dt>
          <dd class="col-7 col-md-9"><?= e((string) $r['student_name']) ?> <span class="text-muted" dir="ltr">(<?= e((string) $r['student_code']) ?>)</span></dd>
        <?php endif; ?>

        <dt class="col-5 col-md-3"><?= e(__('front_office.assignee')) ?></dt>
        <dd class="col-7 col-md-9"><?= e((string) ($r['assignee_name'] ?? __('front_office.unassigned'))) ?></dd>

        <dt class="col-5 col-md-3"><?= e(__('front_office.due')) ?></dt>
        <dd class="col-7 col-md-9" dir="ltr"><?= e((string) ($r['due_at'] ?? '—')) ?></dd>

        <?php if (!empty($r['escalated_at'])): ?>
          <dt class="col-5 col-md-3"><?= e(__('front_office.escalated_to')) ?></dt>
          <dd class="col-7 col-md-9">
            <?= e((string) ($r['escalated_name'] ?? '—')) ?>
            <span class="text-muted" dir="ltr">· <?= e((string) $r['escalated_at']) ?></span>
            <?php if (!empty($r['escalation_reason'])): ?>
              <div class="small text-muted"><?= e((string) $r['escalation_reason']) ?></div>
            <?php endif; ?>
          </dd>
        <?php endif; ?>

        <dt class="col-5 col-md-3"><?= e(__('front_office.recorded_by')) ?></dt>
        <dd class="col-7 col-md-9">
          <?= e((string) ($r['creator_name'] ?? '—')) ?>
          <span class="text-muted" dir="ltr">· <?= e((string) $r['created_at']) ?></span>
        </dd>
      </dl>

      <?php if (!empty($r['body'])): ?>
        <hr>
        <h3 class="h6"><?= e(__('front_office.details')) ?></h3>
        <p class="mb-0" style="white-space: pre-line"><?= e((string) $r['body']) ?></p>
      <?php endif; ?>

      <?php if (!empty($r['resolution_note'])): ?>
        <div class="alert alert-success mt-3 mb-0" role="status">
          <strong><?= e(__('front_office.resolution')) ?></strong>
          <div style="white-space: pre-line"><?= e((string) $r['resolution_note']) ?></div>
          <div class="small text-muted mt-1" dir="ltr"><?= e((string) ($r['resolved_at'] ?? '')) ?></div>
        </div>
      <?php endif; ?>
    </div>

    <div class="card card-body">
      <h2 class="h6 mb-3"><?= e(__('front_office.trail')) ?></h2>
      <ol class="list-unstyled mb-0">
        <?php foreach ($events as $event): ?>
          <li class="border-start border-3 ps-3 mb-3">
            <div class="fw-semibold"><?= e(__('front_office.event.' . $event['event'])) ?>
              <span class="text-muted small" dir="ltr">· <?= e((string) $event['created_at']) ?></span>
            </div>
            <div class="small text-muted">
              <?= e((string) ($event['actor_name'] ?? __('front_office.system_actor'))) ?>
              <?php if (!empty($event['note'])): ?>
                — <span dir="auto"><?= e((string) $event['note']) ?></span>
              <?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ol>
    </div>
  </div>

  <div class="col-12 col-lg-4">
    <?php if (!$canManage): ?>
      <div class="card card-body small text-muted"><?= e(__('front_office.read_only')) ?></div>
    <?php else: ?>
      <?php if (in_array($r['status'], ['new', 'assigned', 'in_progress'], true)): ?>
        <form method="post" action="/front-office/requests/<?= (int) $r['id'] ?>/assign" class="card card-body mb-3">
          <?= CsrfMiddleware::field() ?>
          <h2 class="h6 mb-3"><?= e(__('front_office.assign_title')) ?></h2>
          <label class="form-label" for="assignee_id"><?= e(__('front_office.assignee')) ?></label>
          <select class="form-select mb-2" id="assignee_id" name="assignee_id" required>
            <option value=""><?= e(__('front_office.choose_assignee')) ?></option>
            <?php foreach ($users as $user): ?>
              <option value="<?= (int) $user['id'] ?>" <?= (int) ($r['assigned_to'] ?? 0) === (int) $user['id'] ? 'selected' : '' ?>>
                <?= e((string) $user['full_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <label class="form-label" for="assign_priority"><?= e(__('front_office.priority')) ?></label>
          <select class="form-select mb-2" id="assign_priority" name="priority">
            <?php foreach ($priorities as $priority): ?>
              <option value="<?= e($priority) ?>" <?= $r['priority'] === $priority ? 'selected' : '' ?>>
                <?= e(__('front_office.priority.' . $priority)) ?> — <?= (int) $slaHours[$priority] ?>h
              </option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="btn btn-primary"><?= icon('users') ?><?= e(__('front_office.assign_action')) ?></button>
          <p class="form-text mb-0"><?= e(__('front_office.assign_hint')) ?></p>
        </form>
      <?php endif; ?>

      <?php if ($isOverdue && $managers !== []): ?>
        <form method="post" action="/front-office/requests/<?= (int) $r['id'] ?>/escalate" class="card card-body mb-3 border-danger">
          <?= CsrfMiddleware::field() ?>
          <h2 class="h6 mb-2"><?= e(__('front_office.escalate_title')) ?></h2>
          <p class="small text-muted"><?= e(__('front_office.escalate_hint')) ?></p>
          <label class="form-label" for="manager_id"><?= e(__('front_office.escalate_manager')) ?></label>
          <select class="form-select mb-2" id="manager_id" name="manager_id" required>
            <option value=""><?= e(__('front_office.choose_manager')) ?></option>
            <?php foreach ($managers as $manager): ?>
              <option value="<?= (int) $manager['id'] ?>"><?= e((string) $manager['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
          <label class="form-label" for="escalation_reason"><?= e(__('front_office.escalation_reason')) ?></label>
          <textarea class="form-control mb-2" id="escalation_reason" name="escalation_reason" rows="2" minlength="5" maxlength="255" required></textarea>
          <button type="submit" class="btn btn-danger"><?= icon('alert-triangle') ?><?= e(__('front_office.escalate_action')) ?></button>
        </form>
      <?php endif; ?>

      <?php if ($r['status'] === 'assigned'): ?>
        <form method="post" action="/front-office/requests/<?= (int) $r['id'] ?>/start" class="card card-body mb-3">
          <?= CsrfMiddleware::field() ?>
          <h2 class="h6 mb-2"><?= e(__('front_office.start_title')) ?></h2>
          <p class="small text-muted"><?= e(__('front_office.start_hint')) ?></p>
          <button type="submit" class="btn btn-outline-primary"><?= icon('play') ?><?= e(__('front_office.start_action')) ?></button>
        </form>
      <?php endif; ?>

      <?php if (in_array($r['status'], ['assigned', 'in_progress'], true)): ?>
        <form method="post" action="/front-office/requests/<?= (int) $r['id'] ?>/resolve" class="card card-body mb-3">
          <?= CsrfMiddleware::field() ?>
          <h2 class="h6 mb-2"><?= e(__('front_office.resolve_title')) ?></h2>
          <label class="form-label" for="resolution_note"><?= e(__('front_office.resolution')) ?></label>
          <textarea class="form-control mb-2" id="resolution_note" name="resolution_note" rows="4" maxlength="1000" required></textarea>
          <button type="submit" class="btn btn-success"><?= icon('check-circle') ?><?= e(__('front_office.resolve_action')) ?></button>
          <p class="form-text mb-0"><?= e(__('front_office.resolve_hint')) ?></p>
        </form>
      <?php endif; ?>

      <?php if ($r['status'] === 'resolved'): ?>
        <form method="post" action="/front-office/requests/<?= (int) $r['id'] ?>/close" class="card card-body mb-3">
          <?= CsrfMiddleware::field() ?>
          <h2 class="h6 mb-2"><?= e(__('front_office.close_title')) ?></h2>
          <p class="small text-muted"><?= e(__('front_office.close_hint')) ?></p>
          <button type="submit" class="btn btn-outline-secondary"><?= icon('archive') ?><?= e(__('front_office.close_action')) ?></button>
        </form>
      <?php endif; ?>

      <?php if ($r['status'] === 'closed'): ?>
        <div class="card card-body small text-muted">
          <?= e(__('front_office.closed_note', ['date' => (string) ($r['closed_at'] ?? '')])) ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
