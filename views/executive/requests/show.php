<?php
/** @var array $requestRecord @var array $users @var bool $canProcess @var array $documents */
use App\Middleware\CsrfMiddleware;
$pageTitle = $requestRecord['subject'];
$activeNav = 'executive-requests';
$badge = static fn (string $s): string => match ($s) {
    'submitted' => 'info', 'review' => 'warning', 'approved' => 'primary', 'in_progress' => 'primary',
    'completed' => 'success', 'closed' => 'secondary', 'rejected' => 'danger', default => 'secondary',
};
ob_start(); ?><p class="n-hero-sub"><span dir="ltr"><?= e($requestRecord['reference']) ?></span> · <?= e(__('executive.request_category.' . $requestRecord['category'])) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layout/start.php'; ?>

<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
  <span class="badge text-bg-<?= e($badge($requestRecord['status'])) ?>"><?= e(__('executive.request_status.' . $requestRecord['status'])) ?></span>
  <span class="badge text-bg-<?= e($requestRecord['priority'] === 'urgent' ? 'danger' : ($requestRecord['priority'] === 'high' ? 'warning' : 'secondary')) ?>"><?= e(__('executive.priority.' . $requestRecord['priority'])) ?></span>
  <?php if ($requestRecord['due_on'] !== null): ?><span class="n-context-chip" dir="ltr"><?= e($requestRecord['due_on']) ?></span><?php endif; ?>
  <a class="btn btn-sm btn-ghost ms-auto" href="/executive/requests"><?= e(__('executive.back_to_list')) ?></a>
</div>

<div class="row g-3">
  <div class="col-xl-8">
    <section class="card">
      <div class="card-body">
        <h2 class="h5"><?= e($requestRecord['subject']) ?></h2>
        <p style="white-space: pre-line"><?= e($requestRecord['description'] ?? '') ?: '<span class="text-muted">' . e(__('executive.no_description')) . '</span>' ?></p>
        <dl class="row small mb-0">
          <dt class="col-sm-3"><?= e(__('executive.requests.requester')) ?></dt><dd class="col-sm-9"><?= e($requestRecord['requester_name'] ?? '—') ?></dd>
          <dt class="col-sm-3"><?= e(__('executive.requests.assignee')) ?></dt><dd class="col-sm-9"><?= e($requestRecord['assignee_name'] ?? __('executive.unassigned')) ?></dd>
          <dt class="col-sm-3"><?= e(__('executive.department')) ?></dt><dd class="col-sm-9"><?= e($requestRecord['department_name_en'] !== null ? (currentLocale() === 'ar' ? $requestRecord['department_name_ar'] : $requestRecord['department_name_en']) : __('executive.none')) ?></dd>
          <dt class="col-sm-3"><?= e(__('executive.created_at')) ?></dt><dd class="col-sm-9" dir="ltr"><?= e((string) $requestRecord['created_at']) ?></dd>
          <?php if ($requestRecord['decided_at'] !== null): ?><dt class="col-sm-3"><?= e(__('executive.requests.decision')) ?></dt><dd class="col-sm-9"><?= e($requestRecord['decider_name'] ?? '—') ?> · <span dir="ltr"><?= e((string) $requestRecord['decided_at']) ?></span><?php if (!empty($requestRecord['decided_for_name'])): ?><span class="d-block small text-muted"><?= e(__('executive.acting_for')) ?> <?= e($requestRecord['decided_for_name']) ?></span><?php endif; ?><?php if (!empty($requestRecord['decision_note'])): ?><p class="mb-0"><?= e($requestRecord['decision_note']) ?></p><?php endif; ?></dd><?php endif; ?>
        </dl>
      </div>
    </section>

    <?php if ($canProcess): ?>
      <section class="card mt-3">
        <div class="card-header"><?= icon('check-circle') ?><?= e(__('executive.requests.processing')) ?></div>
        <div class="card-body">
          <form method="post" action="/executive/requests/<?= (int) $requestRecord['id'] ?>/assign" class="row g-2 align-items-end mb-3">
            <?= CsrfMiddleware::field() ?>
            <div class="col-md-8"><label class="form-label" for="assignee_id"><?= e(__('executive.requests.route_to')) ?></label><select class="form-select" id="assignee_id" name="assignee_id" required><option value=""><?= e(__('executive.select')) ?></option><?php foreach ($users as $u): ?><option value="<?= (int) $u['id'] ?>" <?= (int) $requestRecord['assignee_id'] === (int) $u['id'] ? 'selected' : '' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-4 d-grid"><button class="btn btn-outline-primary" type="submit"><?= e(__('executive.requests.assign')) ?></button></div>
          </form>

          <?php if (!in_array($requestRecord['status'], ['rejected','cancelled','closed'], true)): ?>
            <form method="post" action="/executive/requests/<?= (int) $requestRecord['id'] ?>/decide">
              <?= CsrfMiddleware::field() ?>
              <label class="form-label" for="decision-note"><?= e(__('executive.requests.decision_note')) ?></label>
              <textarea class="form-control mb-2" id="decision-note" name="note" rows="2" maxlength="1000"></textarea>
              <div class="d-flex gap-2"><button class="btn btn-success" type="submit" name="decision" value="approve"><?= e(__('executive.requests.approve')) ?></button><button class="btn btn-outline-danger" type="submit" name="decision" value="reject" data-confirm="<?= e(__('executive.requests.confirm_reject')) ?>"><?= e(__('executive.requests.reject')) ?></button></div>
            </form>
          <?php endif; ?>

          <?php
          $next = match ($requestRecord['status']) {
              'approved' => ['in_progress' => 'request_status.in_progress'],
              'in_progress' => ['completed' => 'request_status.completed'],
              'completed' => ['closed' => 'request_status.closed'],
              default => [],
          };
          ?>
          <?php if ($next !== []): ?>
            <hr>
            <?php foreach ($next as $target => $labelKey): ?>
              <form method="post" action="/executive/requests/<?= (int) $requestRecord['id'] ?>/advance" class="d-inline"><?= CsrfMiddleware::field() ?><input type="hidden" name="status" value="<?= e($target) ?>"><button class="btn btn-outline-primary" type="submit"><?= e(__('executive.mark_as')) ?> <?= e(__('executive.' . $labelKey)) ?></button></form>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </section>
    <?php endif; ?>

    <?php $documentEntityType = 'request'; $documentEntityId = (int) $requestRecord['id']; require dirname(__DIR__) . '/_linked_documents.php'; ?>
  </div>
</div>

<?php require dirname(__DIR__, 2) . '/layout/end.php'; ?>
