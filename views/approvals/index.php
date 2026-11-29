<?php
/**
 * REQ-15.5 -- one approval inbox for every domain's decision queue.
 *
 * @var list<array{source:string,label:string,permission:string,actions:list<string>,items:list<array<string,mixed>>}> $groups
 * @var array<string,int> $pendingCounts
 * @var int $pendingTotal
 * @var array<string,array{permission:string,actions:list<string>,label:string}> $definitions
 * @var list<array<string,mixed>> $history
 * @var array<string,int> $decidedCounts
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('approvals.title');
$pageSubtitle = __('approvals.subtitle');
$activeNav = 'approvals';
require dirname(__DIR__) . '/layout/start.php';

$visibleCounts = [];
foreach ($groups as $group) {
    $visibleCounts[$group['source']] = count($group['items']);
}
$visibleTotal = array_sum($visibleCounts);
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card h-100">
      <div class="card-body">
        <div class="text-muted small"><?= e(__('approvals.pending_total')) ?></div>
        <div class="h4 mb-0 font-monospace" data-approval-total="<?= (int) $visibleTotal ?>"><?= (int) $visibleTotal ?></div>
      </div>
    </div>
  </div>
  <?php foreach ($groups as $group): ?>
    <div class="col-6 col-lg-3">
      <div class="card h-100">
        <div class="card-body">
          <div class="text-muted small"><?= e(__($group['label'])) ?></div>
          <div class="h4 mb-0 font-monospace" data-approval-count="<?= e($group['source']) ?>"><?= (int) $visibleCounts[$group['source']] ?></div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="alert alert-light border d-flex gap-2 align-items-start">
  <?= icon('clipboard-check') ?>
  <div class="small">
    <?= e(__('approvals.rule')) ?>
  </div>
</div>

<?php if ($groups === []): ?>
  <div class="card">
    <div class="card-body text-center py-5">
      <?= icon('inbox') ?>
      <h2 class="h5 mt-3"><?= e(__('approvals.empty_title')) ?></h2>
      <p class="text-muted mb-0"><?= e(__('approvals.empty_body')) ?></p>
    </div>
  </div>
<?php endif; ?>

<?php foreach ($groups as $group): ?>
  <section class="card mb-4" id="approvals-<?= e(str_replace('.', '-', $group['source'])) ?>">
    <div class="card-header d-flex align-items-center justify-content-between gap-2">
      <span class="d-flex align-items-center gap-2"><?= icon('clipboard-check') ?><?= e(__($group['label'])) ?></span>
      <span class="badge text-bg-light font-monospace"><?= (int) $visibleCounts[$group['source']] ?></span>
    </div>
    <div class="card-body p-0">
      <?php if ($group['items'] === []): ?>
        <p class="text-muted small p-3 mb-0"><?= e(__('approvals.source_empty')) ?></p>
      <?php else: ?>
        <ul class="list-group list-group-flush">
          <?php foreach ($group['items'] as $item): ?>
            <li class="list-group-item" data-approval-item="<?= e($group['source']) ?>:<?= (int) $item['id'] ?>">
              <div class="d-flex flex-wrap justify-content-between gap-2">
                <div>
                  <a href="<?= e((string) $item['href']) ?>" class="fw-semibold text-decoration-none">
                    <?= e((string) $item['title']) ?>
                  </a>
                  <?php if ((string) $item['subtitle'] !== ''): ?>
                    <div class="small text-muted"><?= e((string) $item['subtitle']) ?></div>
                  <?php endif; ?>
                  <div class="small text-muted mt-1 d-flex flex-wrap gap-2">
                    <?php foreach ($item['meta'] as $meta): ?>
                      <span class="badge text-bg-light"><?= e((string) $meta) ?></span>
                    <?php endforeach; ?>
                  </div>
                </div>
              </div>

              <form method="post" action="/approvals/decide" class="row g-2 align-items-end mt-2">
                <?= CsrfMiddleware::field() ?>
                <input type="hidden" name="source" value="<?= e($group['source']) ?>">
                <input type="hidden" name="subject_id" value="<?= (int) $item['id'] ?>">
                <div class="col-12 col-md-6">
                  <label class="form-label small" for="note-<?= e($group['source']) ?>-<?= (int) $item['id'] ?>">
                    <?= e(__('approvals.note')) ?>
                  </label>
                  <input type="text" class="form-control form-control-sm"
                         id="note-<?= e($group['source']) ?>-<?= (int) $item['id'] ?>"
                         name="note" maxlength="1000"
                         placeholder="<?= e(__('approvals.note_hint')) ?>">
                </div>
                <div class="col-12 col-md-6 d-flex flex-wrap gap-2">
                  <?php foreach ($group['actions'] as $action): ?>
                    <button type="submit" name="action" value="<?= e($action) ?>"
                            class="btn btn-sm <?= in_array($action, ['approve', 'achieved'], true) ? 'btn-success' : 'btn-outline-danger' ?>">
                      <?= e(__('approvals.action_' . $action)) ?>
                    </button>
                  <?php endforeach; ?>
                </div>
              </form>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </section>
<?php endforeach; ?>

<section class="card">
  <div class="card-header d-flex align-items-center gap-2"><?= icon('activity') ?><?= e(__('approvals.history_title')) ?></div>
  <div class="card-body p-0">
    <?php if ($history === []): ?>
      <p class="text-muted small p-3 mb-0"><?= e(__('approvals.history_empty')) ?></p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead>
            <tr>
              <th><?= e(__('approvals.col_subject')) ?></th>
              <th><?= e(__('approvals.col_source')) ?></th>
              <th><?= e(__('approvals.col_action')) ?></th>
              <th><?= e(__('approvals.col_note')) ?></th>
              <th><?= e(__('approvals.col_actor')) ?></th>
              <th><?= e(__('approvals.col_decided_at')) ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($history as $row): ?>
              <tr>
                <td class="small"><?= e((string) $row['subject_label']) ?></td>
                <td class="small text-muted"><?= e(__($definitions[(string) $row['source']]['label'] ?? 'approvals.source_unknown')) ?></td>
                <td>
                  <span class="badge text-bg-<?= in_array((string) $row['action'], ['approve', 'achieved'], true) ? 'success' : 'danger' ?>">
                    <?= e(__('approvals.action_' . $row['action'])) ?>
                  </span>
                </td>
                <td class="small"><?= e((string) ($row['note'] ?? '')) ?></td>
                <td class="small"><?= e((string) ($row['actor_name'] ?? '')) ?></td>
                <td class="small text-muted font-monospace"><?= e((string) $row['decided_at']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
