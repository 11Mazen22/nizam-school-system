<?php
/**
 * One offboarding case: the checklist, the revocation, the record.
 *
 * @var array<string,mixed> $case
 * @var list<array<string,mixed>> $tasks
 * @var list<string> $humanTasks
 * @var bool $isOpen
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('offboarding.case_title');
$activeNav = 'offboarding';
$pageSubtitle = (string) $case['reference'];

$byKey = [];
foreach ($tasks as $task) {
    $byKey[(string) $task['task_key']] = $task;
}
$humanDone = 0;
foreach ($humanTasks as $key) {
    if ((int) ($byKey[$key]['is_done'] ?? 0) === 1) {
        $humanDone++;
    }
}
$ready = $humanDone === count($humanTasks);

ob_start(); ?>
<a href="/offboarding" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('arrow-forward') ?><span><?= e(__('offboarding.back')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
$tone = ['open' => 'warning', 'completed' => 'success', 'cancelled' => 'secondary'];
?>

<div class="row g-4">
  <div class="col-12 col-xl-8">
    <div class="card card-body mb-4">
      <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
        <div>
          <h2 class="h4 mb-1"><?= e((string) $case['full_name']) ?></h2>
          <div class="small text-muted" dir="ltr"><?= e((string) $case['username']) ?> · <?= e((string) ($case['role_code'] ?? '')) ?></div>
          <div class="small text-muted" dir="ltr"><?= e((string) $case['reference']) ?></div>
        </div>
        <div class="text-end">
          <span class="badge text-bg-<?= e($tone[$case['status']] ?? 'secondary') ?>"><?= e(__('offboarding.status.' . $case['status'])) ?></span>
          <div class="small text-muted mt-2"><?= e(__('offboarding.account_state')) ?>:
            <span class="badge text-bg-<?= (int) $case['is_active'] === 1 ? 'success' : 'secondary' ?>">
              <?= e((int) $case['is_active'] === 1 ? __('offboarding.account_active') : __('offboarding.account_disabled')) ?>
            </span>
          </div>
        </div>
      </div>

      <dl class="row small mt-4 mb-0">
        <dt class="col-5 col-md-3"><?= e(__('offboarding.reason')) ?></dt>
        <dd class="col-7 col-md-9"><?= e((string) $case['reason']) ?></dd>
        <dt class="col-5 col-md-3"><?= e(__('offboarding.last_working_day')) ?></dt>
        <dd class="col-7 col-md-9" dir="ltr"><?= e($case['last_working_day'] === null ? '—' : (string) $case['last_working_day']) ?></dd>
        <dt class="col-5 col-md-3"><?= e(__('offboarding.opened_by')) ?></dt>
        <dd class="col-7 col-md-9"><?= e((string) ($case['opener_name'] ?? '—')) ?> · <span dir="ltr"><?= e((string) $case['opened_at']) ?></span></dd>
        <?php if (!empty($case['completed_at'])): ?>
          <dt class="col-5 col-md-3"><?= e(__('offboarding.completed_by')) ?></dt>
          <dd class="col-7 col-md-9"><?= e((string) ($case['completer_name'] ?? '—')) ?> · <span dir="ltr"><?= e((string) $case['completed_at']) ?></span></dd>
        <?php endif; ?>
        <?php if (!empty($case['cancelled_at'])): ?>
          <dt class="col-5 col-md-3"><?= e(__('offboarding.cancelled_by')) ?></dt>
          <dd class="col-7 col-md-9"><?= e((string) ($case['canceller_name'] ?? '—')) ?> · <span dir="ltr"><?= e((string) $case['cancelled_at']) ?></span></dd>
          <dt class="col-5 col-md-3"><?= e(__('offboarding.cancel_reason')) ?></dt>
          <dd class="col-7 col-md-9"><?= e((string) ($case['cancel_reason'] ?? '')) ?></dd>
        <?php endif; ?>
      </dl>
    </div>

    <div class="card card-body mb-4">
      <h2 class="h6 mb-3"><?= e(__('offboarding.human_tasks')) ?></h2>
      <ul class="list-unstyled mb-0">
        <?php foreach ($humanTasks as $key): ?>
          <?php $task = $byKey[$key] ?? null; $done = (int) ($task['is_done'] ?? 0) === 1; ?>
          <li class="border-bottom py-3">
            <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
              <div>
                <div class="fw-semibold d-flex align-items-center gap-2">
                  <?= icon($done ? 'check-circle' : 'clock') ?>
                  <span><?= e(__('offboarding.task.' . $key)) ?></span>
                  <span class="badge text-bg-<?= $done ? 'success' : 'secondary' ?>"><?= e($done ? __('offboarding.task_done') : __('offboarding.task_pending')) ?></span>
                </div>
                <div class="small text-muted"><?= e(__('offboarding.task_help.' . $key)) ?></div>
                <?php if (!empty($task['note'])): ?><div class="small mt-1"><?= e((string) $task['note']) ?></div><?php endif; ?>
                <?php if ($done && !empty($task['done_by_name'])): ?>
                  <div class="small text-muted" dir="ltr"><?= e((string) $task['done_by_name']) ?> · <?= e(substr((string) $task['done_at'], 0, 16)) ?></div>
                <?php endif; ?>
              </div>
              <?php if ($isOpen): ?>
                <form method="post" action="/offboarding/<?= (int) $case['id'] ?>/tasks" class="d-flex flex-column gap-1">
                  <?= CsrfMiddleware::field() ?>
                  <input type="hidden" name="task_key" value="<?= e($key) ?>">
                  <input type="hidden" name="done" value="<?= $done ? '0' : '1' ?>">
                  <?php if (!$done): ?>
                    <input class="form-control form-control-sm" name="note" maxlength="500" placeholder="<?= e(__('offboarding.task_note')) ?>">
                  <?php endif; ?>
                  <button type="submit" class="btn btn-sm <?= $done ? 'btn-outline-secondary' : 'btn-outline-primary' ?>">
                    <?= e($done ? __('offboarding.task_reopen') : __('offboarding.task_mark_done')) ?>
                  </button>
                </form>
              <?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>

    <div class="card card-body">
      <h2 class="h6 mb-2"><?= e(__('offboarding.automatic_tasks')) ?></h2>
      <p class="small text-muted"><?= e(__('offboarding.automatic_help')) ?></p>
      <ul class="list-unstyled mb-0 small">
        <?php foreach (['access_suspended', 'sessions_revoked', 'mfa_reset'] as $key): ?>
          <?php $done = (int) ($byKey[$key]['is_done'] ?? 0) === 1; ?>
          <li class="d-flex align-items-center gap-2 py-1">
            <?= icon($done ? 'check-circle' : 'shield-check') ?>
            <span><?= e(__('offboarding.task.' . $key)) ?></span>
            <span class="badge text-bg-<?= $done ? 'success' : 'secondary' ?>"><?= e($done ? __('offboarding.task_done') : __('offboarding.task_pending')) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>

  <div class="col-12 col-xl-4">
    <?php if ($isOpen): ?>
      <div class="card card-body mb-4">
        <h2 class="h6"><?= e(__('offboarding.complete_title')) ?></h2>
        <p class="small text-muted"><?= e(__('offboarding.complete_help')) ?></p>
        <p class="small">
          <?= e(__('offboarding.progress', ['done' => $humanDone, 'total' => count($humanTasks)])) ?>
        </p>
        <form method="post" action="/offboarding/<?= (int) $case['id'] ?>/complete">
          <?= CsrfMiddleware::field() ?>
          <button type="submit" class="btn btn-success w-100" <?= $ready ? '' : 'disabled' ?>><?= e(__('offboarding.complete_action')) ?></button>
        </form>
      </div>

      <div class="card card-body border-danger-subtle">
        <h2 class="h6 text-danger"><?= e(__('offboarding.cancel_title')) ?></h2>
        <p class="small text-muted"><?= e(__('offboarding.cancel_help')) ?></p>
        <form method="post" action="/offboarding/<?= (int) $case['id'] ?>/cancel" class="d-flex flex-column gap-2">
          <?= CsrfMiddleware::field() ?>
          <label class="form-label small" for="cancel_reason"><?= e(__('offboarding.cancel_reason')) ?></label>
          <textarea class="form-control" id="cancel_reason" name="cancel_reason" rows="2" maxlength="500" required></textarea>
          <button type="submit" class="btn btn-outline-danger btn-sm align-self-start"><?= e(__('offboarding.cancel_action')) ?></button>
        </form>
      </div>
    <?php elseif ((string) $case['status'] === 'completed'): ?>
      <div class="card card-body">
        <p class="mb-0 text-success d-flex align-items-center gap-2">
          <?= icon('shield-check') ?><span><?= e(__('offboarding.revoked_notice')) ?></span>
        </p>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
