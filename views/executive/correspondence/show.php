<?php
/** @var array $record @var bool $canManage */
use App\Middleware\CsrfMiddleware;
$pageTitle = $record['subject'];
$activeNav = 'executive-correspondence';
ob_start(); ?><p class="n-hero-sub"><span dir="ltr"><?= e($record['reference']) ?></span> · <?= e(__('executive.direction.' . $record['direction'])) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
ob_start(); ?>
<?php
// Official memo/letter export through the Document Engine (incoming mail is
// reproduced as received, outgoing mail carries the signature block).
$docKey = 'executive-correspondence';
$docParams = ['id' => (string) (int) $record['id']];
$docCompact = true;
require dirname(__DIR__, 2) . '/partials/export-menu.php';
?>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layout/start.php'; ?>

<div class="row g-3">
  <div class="col-xl-8">
    <article class="card">
      <div class="card-body">
        <h2 class="h5"><?= e($record['subject']) ?></h2>
        <div style="white-space: pre-line"><?= e($record['body'] ?? '') ?: '<span class="text-muted">' . e(__('executive.no_description')) . '</span>' ?></div>
        <hr>
        <dl class="row small mb-0">
          <dt class="col-sm-3"><?= e(__('executive.correspondence.sender')) ?></dt><dd class="col-sm-9"><?= e($record['sender'] ?? '—') ?></dd>
          <dt class="col-sm-3"><?= e(__('executive.correspondence.recipient')) ?></dt><dd class="col-sm-9"><?= e($record['recipient'] ?? '—') ?></dd>
          <dt class="col-sm-3"><?= e(__('executive.correspondence.date')) ?></dt><dd class="col-sm-9" dir="ltr"><?= e($record['doc_date']) ?></dd>
          <dt class="col-sm-3"><?= e(__('executive.department')) ?></dt><dd class="col-sm-9"><?= e($record['department_name_en'] !== null ? (currentLocale() === 'ar' ? $record['department_name_ar'] : $record['department_name_en']) : __('executive.none')) ?></dd>
          <dt class="col-sm-3"><?= e(__('executive.correspondence.confidentiality')) ?></dt><dd class="col-sm-9"><?= e(__('executive.confidentiality.' . $record['confidentiality'])) ?></dd>
        </dl>
      </div>
    </article>

    <?php $documentEntityType = 'correspondence'; $documentEntityId = (int) $record['id']; require dirname(__DIR__) . '/_linked_documents.php'; ?>
  </div>
  <div class="col-xl-4">
    <section class="card">
      <div class="card-header"><?= icon('settings') ?><?= e(__('executive.status')) ?></div>
      <div class="card-body">
        <p><span class="badge text-bg-<?= e($record['status'] === 'archived' ? 'secondary' : ($record['status'] === 'answered' ? 'success' : 'primary')) ?>"><?= e(__('executive.correspondence_status.' . $record['status'])) ?></span></p>
        <?php if ($canManage): ?>
          <form method="post" action="/executive/correspondence/<?= (int) $record['id'] ?>/status">
            <?= CsrfMiddleware::field() ?>
            <label class="form-label" for="status"><?= e(__('executive.correspondence.change_status')) ?></label>
            <select class="form-select mb-2" id="status" name="status"><?php foreach (['registered','in_progress','answered','archived'] as $s): ?><option value="<?= e($s) ?>" <?= $record['status'] === $s ? 'selected' : '' ?>><?= e(__('executive.correspondence_status.' . $s)) ?></option><?php endforeach; ?></select>
            <button class="btn btn-primary w-100" type="submit"><?= e(__('executive.save')) ?></button>
          </form>
        <?php endif; ?>
        <a class="btn btn-ghost w-100 mt-2" href="/executive/correspondence"><?= e(__('executive.back_to_list')) ?></a>
      </div>
    </section>

    <section class="card mt-3" id="dispatch">
      <div class="card-header"><?= icon('mail') ?><?= e(__('executive.correspondence.dispatch_title')) ?></div>
      <div class="card-body">
        <?php if (!empty($record['dispatched_on'])): ?>
          <dl class="row small mb-0">
            <dt class="col-6"><?= e(__('executive.correspondence.dispatched_on')) ?></dt>
            <dd class="col-6 mb-1" dir="ltr"><?= e((string) $record['dispatched_on']) ?></dd>
            <dt class="col-6"><?= e(__('executive.correspondence.dispatched_by')) ?></dt>
            <dd class="col-6 mb-1"><?= e((string) ($record['dispatcher_name'] ?? '—')) ?></dd>
            <?php if (!empty($record['dispatch_note'])): ?>
              <dt class="col-12"><?= e(__('executive.correspondence.dispatch_note')) ?></dt>
              <dd class="col-12 mb-0"><?= e((string) $record['dispatch_note']) ?></dd>
            <?php endif; ?>
          </dl>
        <?php elseif ($canManage): ?>
          <form method="post" action="/executive/correspondence/<?= (int) $record['id'] ?>/dispatch">
            <?= CsrfMiddleware::field() ?>
            <label class="form-label small" for="dispatched_on"><?= e(__('executive.correspondence.dispatched_on')) ?></label>
            <input class="form-control mb-2" type="date" id="dispatched_on" name="dispatched_on" dir="ltr"
                   min="<?= e((string) $record['doc_date']) ?>" max="<?= e(date('Y-m-d')) ?>" required>
            <label class="form-label small" for="dispatch_note"><?= e(__('executive.correspondence.dispatch_note')) ?></label>
            <input class="form-control mb-2" id="dispatch_note" name="note" maxlength="500">
            <button class="btn btn-primary w-100" type="submit"><?= e(__('executive.correspondence.record_dispatch')) ?></button>
          </form>
        <?php else: ?>
          <p class="small text-muted mb-0"><?= e(__('executive.correspondence.not_dispatched')) ?></p>
        <?php endif; ?>

        <hr>

        <?php if (!empty($record['acknowledged_on'])): ?>
          <dl class="row small mb-0">
            <dt class="col-6"><?= e(__('executive.correspondence.acknowledged_on')) ?></dt>
            <dd class="col-6 mb-1" dir="ltr"><?= e((string) $record['acknowledged_on']) ?></dd>
            <dt class="col-6"><?= e(__('executive.correspondence.acknowledged_by')) ?></dt>
            <dd class="col-6 mb-1"><?= e((string) ($record['acknowledger_name'] ?? '—')) ?></dd>
            <?php if (!empty($record['acknowledgment_reference'])): ?>
              <dt class="col-6"><?= e(__('executive.correspondence.ack_reference')) ?></dt>
              <dd class="col-6 mb-1" dir="ltr"><?= e((string) $record['acknowledgment_reference']) ?></dd>
            <?php endif; ?>
            <?php if (!empty($record['acknowledgment_note'])): ?>
              <dt class="col-12"><?= e(__('executive.correspondence.ack_note')) ?></dt>
              <dd class="col-12 mb-0"><?= e((string) $record['acknowledgment_note']) ?></dd>
            <?php endif; ?>
          </dl>
        <?php elseif ($canManage && !empty($record['dispatched_on'])): ?>
          <form method="post" action="/executive/correspondence/<?= (int) $record['id'] ?>/acknowledge">
            <?= CsrfMiddleware::field() ?>
            <label class="form-label small" for="acknowledged_on"><?= e(__('executive.correspondence.acknowledged_on')) ?></label>
            <input class="form-control mb-2" type="date" id="acknowledged_on" name="acknowledged_on" dir="ltr"
                   min="<?= e((string) $record['dispatched_on']) ?>" max="<?= e(date('Y-m-d')) ?>" required>
            <label class="form-label small" for="ack_reference"><?= e(__('executive.correspondence.ack_reference')) ?></label>
            <input class="form-control mb-2" id="ack_reference" name="reference" maxlength="60" dir="ltr">
            <label class="form-label small" for="ack_note"><?= e(__('executive.correspondence.ack_note')) ?></label>
            <input class="form-control mb-2" id="ack_note" name="note" maxlength="500">
            <button class="btn btn-success w-100" type="submit"><?= e(__('executive.correspondence.record_ack')) ?></button>
          </form>
        <?php else: ?>
          <p class="small text-muted mb-0"><?= e(!empty($record['dispatched_on']) ? __('executive.correspondence.not_acknowledged') : __('executive.correspondence.awaiting_dispatch')) ?></p>
        <?php endif; ?>
      </div>
    </section>
  </div>
</div>

<?php require dirname(__DIR__, 2) . '/layout/end.php'; ?>
