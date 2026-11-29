<?php
/**
 * One improvement plan: goals, actions, evidence and the review.
 *
 * @var array<string,mixed> $plan
 * @var list<array<string,mixed>> $goals
 * @var list<array<string,mixed>> $actions
 * @var array<int,list<array<string,mixed>>> $evidence
 * @var list<array<string,mixed>> $users
 * @var bool $canManage @var bool $canReview
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = (string) $plan['title'];
$activeNav = 'improvement';
$pageSubtitle = (string) $plan['reference'];

$actionsByGoal = [];
foreach ($actions as $action) {
    $actionsByGoal[(int) $action['goal_id']][] = $action;
}
$openGoals = count(array_filter($goals, static fn (array $g): bool => (string) $g['status'] === 'open'));
$planActive = (string) $plan['status'] === 'active';
$planEditable = in_array((string) $plan['status'], ['draft', 'active'], true);
$actionTone = ['planned' => 'secondary', 'in_progress' => 'warning', 'done' => 'success', 'cancelled' => 'danger'];
$goalTone = ['open' => 'warning', 'achieved' => 'success', 'not_achieved' => 'danger'];
$planTone = ['draft' => 'secondary', 'active' => 'warning', 'completed' => 'success', 'cancelled' => 'danger'];

ob_start(); ?>
<a href="/improvement" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('arrow-forward') ?><span><?= e(__('improvement.back')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="card card-body mb-4">
  <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
    <div>
      <h2 class="h4 mb-1"><?= e((string) $plan['title']) ?></h2>
      <div class="small text-muted" dir="ltr"><?= e((string) $plan['reference']) ?></div>
    </div>
    <div class="text-end small text-muted">
      <span class="badge text-bg-<?= e($planTone[$plan['status']] ?? 'secondary') ?>"><?= e(__('improvement.status.' . $plan['status'])) ?></span>
      <div class="mt-2"><?= e(__('improvement.owner')) ?>: <?= e((string) ($plan['owner_name'] ?? '—')) ?></div>
      <div><?= e(__('improvement.created_by')) ?>: <?= e((string) ($plan['creator_name'] ?? '—')) ?></div>
      <div dir="ltr"><?= e((string) $plan['created_at']) ?></div>
      <?php if (!empty($plan['completed_at'])): ?>
        <div><?= e(__('improvement.completed_by')) ?>: <?= e((string) ($plan['completer_name'] ?? '—')) ?> · <span dir="ltr"><?= e((string) $plan['completed_at']) ?></span></div>
      <?php endif; ?>
      <?php if (!empty($plan['cancelled_at'])): ?>
        <div><?= e(__('improvement.cancelled_by')) ?>: <?= e((string) ($plan['canceller_name'] ?? '—')) ?> · <span dir="ltr"><?= e((string) $plan['cancelled_at']) ?></span></div>
        <div><?= e(__('improvement.cancel_reason')) ?>: <?= e((string) ($plan['cancel_reason'] ?? '')) ?></div>
      <?php endif; ?>
    </div>
  </div>
  <?php if (!empty($plan['summary'])): ?>
    <p class="mt-3 mb-0"><?= nl2br(e((string) $plan['summary'])) ?></p>
  <?php endif; ?>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="card card-body text-center"><div class="stat-value"><?= count($goals) ?></div><div class="small text-muted"><?= e(__('improvement.goals')) ?></div></div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card card-body text-center"><div class="stat-value"><?= $openGoals ?></div><div class="small text-muted"><?= e(__('improvement.goals_open')) ?></div></div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card card-body text-center"><div class="stat-value"><?= count($actions) ?></div><div class="small text-muted"><?= e(__('improvement.actions')) ?></div></div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card card-body text-center"><div class="stat-value"><?= count(array_filter($actions, static fn (array $a): bool => (string) $a['status'] === 'done')) ?></div><div class="small text-muted"><?= e(__('improvement.actions_done')) ?></div></div>
  </div>
</div>

<?php if ($planEditable && $canManage): ?>
  <div class="card card-body mb-4">
    <div class="d-flex gap-2 flex-wrap">
      <?php if ((string) $plan['status'] === 'draft'): ?>
        <form method="post" action="/improvement/<?= (int) $plan['id'] ?>/activate">
          <?= CsrfMiddleware::field() ?>
          <button type="submit" class="btn btn-primary" <?= $goals === [] ? 'disabled' : '' ?>><?= e(__('improvement.activate')) ?></button>
        </form>
      <?php endif; ?>
      <details>
        <summary class="btn btn-outline-danger"><?= e(__('improvement.cancel_action')) ?></summary>
        <form method="post" action="/improvement/<?= (int) $plan['id'] ?>/cancel" class="mt-2">
          <?= CsrfMiddleware::field() ?>
          <label class="form-label small" for="plan-cancel-reason"><?= e(__('improvement.cancel_reason')) ?></label>
          <textarea class="form-control mb-2" id="plan-cancel-reason" name="reason" rows="2" maxlength="500" required></textarea>
          <button type="submit" class="btn btn-sm btn-outline-danger"><?= e(__('improvement.cancel_confirm')) ?></button>
        </form>
      </details>
    </div>
  </div>
<?php endif; ?>

<?php if ($planActive && $canReview): ?>
  <div class="card card-body mb-4">
    <h2 class="h6"><?= e(__('improvement.complete_title')) ?></h2>
    <p class="small text-muted"><?= e(__('improvement.complete_help')) ?></p>
    <form method="post" action="/improvement/<?= (int) $plan['id'] ?>/complete">
      <?= CsrfMiddleware::field() ?>
      <button type="submit" class="btn btn-success" <?= ($openGoals > 0 || $goals === []) ? 'disabled' : '' ?>><?= e(__('improvement.complete_action')) ?></button>
    </form>
  </div>
<?php endif; ?>

<?php foreach ($goals as $goal): ?>
  <?php $goalId = (int) $goal['id']; $goalOpen = (string) $goal['status'] === 'open'; ?>
  <div class="card card-body mb-4">
    <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
      <div>
        <h2 class="h5 mb-1">
          <span class="text-muted" dir="ltr"><?= (int) $goal['seq'] ?>.</span>
          <?= e((string) $goal['title']) ?>
        </h2>
        <span class="badge text-bg-<?= e($goalTone[$goal['status']] ?? 'secondary') ?>"><?= e(__('improvement.goal_status.' . $goal['status'])) ?></span>
        <?php if (!empty($goal['due_on'])): ?><span class="badge text-bg-light ms-1"><?= e(__('improvement.due')) ?>: <span dir="ltr"><?= e((string) $goal['due_on']) ?></span></span><?php endif; ?>
      </div>
      <div class="small text-muted text-end">
        <div><?= e(__('improvement.actions_done')) ?>: <span dir="ltr"><?= (int) $goal['done_count'] ?> / <?= (int) $goal['action_count'] ?></span></div>
        <div><?= e(__('improvement.evidence_count', ['count' => (int) $goal['evidence_count']])) ?></div>
      </div>
    </div>

    <dl class="row small mt-3 mb-0">
      <?php if (!empty($goal['baseline'])): ?>
        <dt class="col-5 col-md-2"><?= e(__('improvement.baseline')) ?></dt>
        <dd class="col-7 col-md-10"><?= e((string) $goal['baseline']) ?></dd>
      <?php endif; ?>
      <dt class="col-5 col-md-2"><?= e(__('improvement.target')) ?></dt>
      <dd class="col-7 col-md-10"><?= e((string) $goal['target']) ?></dd>
      <?php if (!empty($goal['measure'])): ?>
        <dt class="col-5 col-md-2"><?= e(__('improvement.measure')) ?></dt>
        <dd class="col-7 col-md-10"><?= e((string) $goal['measure']) ?></dd>
      <?php endif; ?>
    </dl>

    <?php if ((string) $goal['status'] !== 'open'): ?>
      <div class="alert alert-<?= (string) $goal['status'] === 'achieved' ? 'success' : 'danger' ?> small mt-3 mb-0">
        <?= e(__('improvement.verdict.' . $goal['status'])) ?>:
        <?= e((string) ($goal['verdict_note'] ?? '')) ?>
        <div class="text-muted mt-1"><?= e((string) ($goal['reviewer_name'] ?? '—')) ?> · <span dir="ltr"><?= e((string) $goal['reviewed_at']) ?></span></div>
      </div>
    <?php endif; ?>

    <?php $goalActions = $actionsByGoal[$goalId] ?? []; ?>
    <?php if ($goalActions !== []): ?>
      <ul class="list-unstyled mt-3 mb-0">
        <?php foreach ($goalActions as $action): ?>
          <?php $actionId = (int) $action['id']; $actionStatus = (string) $action['status']; ?>
          <li class="border-top py-3">
            <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
              <div>
                <div><?= e((string) $action['description']) ?></div>
                <div class="small text-muted">
                  <?= e(__('improvement.action_owner')) ?>: <?= e((string) ($action['owner_name'] ?? '—')) ?>
                  <?php if (!empty($action['due_on'])): ?> · <?= e(__('improvement.due')) ?> <span dir="ltr"><?= e((string) $action['due_on']) ?></span><?php endif; ?>
                  · <?= e(__('improvement.evidence_count', ['count' => (int) $action['evidence_count']])) ?>
                </div>
                <?php if ($actionStatus === 'cancelled' && !empty($action['cancel_reason'])): ?>
                  <div class="small text-danger"><?= e(__('improvement.cancel_reason')) ?>: <?= e((string) $action['cancel_reason']) ?></div>
                <?php endif; ?>
                <?php foreach ($evidence[$actionId] ?? [] as $item): ?>
                  <div class="small mt-1 d-flex align-items-start gap-2">
                    <?= icon('file-text') ?>
                    <span><?= e((string) $item['note']) ?><span class="text-muted"> — <?= e((string) ($item['added_by_name'] ?? '—')) ?> · <span dir="ltr"><?= e((string) $item['added_at']) ?></span></span></span>
                  </div>
                <?php endforeach; ?>
              </div>
              <div class="text-end">
                <span class="badge text-bg-<?= e($actionTone[$actionStatus] ?? 'secondary') ?>"><?= e(__('improvement.action_status.' . $actionStatus)) ?></span>
              </div>
            </div>

            <?php if ($planActive && $goalOpen && $canManage): ?>
              <div class="d-flex gap-2 flex-wrap mt-2">
                <?php if ($actionStatus === 'planned'): ?>
                  <form method="post" action="/improvement/<?= (int) $plan['id'] ?>/actions/<?= $actionId ?>/start">
                    <?= CsrfMiddleware::field() ?>
                    <button type="submit" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"><?= icon('play') ?><?= e(__('improvement.start')) ?></button>
                  </form>
                <?php endif; ?>
                <?php if ($actionStatus === 'in_progress'): ?>
                  <form method="post" action="/improvement/<?= (int) $plan['id'] ?>/actions/<?= $actionId ?>/done">
                    <?= CsrfMiddleware::field() ?>
                    <button type="submit" class="btn btn-sm btn-success d-inline-flex align-items-center gap-1"><?= icon('check') ?><?= e(__('improvement.mark_done')) ?></button>
                  </form>
                <?php endif; ?>
                <?php if (in_array($actionStatus, ['planned', 'in_progress'], true)): ?>
                  <details>
                    <summary class="btn btn-sm btn-outline-danger"><?= e(__('improvement.cancel_action')) ?></summary>
                    <form method="post" action="/improvement/<?= (int) $plan['id'] ?>/actions/<?= $actionId ?>/cancel" class="mt-2">
                      <?= CsrfMiddleware::field() ?>
                      <textarea class="form-control form-control-sm mb-2" name="reason" rows="2" maxlength="500" placeholder="<?= e(__('improvement.cancel_reason')) ?>" required></textarea>
                      <button type="submit" class="btn btn-sm btn-outline-danger"><?= e(__('improvement.cancel_confirm')) ?></button>
                    </form>
                  </details>
                <?php endif; ?>
                <?php if (in_array($actionStatus, ['in_progress', 'done'], true)): ?>
                  <details>
                    <summary class="btn btn-sm btn-outline-secondary"><?= e(__('improvement.add_evidence')) ?></summary>
                    <form method="post" action="/improvement/<?= (int) $plan['id'] ?>/actions/<?= $actionId ?>/evidence" class="mt-2">
                      <?= CsrfMiddleware::field() ?>
                      <textarea class="form-control form-control-sm mb-2" name="note" rows="2" maxlength="1000" placeholder="<?= e(__('improvement.evidence_note')) ?>" required></textarea>
                      <button type="submit" class="btn btn-sm btn-primary"><?= e(__('improvement.save_evidence')) ?></button>
                    </form>
                  </details>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="small text-muted mt-3 mb-0"><?= e(__('improvement.no_actions_yet')) ?></p>
    <?php endif; ?>

    <?php if ($planActive && $goalOpen && $canManage): ?>
      <details class="mt-3">
        <summary class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"><?= icon('plus') ?><?= e(__('improvement.add_action')) ?></summary>
        <form method="post" action="/improvement/<?= (int) $plan['id'] ?>/goals/<?= $goalId ?>/actions" class="row g-2 mt-2">
          <?= CsrfMiddleware::field() ?>
          <div class="col-12">
            <label class="form-label small" for="action-desc-<?= $goalId ?>"><?= e(__('improvement.action_description')) ?></label>
            <input class="form-control" id="action-desc-<?= $goalId ?>" name="description" maxlength="500" required>
          </div>
          <div class="col-12 col-md-5">
            <label class="form-label small" for="action-owner-<?= $goalId ?>"><?= e(__('improvement.action_owner')) ?></label>
            <select class="form-select" id="action-owner-<?= $goalId ?>" name="owner_id">
              <option value=""><?= e(__('improvement.no_owner')) ?></option>
              <?php foreach ($users as $user): ?>
                <option value="<?= (int) $user['id'] ?>"><?= e((string) $user['full_name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label small" for="action-due-<?= $goalId ?>"><?= e(__('improvement.due')) ?></label>
            <input class="form-control" type="date" id="action-due-<?= $goalId ?>" name="due_on" dir="ltr">
          </div>
          <div class="col-12 col-md-3 d-flex align-items-end">
            <button type="submit" class="btn btn-primary w-100"><?= e(__('improvement.save_action')) ?></button>
          </div>
        </form>
      </details>
    <?php endif; ?>

    <?php if ($planActive && $goalOpen && $canReview): ?>
      <details class="mt-3">
        <summary class="btn btn-sm btn-outline-success d-inline-flex align-items-center gap-1"><?= icon('clipboard-check') ?><?= e(__('improvement.review_goal')) ?></summary>
        <form method="post" action="/improvement/<?= (int) $plan['id'] ?>/goals/<?= $goalId ?>/review" class="row g-2 mt-2">
          <?= CsrfMiddleware::field() ?>
          <div class="col-12 col-md-4">
            <label class="form-label small" for="verdict-<?= $goalId ?>"><?= e(__('improvement.verdict_label')) ?></label>
            <select class="form-select" id="verdict-<?= $goalId ?>" name="verdict" required>
              <option value="achieved"><?= e(__('improvement.verdict.achieved')) ?></option>
              <option value="not_achieved"><?= e(__('improvement.verdict.not_achieved')) ?></option>
            </select>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label small" for="verdict-note-<?= $goalId ?>"><?= e(__('improvement.verdict_note')) ?></label>
            <input class="form-control" id="verdict-note-<?= $goalId ?>" name="note" maxlength="1000" required>
          </div>
          <div class="col-12 col-md-2 d-flex align-items-end">
            <button type="submit" class="btn btn-success w-100"><?= e(__('improvement.save_review')) ?></button>
          </div>
          <div class="col-12"><div class="form-text"><?= e(__('improvement.review_help')) ?></div></div>
        </form>
      </details>
    <?php endif; ?>
  </div>
<?php endforeach; ?>

<?php if ($planEditable && $canManage): ?>
  <div class="card card-body">
    <h2 class="h6 d-flex align-items-center gap-2"><?= icon('target') ?><span><?= e(__('improvement.add_goal')) ?></span></h2>
    <form method="post" action="/improvement/<?= (int) $plan['id'] ?>/goals" class="row g-2 mt-1">
      <?= CsrfMiddleware::field() ?>
      <div class="col-12">
        <label class="form-label small" for="goal-title"><?= e(__('improvement.goal_title')) ?> <span class="text-danger">*</span></label>
        <input class="form-control" id="goal-title" name="title" maxlength="190" required>
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label small" for="goal-baseline"><?= e(__('improvement.baseline')) ?></label>
        <input class="form-control" id="goal-baseline" name="baseline" maxlength="500">
      </div>
      <div class="col-12 col-md-6">
        <label class="form-label small" for="goal-target"><?= e(__('improvement.target')) ?> <span class="text-danger">*</span></label>
        <input class="form-control" id="goal-target" name="target" maxlength="500" required>
      </div>
      <div class="col-12 col-md-8">
        <label class="form-label small" for="goal-measure"><?= e(__('improvement.measure')) ?></label>
        <input class="form-control" id="goal-measure" name="measure" maxlength="500">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label small" for="goal-due"><?= e(__('improvement.due')) ?></label>
        <input class="form-control" type="date" id="goal-due" name="due_on" dir="ltr">
      </div>
      <div class="col-6 col-md-2 d-flex align-items-end">
        <button type="submit" class="btn btn-primary w-100"><?= e(__('improvement.save_goal')) ?></button>
      </div>
    </form>
  </div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
