<?php
/**
 * Help and feedback.
 *
 * @var list<string> $categories
 * @var list<array<string,mixed>> $mine
 * @var string $pagePath
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('help.title');
$pageSubtitle = __('help.subtitle');
$activeNav = 'help';
require dirname(__DIR__) . '/layout/start.php';

$statusTone = ['new' => 'warning', 'reviewed' => 'info', 'closed' => 'success'];
?>

<div class="row g-4">
  <div class="col-12 col-xl-7">
    <section class="card">
      <div class="card-header d-flex align-items-center gap-2"><?= icon('info') ?><?= e(__('help.guidance_title')) ?></div>
      <div class="card-body">
        <p class="mb-2"><?= e(__('help.channel')) ?></p>
        <ul class="small mb-0">
          <li><?= e(__('help.guidance_1')) ?></li>
          <li><?= e(__('help.guidance_2')) ?></li>
          <li><?= e(__('help.guidance_3')) ?></li>
        </ul>
      </div>
    </section>

    <section class="card mt-4" id="feedback">
      <div class="card-header d-flex align-items-center gap-2"><?= icon('list') ?><?= e(__('help.form_title')) ?></div>
      <div class="card-body">
        <form method="post" action="/help/feedback" class="row g-3">
          <?= CsrfMiddleware::field() ?>
          <div class="col-12 col-md-5">
            <label class="form-label small" for="feedback_category"><?= e(__('help.category')) ?></label>
            <select class="form-select" id="feedback_category" name="category" required>
              <?php foreach ($categories as $category): ?>
                <option value="<?= e($category) ?>"><?= e(__('help.category.' . $category)) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-7">
            <label class="form-label small" for="feedback_page"><?= e(__('help.page_path')) ?></label>
            <input class="form-control" id="feedback_page" name="page_path" maxlength="255" dir="ltr" value="<?= e($pagePath) ?>" placeholder="/finance/invoices">
          </div>
          <div class="col-12">
            <label class="form-label small" for="feedback_subject"><?= e(__('help.subject')) ?></label>
            <input class="form-control" id="feedback_subject" name="subject" maxlength="150" required>
          </div>
          <div class="col-12">
            <label class="form-label small" for="feedback_message"><?= e(__('help.message')) ?></label>
            <textarea class="form-control" id="feedback_message" name="message" rows="5" maxlength="2000" required></textarea>
          </div>
          <div class="col-12">
            <button type="submit" class="btn btn-primary"><?= e(__('help.submit')) ?></button>
          </div>
        </form>
      </div>
    </section>
  </div>

  <div class="col-12 col-xl-5">
    <section class="card" id="mine">
      <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="d-inline-flex align-items-center gap-2"><?= icon('clock') ?><?= e(__('help.mine')) ?></span>
        <?php if (hasPermission('help.manage')): ?>
          <a class="small" href="/help/feedback"><?= e(__('help.open_queue')) ?></a>
        <?php endif; ?>
      </div>
      <div class="card-body">
        <?php if ($mine === []): ?>
          <p class="small text-muted mb-0"><?= e(__('help.no_mine')) ?></p>
        <?php else: ?>
          <?php foreach ($mine as $entry): ?>
            <div class="border rounded p-3 mb-3">
              <div class="d-flex flex-wrap justify-content-between gap-2 mb-1">
                <strong class="small"><?= e((string) $entry['subject']) ?></strong>
                <span class="badge text-bg-<?= e($statusTone[(string) $entry['status']] ?? 'secondary') ?>"><?= e(__('help.status.' . $entry['status'])) ?></span>
              </div>
              <p class="small text-muted mb-1">
                <?= e(__('help.category.' . $entry['category'])) ?>
                · <span dir="ltr"><?= e((string) $entry['submitted_at']) ?></span>
              </p>
              <p class="small mb-1"><?= e((string) $entry['message']) ?></p>
              <?php if (!empty($entry['response_note'])): ?>
                <div class="alert alert-light border small mb-0 mt-2">
                  <strong><?= e(__('help.response')) ?>:</strong>
                  <?= e((string) $entry['response_note']) ?>
                  <div class="text-muted"><?= e((string) ($entry['handler_name'] ?? '')) ?></div>
                </div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
