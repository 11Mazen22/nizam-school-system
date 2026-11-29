<?php
/**
 * Help feedback queue.
 *
 * @var list<array<string,mixed>> $entries
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('help.queue_title');
$pageSubtitle = __('help.queue_subtitle');
$activeNav = 'help';
require dirname(__DIR__) . '/layout/start.php';

$statusTone = ['new' => 'warning', 'reviewed' => 'info', 'closed' => 'success'];
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
  <a href="/help" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
    <?= icon('chevron-left', 'n-flip-rtl') ?>
    <span><?= e(__('help.back')) ?></span>
  </a>
  <span class="badge text-bg-light border"><?= count($entries) ?></span>
</div>

<?php if ($entries === []): ?>
  <div class="card"><div class="card-body"><p class="small text-muted mb-0"><?= e(__('help.queue_empty')) ?></p></div></div>
<?php else: ?>
  <div class="row g-4">
    <?php foreach ($entries as $entry): ?>
      <div class="col-12 col-xl-6">
        <section class="card h-100">
          <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="small text-muted">#<?= (int) $entry['id'] ?> · <?= e(__('help.category.' . $entry['category'])) ?></span>
            <span class="badge text-bg-<?= e($statusTone[(string) $entry['status']] ?? 'secondary') ?>"><?= e(__('help.status.' . $entry['status'])) ?></span>
          </div>
          <div class="card-body">
            <h3 class="h6 mb-2"><?= e((string) $entry['subject']) ?></h3>
            <p class="small text-muted mb-2">
              <?= e((string) ($entry['submitter_name'] ?? '—')) ?>
              <span dir="ltr">· <?= e((string) $entry['submitted_at']) ?></span>
            </p>
            <?php if (!empty($entry['page_path'])): ?>
              <p class="small mb-2"><code dir="ltr"><?= e((string) $entry['page_path']) ?></code></p>
            <?php endif; ?>
            <p class="small"><?= nl2br(e((string) $entry['message'])) ?></p>
            <?php if (!empty($entry['response_note'])): ?>
              <div class="alert alert-light border small mb-3">
                <strong><?= e(__('help.response')) ?>:</strong>
                <?= e((string) $entry['response_note']) ?>
                <div class="text-muted"><?= e((string) ($entry['handler_name'] ?? '')) ?></div>
              </div>
            <?php endif; ?>

            <?php if ($entry['status'] === 'new'): ?>
              <form method="post" action="/help/feedback/<?= (int) $entry['id'] ?>/review" class="row g-2 align-items-end">
                <?= CsrfMiddleware::field() ?>
                <div class="col-12">
                  <label class="form-label small" for="review_note_<?= (int) $entry['id'] ?>"><?= e(__('help.review_note')) ?></label>
                  <input class="form-control form-control-sm" id="review_note_<?= (int) $entry['id'] ?>" name="note" maxlength="1000">
                </div>
                <div class="col-12">
                  <button type="submit" class="btn btn-sm btn-outline-primary"><?= e(__('help.mark_reviewed')) ?></button>
                </div>
              </form>
            <?php elseif ($entry['status'] === 'reviewed'): ?>
              <form method="post" action="/help/feedback/<?= (int) $entry['id'] ?>/close" class="row g-2 align-items-end">
                <?= CsrfMiddleware::field() ?>
                <div class="col-12">
                  <label class="form-label small" for="close_note_<?= (int) $entry['id'] ?>"><?= e(__('help.response_note')) ?></label>
                  <textarea class="form-control form-control-sm" id="close_note_<?= (int) $entry['id'] ?>" name="note" rows="2" maxlength="1000" required></textarea>
                </div>
                <div class="col-12">
                  <button type="submit" class="btn btn-sm btn-success"><?= e(__('help.close')) ?></button>
                </div>
              </form>
            <?php endif; ?>
          </div>
        </section>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
