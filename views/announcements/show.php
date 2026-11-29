<?php
/**
 * One announcement: the bilingual text, its publication record, the
 * acknowledgement state for the reader, and (for managers) the list of who
 * has confirmed reading it.
 *
 * @var array<string,mixed> $announcement
 * @var list<array<string,mixed>> $acknowledgements
 * @var bool $acknowledged @var bool $canManage @var bool $canTemplates
 */
use App\Middleware\CsrfMiddleware;

$isAr = currentLocale() === 'ar';
$pageTitle = (string) ($isAr ? $announcement['title_ar'] : $announcement['title_en']);
$activeNav = 'announcements';
$pageSubtitle = (string) $announcement['reference'];

ob_start(); ?>
<a href="/announcements" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('arrow-forward') ?><span><?= e(__('announcements.back_to_board')) ?></span>
</a>
<?php if ($canManage && (string) $announcement['status'] === 'draft'): ?>
  <a href="/announcements/<?= (int) $announcement['id'] ?>/edit" class="btn btn-outline-primary d-inline-flex align-items-center gap-2">
    <?= icon('edit') ?><span><?= e(__('announcements.edit')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';

$statusTone = ['draft' => 'secondary', 'scheduled' => 'info', 'published' => 'success', 'withdrawn' => 'dark'];
$priorityTone = ['normal' => 'secondary', 'important' => 'warning', 'urgent' => 'danger'];
$status = (string) $announcement['status'];
$action = '/announcements/' . (int) $announcement['id'];
?>

<div class="row g-4">
  <div class="col-12 col-xl-8">
    <article class="card card-body mb-4">
      <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
        <div>
          <h2 class="h4 mb-1"><?= e((string) ($isAr ? $announcement['title_ar'] : $announcement['title_en'])) ?></h2>
          <div class="small text-muted" dir="ltr"><?= e((string) $announcement['reference']) ?></div>
        </div>
        <div class="d-flex flex-column align-items-end gap-1">
          <span class="badge text-bg-<?= e($statusTone[$status] ?? 'secondary') ?>"><?= e(__('announcements.status.' . $status)) ?></span>
          <?php if ($announcement['priority'] !== 'normal'): ?>
            <span class="badge text-bg-<?= e($priorityTone[$announcement['priority']] ?? 'secondary') ?>"><?= e(__('announcements.priority.' . $announcement['priority'])) ?></span>
          <?php endif; ?>
        </div>
      </div>

      <div class="n-prose mb-3" lang="<?= $isAr ? 'ar' : 'en' ?>" dir="<?= $isAr ? 'rtl' : 'ltr' ?>">
        <?= nl2br(e((string) ($isAr ? $announcement['body_ar'] : $announcement['body_en']))) ?>
      </div>

      <?php if ($isAr ? trim((string) $announcement['body_en']) !== '' : trim((string) $announcement['body_ar']) !== ''): ?>
        <details class="mt-2">
          <summary class="small text-muted"><?= e(__('announcements.other_language')) ?></summary>
          <div class="n-prose mt-2" lang="<?= $isAr ? 'en' : 'ar' ?>" dir="<?= $isAr ? 'ltr' : 'rtl' ?>">
            <?= nl2br(e((string) ($isAr ? $announcement['body_en'] : $announcement['body_ar']))) ?>
          </div>
        </details>
      <?php endif; ?>

      <dl class="row small mt-4 mb-0">
        <dt class="col-5 col-md-3"><?= e(__('announcements.audience')) ?></dt>
        <dd class="col-7 col-md-9"><?= e(__('announcements.audience.' . $announcement['audience'])) ?></dd>

        <dt class="col-5 col-md-3"><?= e(__('announcements.published_by')) ?></dt>
        <dd class="col-7 col-md-9"><?= e((string) ($announcement['publisher_name'] ?? '—')) ?></dd>

        <?php if (!empty($announcement['published_at'])): ?>
          <dt class="col-5 col-md-3"><?= e(__('announcements.published_at')) ?></dt>
          <dd class="col-7 col-md-9" dir="ltr"><?= e((string) $announcement['published_at']) ?></dd>
        <?php endif; ?>

        <?php if ($status === 'scheduled' && !empty($announcement['publish_at'])): ?>
          <dt class="col-5 col-md-3"><?= e(__('announcements.scheduled_for')) ?></dt>
          <dd class="col-7 col-md-9" dir="ltr"><?= e((string) $announcement['publish_at']) ?></dd>
        <?php endif; ?>

        <?php if (!empty($announcement['expires_at'])): ?>
          <dt class="col-5 col-md-3"><?= e(__('announcements.expires_at')) ?></dt>
          <dd class="col-7 col-md-9" dir="ltr"><?= e((string) $announcement['expires_at']) ?></dd>
        <?php endif; ?>

        <?php if (!empty($announcement['template_name_en'])): ?>
          <dt class="col-5 col-md-3"><?= e(__('announcements.template')) ?></dt>
          <dd class="col-7 col-md-9"><?= e((string) ($isAr ? $announcement['template_name_ar'] : $announcement['template_name_en'])) ?></dd>
        <?php endif; ?>

        <?php if ($status === 'withdrawn'): ?>
          <dt class="col-5 col-md-3"><?= e(__('announcements.withdrawn_by')) ?></dt>
          <dd class="col-7 col-md-9"><?= e((string) ($announcement['withdrawer_name'] ?? '—')) ?> · <span dir="ltr"><?= e((string) ($announcement['withdrawn_at'] ?? '')) ?></span></dd>
          <dt class="col-5 col-md-3"><?= e(__('announcements.withdraw_reason')) ?></dt>
          <dd class="col-7 col-md-9"><?= e((string) ($announcement['withdraw_reason'] ?? '')) ?></dd>
        <?php endif; ?>
      </dl>
    </article>

    <?php if ($status === 'published'): ?>
      <div class="card card-body mb-4">
        <h2 class="h6 mb-2"><?= e(__('announcements.ack_title')) ?></h2>
        <?php if ($acknowledged): ?>
          <p class="mb-0 text-success d-flex align-items-center gap-2"><?= icon('check-circle') ?><span><?= e(__('announcements.already_acknowledged')) ?></span></p>
        <?php elseif (hasPermission('announcements.view')): ?>
          <p class="small text-muted"><?= e(__('announcements.ack_help')) ?></p>
          <form method="post" action="<?= $action ?>/acknowledge">
            <?= CsrfMiddleware::field() ?>
            <button type="submit" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-2">
              <?= icon('check') ?><span><?= e(__('announcements.acknowledge')) ?></span>
            </button>
          </form>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($canManage && count($acknowledgements) > 0): ?>
      <div class="card card-body">
        <h2 class="h6 mb-3"><?= e(__('announcements.ack_list', ['count' => count($acknowledgements)])) ?></h2>
        <ul class="list-unstyled mb-0 small">
          <?php foreach ($acknowledgements as $ack): ?>
            <li class="d-flex justify-content-between border-bottom py-2">
              <span><?= e((string) $ack['full_name']) ?> <span class="text-muted" dir="ltr">(<?= e((string) $ack['username']) ?>)</span></span>
              <span class="text-muted" dir="ltr"><?= e((string) $ack['acknowledged_at']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
  </div>

  <div class="col-12 col-xl-4">
    <?php if ($canManage && $status === 'draft'): ?>
      <div class="card card-body mb-4">
        <h2 class="h6 mb-3"><?= e(__('announcements.publish_title')) ?></h2>
        <form method="post" action="<?= $action ?>/publish" class="d-flex flex-column gap-2">
          <?= CsrfMiddleware::field() ?>
          <label class="form-label small" for="publish_at"><?= e(__('announcements.schedule_optional')) ?></label>
          <input class="form-control" id="publish_at" name="publish_at" type="datetime-local" dir="ltr">
          <div class="form-text"><?= e(__('announcements.schedule_help')) ?></div>
          <button type="submit" class="btn btn-success btn-sm align-self-start"><?= e(__('announcements.publish')) ?></button>
        </form>
      </div>
    <?php endif; ?>

    <?php if ($canManage && in_array($status, ['published', 'scheduled'], true)): ?>
      <div class="card card-body border-danger-subtle">
        <h2 class="h6 text-danger"><?= e(__('announcements.withdraw_title')) ?></h2>
        <p class="small text-muted"><?= e(__('announcements.withdraw_help')) ?></p>
        <form method="post" action="<?= $action ?>/withdraw" class="d-flex flex-column gap-2">
          <?= CsrfMiddleware::field() ?>
          <label class="form-label small" for="withdraw_reason"><?= e(__('announcements.withdraw_reason')) ?></label>
          <textarea class="form-control" id="withdraw_reason" name="withdraw_reason" rows="2" maxlength="500" required></textarea>
          <button type="submit" class="btn btn-outline-danger btn-sm align-self-start"><?= e(__('announcements.withdraw')) ?></button>
        </form>
      </div>
    <?php endif; ?>

    <?php if ($canManage): ?>
      <div class="card card-body mt-4">
        <h2 class="h6"><?= e(__('announcements.ack_progress')) ?></h2>
        <p class="display-6 mb-0" dir="ltr"><?= (int) $announcement['ack_count'] ?></p>
        <p class="small text-muted mb-0"><?= e(__('announcements.ack_progress_help')) ?></p>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
