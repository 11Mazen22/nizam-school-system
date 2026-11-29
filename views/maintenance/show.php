<?php
/**
 * One maintenance request: the whole repair trail and the next legal action.
 *
 * @var array<string,mixed> $record
 * @var list<array<string,mixed>> $events
 * @var list<array<string,mixed>> $users
 * @var list<string> $priorities
 * @var array<string,int> $slaHours
 * @var bool $canManage
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = (string) $record['reference'];
$activeNav = 'maintenance';
$pageSubtitle = (string) $record['asset_name'];

ob_start(); ?>
<a href="/maintenance" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('arrow-forward') ?><span><?= e(__('maintenance.back_to_queue')) ?></span>
</a>
<a href="/assets/<?= (int) $record['asset_id'] ?>" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('archive') ?><span><?= e(__('maintenance.open_asset')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';

$statusTone = ['reported' => 'info', 'assigned' => 'warning', 'in_progress' => 'primary',
    'resolved' => 'success', 'verified' => 'success', 'cancelled' => 'secondary'];
$status = (string) $record['status'];
$action = '/maintenance/' . (int) $record['id'];
?>

<div class="row g-4">
  <div class="col-12 col-lg-4">
    <div class="card card-body mb-4">
      <div class="d-flex justify-content-between align-items-start mb-3">
        <div>
          <div class="text-muted small" dir="ltr"><?= e((string) $record['reference']) ?></div>
          <a class="h5 text-decoration-none" href="/assets/<?= (int) $record['asset_id'] ?>"><?= e((string) $record['asset_name']) ?></a>
        </div>
        <span class="badge text-bg-<?= e($statusTone[$status] ?? 'secondary') ?>"><?= e(__('maintenance.status.' . $status)) ?></span>
      </div>

      <p class="mb-3"><?= nl2br(e((string) $record['problem'])) ?></p>

      <dl class="row small mb-0">
        <dt class="col-5"><?= e(__('maintenance.priority')) ?></dt>
        <dd class="col-7"><span class="badge text-bg-<?= $record['priority'] === 'urgent' ? 'danger' : ($record['priority'] === 'high' ? 'warning' : 'secondary') ?>"><?= e(__('maintenance.priority.' . $record['priority'])) ?></span></dd>

        <dt class="col-5"><?= e(__('maintenance.reported_by')) ?></dt>
        <dd class="col-7"><?= e((string) ($record['reporter_name'] ?? '—')) ?></dd>

        <dt class="col-5"><?= e(__('maintenance.assignee')) ?></dt>
        <dd class="col-7"><?= e((string) ($record['assignee_name'] ?? '—')) ?></dd>

        <dt class="col-5"><?= e(__('maintenance.due')) ?></dt>
        <dd class="col-7" dir="ltr"><?= e((string) ($record['due_at'] ?? '—')) ?></dd>

        <?php if (!empty($record['resolution'])): ?>
          <dt class="col-5"><?= e(__('maintenance.resolution')) ?></dt>
          <dd class="col-7"><?= e((string) $record['resolution']) ?></dd>
        <?php endif; ?>

        <?php if ($record['repair_cost'] !== null): ?>
          <dt class="col-5"><?= e(__('maintenance.repair_cost')) ?></dt>
          <dd class="col-7" dir="ltr"><?= e(number_format((float) $record['repair_cost'], 2)) ?></dd>
        <?php endif; ?>

        <?php if (!empty($record['cancel_reason'])): ?>
          <dt class="col-5"><?= e(__('maintenance.cancel_reason')) ?></dt>
          <dd class="col-7"><?= e((string) $record['cancel_reason']) ?></dd>
        <?php endif; ?>
      </dl>
    </div>

    <?php if ($canManage && in_array($status, ['reported', 'assigned'], true)): ?>
      <div class="card card-body mb-4">
        <h2 class="h6 mb-3"><?= e(__('maintenance.assign_title')) ?></h2>
        <form method="post" action="<?= $action ?>/assign" class="d-flex flex-column gap-2">
          <?= CsrfMiddleware::field() ?>
          <label class="form-label small" for="assignee_id"><?= e(__('maintenance.assignee')) ?></label>
          <select class="form-select" id="assignee_id" name="assignee_id" required>
            <option value=""><?= e(__('maintenance.choose_assignee')) ?></option>
            <?php foreach ($users as $user): ?>
              <option value="<?= (int) $user['id'] ?>" <?= (int) ($record['assigned_to'] ?? 0) === (int) $user['id'] ? 'selected' : '' ?>><?= e((string) $user['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
          <label class="form-label small" for="priority"><?= e(__('maintenance.priority')) ?></label>
          <select class="form-select" id="priority" name="priority">
            <?php foreach ($priorities as $priority): ?>
              <option value="<?= e($priority) ?>" <?= $record['priority'] === $priority ? 'selected' : '' ?>><?= e(__('maintenance.priority.' . $priority)) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="form-text"><?= e(__('maintenance.sla_help')) ?></div>
          <button type="submit" class="btn btn-primary btn-sm align-self-start"><?= e(__('maintenance.assign')) ?></button>
        </form>
      </div>
    <?php endif; ?>

    <?php if ($canManage): ?>
      <div class="card card-body mb-4">
        <h2 class="h6 mb-3"><?= e(__('maintenance.next_action')) ?></h2>

        <?php if ($status === 'assigned'): ?>
          <form method="post" action="<?= $action ?>/start">
            <?= CsrfMiddleware::field() ?>
            <p class="small text-muted"><?= e(__('maintenance.start_help')) ?></p>
            <button type="submit" class="btn btn-primary btn-sm"><?= e(__('maintenance.start')) ?></button>
          </form>
        <?php elseif (in_array($status, ['assigned', 'in_progress'], true)): ?>
          <form method="post" action="<?= $action ?>/resolve" class="d-flex flex-column gap-2">
            <?= CsrfMiddleware::field() ?>
            <label class="form-label small" for="resolution"><?= e(__('maintenance.resolution')) ?></label>
            <textarea class="form-control" id="resolution" name="resolution" rows="3" maxlength="1000" required></textarea>
            <label class="form-label small" for="repair_cost"><?= e(__('maintenance.repair_cost')) ?></label>
            <input class="form-control" id="repair_cost" name="repair_cost" type="number" min="0" step="0.01" dir="ltr">
            <button type="submit" class="btn btn-primary btn-sm align-self-start"><?= e(__('maintenance.resolve')) ?></button>
          </form>
        <?php elseif ($status === 'resolved'): ?>
          <form method="post" action="<?= $action ?>/verify">
            <?= CsrfMiddleware::field() ?>
            <p class="small text-muted"><?= e(__('maintenance.verify_help')) ?></p>
            <button type="submit" class="btn btn-success btn-sm"><?= e(__('maintenance.verify')) ?></button>
          </form>
        <?php else: ?>
          <p class="small text-muted mb-0"><?= e(__('maintenance.no_action')) ?></p>
        <?php endif; ?>
      </div>

      <?php if (in_array($status, ['reported', 'assigned', 'in_progress'], true)): ?>
        <div class="card card-body border-danger-subtle">
          <h2 class="h6 text-danger"><?= e(__('maintenance.cancel_title')) ?></h2>
          <form method="post" action="<?= $action ?>/cancel" class="d-flex flex-column gap-2 mt-2">
            <?= CsrfMiddleware::field() ?>
            <label class="form-label small" for="cancel_reason"><?= e(__('maintenance.cancel_reason')) ?></label>
            <textarea class="form-control" id="cancel_reason" name="cancel_reason" rows="2" maxlength="500" required></textarea>
            <button type="submit" class="btn btn-outline-danger btn-sm align-self-start"><?= e(__('maintenance.cancel')) ?></button>
          </form>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <div class="col-12 col-lg-8">
    <div class="card card-body">
      <h2 class="h6 mb-3"><?= e(__('maintenance.trail')) ?></h2>
      <?php if ($events === []): ?>
        <p class="text-muted small mb-0"><?= e(__('maintenance.no_trail')) ?></p>
      <?php else: ?>
        <ol class="list-unstyled mb-0">
          <?php foreach ($events as $event): ?>
            <li class="d-flex gap-3 pb-3 border-bottom mb-3">
              <span class="badge text-bg-<?= e($statusTone[$event['to_status']] ?? 'secondary') ?> align-self-start"><?= e(__('maintenance.event.' . $event['event'])) ?></span>
              <div class="flex-grow-1">
                <div class="small">
                  <?= e(__('maintenance.status.' . $event['from_status'])) ?>
                  <span aria-hidden="true">→</span>
                  <?= e(__('maintenance.status.' . $event['to_status'])) ?>
                </div>
                <?php if (!empty($event['note'])): ?>
                  <div class="small text-muted"><?= nl2br(e((string) $event['note'])) ?></div>
                <?php endif; ?>
                <div class="small text-muted">
                  <?= e((string) ($event['actor_name'] ?? '—')) ?>
                  <span dir="ltr">· <?= e((string) $event['created_at']) ?></span>
                </div>
              </div>
            </li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
