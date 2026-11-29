<?php
/** @var array $decision @var array $actions @var array $members @var bool $canApprove @var bool $isManager */
use App\Middleware\CsrfMiddleware;
$pageTitle = $decision['subject'];
$activeNav = 'executive-decisions';
$badge = static fn (string $s): string => match ($s) {
    'review' => 'warning', 'approved' => 'info', 'issued' => 'primary', 'in_progress' => 'primary',
    'implemented' => 'success', 'verified' => 'success', 'closed' => 'secondary', 'rejected' => 'danger', default => 'secondary',
};
$next = [
    'draft' => ['submit'],
    'review' => ['approve', 'reject'],
    'approved' => ['issue', 'cancel'],
    'issued' => ['start', 'implement', 'cancel'],
    'in_progress' => ['implement', 'cancel'],
    'implemented' => ['verify'],
    'verified' => ['close'],
];
$nextActions = $next[$decision['status']] ?? [];
if (!$isManager) {
    // A delegate's approval authority is deliberately limited to the decision
    // itself; issue/verify/close stay with the office holder.
    $nextActions = array_values(array_intersect($nextActions, ['approve', 'reject']));
}
ob_start(); ?><p class="n-hero-sub"><span dir="ltr"><?= e($decision['reference']) ?></span> · <?= e(__('executive.decisions.description')) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
ob_start(); ?>
<?php
// The register prints through the Document Engine, never the application page.
$docKey = 'executive-decision';
$docParams = ['id' => (string) (int) $decision['id']];
$docCompact = true;
require dirname(__DIR__, 2) . '/partials/export-menu.php';
?>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layout/start.php'; ?>

<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
  <span class="badge text-bg-<?= e($badge($decision['status'])) ?>"><?= e(__('executive.decision_status.' . $decision['status'])) ?></span>
  <?php if ($decision['issued_on'] !== null): ?><span class="n-context-chip"><?= icon('calendar') ?><?= e(__('executive.decisions.issued_on')) ?> <span dir="ltr"><?= e($decision['issued_on']) ?></span></span><?php endif; ?>
  <?php if ($decision['due_on'] !== null): ?><span class="n-context-chip <?= e($decision['due_on'] < date('Y-m-d') && !in_array($decision['status'], ['implemented','verified','closed'], true) ? 'text-danger' : '') ?>"><?= icon('clock') ?><?= e(__('executive.due')) ?> <span dir="ltr"><?= e($decision['due_on']) ?></span></span><?php endif; ?>
  <a class="btn btn-sm btn-ghost ms-auto" href="/executive/decisions"><?= e(__('executive.back_to_list')) ?></a>
</div>

<div class="row g-3">
  <div class="col-xl-8">
    <article class="card mb-3" id="printable-decision">
      <div class="card-body">
        <div class="text-center mb-4"><h2 class="h4 mb-1"><?= e(__('executive.decisions.official')) ?></h2><p class="text-muted mb-0" dir="ltr"><?= e($decision['reference']) ?></p></div>
        <h3 class="h5"><?= e($decision['subject']) ?></h3>
        <div style="white-space: pre-line"><?= e($decision['body']) ?></div>
        <hr>
        <dl class="row small mb-0">
          <dt class="col-sm-3"><?= e(__('executive.department')) ?></dt><dd class="col-sm-9"><?= e($decision['department_name_en'] !== null ? (currentLocale() === 'ar' ? $decision['department_name_ar'] : $decision['department_name_en']) : __('executive.none')) ?></dd>
          <dt class="col-sm-3"><?= e(__('executive.owner')) ?></dt><dd class="col-sm-9"><?= e($decision['owner_name'] ?? __('executive.unassigned')) ?></dd>
          <dt class="col-sm-3"><?= e(__('executive.created_by')) ?></dt><dd class="col-sm-9"><?= e($decision['creator_name'] ?? '—') ?></dd>
          <?php if ($decision['approved_by'] !== null): ?><dt class="col-sm-3"><?= e(__('executive.decisions.approved_by')) ?></dt><dd class="col-sm-9"><?= e($decision['approver_name'] ?? '—') ?> <span dir="ltr"><?= e((string) $decision['approved_at']) ?></span><?php if (!empty($decision['approved_for_name'])): ?><span class="d-block small text-muted"><?= e(__('executive.acting_for')) ?> <?= e($decision['approved_for_name']) ?></span><?php endif; ?></dd><?php endif; ?>
          <?php if ($decision['meeting_title'] !== null): ?><dt class="col-sm-3"><?= e(__('executive.decisions.source_meeting')) ?></dt><dd class="col-sm-9"><a href="/executive/meetings/<?= (int) $decision['source_meeting_id'] ?>"><?= e($decision['meeting_title']) ?></a></dd><?php endif; ?>
        </dl>
      </div>
    </article>

    <?php if ($canApprove && $nextActions !== []): ?>
      <section class="card mb-3" aria-labelledby="decision-actions-title">
        <div class="card-header"><?= icon('check-circle') ?><span id="decision-actions-title"><?= e(__('executive.decisions.workflow')) ?></span></div>
        <div class="card-body">
          <form method="post" action="/executive/decisions/<?= (int) $decision['id'] ?>/act/<?= e($nextActions[0]) ?>">
            <?= CsrfMiddleware::field() ?>
            <label class="form-label" for="decision-comment"><?= e(__('executive.comment')) ?></label>
            <input class="form-control mb-2" id="decision-comment" name="comment" maxlength="1000" placeholder="<?= e(__('executive.decisions.comment_hint')) ?>">
            <div class="d-flex flex-wrap gap-2">
              <?php foreach ($nextActions as $action): ?>
                <button class="btn <?= in_array($action, ['reject','cancel'], true) ? 'btn-outline-danger' : (in_array($action, ['approve','issue'], true) ? 'btn-primary' : 'btn-outline-primary') ?>"
                        type="submit" formaction="/executive/decisions/<?= (int) $decision['id'] ?>/act/<?= e($action) ?>"
                        <?= in_array($action, ['reject','cancel'], true) ? 'data-confirm="' . e(__('executive.decisions.confirm_action')) . '"' : '' ?>>
                  <?= e(__('executive.decision_action.' . $action)) ?>
                </button>
              <?php endforeach; ?>
            </div>
          </form>
        </div>
      </section>
    <?php endif; ?>

    <?php if ($isManager && in_array($decision['status'], ['issued','in_progress'], true) && hasPermission('executive.tasks.manage')): ?>
      <section class="card mb-3" aria-labelledby="decision-task-title">
        <div class="card-header"><?= icon('clipboard-list') ?><span id="decision-task-title"><?= e(__('executive.decisions.create_task')) ?></span></div>
        <div class="card-body">
          <form method="post" action="/executive/decisions/<?= (int) $decision['id'] ?>/task" class="row g-2 align-items-end">
            <?= CsrfMiddleware::field() ?>
            <div class="col-md-5"><label class="form-label" for="task-assignee"><?= e(__('executive.assignee')) ?></label><select class="form-select" id="task-assignee" name="assignee_membership_id" required><option value=""><?= e(__('executive.select')) ?></option><?php foreach ($members as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['person_name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-3"><label class="form-label" for="task-due"><?= e(__('executive.due')) ?></label><input class="form-control" type="date" id="task-due" name="due_on" value="<?= e((string) ($decision['due_on'] ?? '')) ?>"></div>
            <div class="col-md-2"><label class="form-label" for="task-priority"><?= e(__('executive.priority')) ?></label><select class="form-select" id="task-priority" name="priority"><?php foreach (['high','urgent','critical','normal'] as $p): ?><option value="<?= e($p) ?>"><?= e(__('executive.priority.' . $p)) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-2 d-grid"><button class="btn btn-primary" type="submit"><?= icon('plus') ?><?= e(__('executive.create')) ?></button></div>
          </form>
        </div>
      </section>
    <?php endif; ?>

    <?php $documentEntityType = 'decision'; $documentEntityId = (int) $decision['id']; require dirname(__DIR__) . '/_linked_documents.php'; ?>
  </div>

  <div class="col-xl-4">
    <section class="card" aria-labelledby="decision-history-title">
      <div class="card-header"><?= icon('activity') ?><span id="decision-history-title"><?= e(__('executive.history')) ?></span></div>
      <div class="card-body">
        <?php if ($actions === []): ?><p class="text-muted mb-0"><?= e(__('executive.no_history')) ?></p><?php else: ?>
          <ul class="n-activity-timeline">
            <?php foreach ($actions as $action): ?>
              <li><span class="n-activity-dot" aria-hidden="true"></span><div><strong><?= e($action['actor'] ?? __('executive.system_actor')) ?></strong><?php if (!empty($action['acting_for'])): ?> <span class="small text-muted"><?= e(__('executive.acting_for')) ?> <?= e($action['acting_for']) ?></span><?php endif; ?> <span class="badge text-bg-light"><?= e(__('executive.decision_action.' . $action['action'], ['default' => $action['action']])) ?></span><?php if (!empty($action['comment'])): ?><p class="mb-0"><?= e($action['comment']) ?></p><?php endif; ?><small class="d-block text-muted" dir="ltr"><?= e((string) $action['created_at']) ?></small></div></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>

<?php require dirname(__DIR__, 2) . '/layout/end.php'; ?>
