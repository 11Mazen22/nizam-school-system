<?php
/**
 * The bilingual template library.
 *
 * @var list<array<string,mixed>> $rows
 * @var list<string> $audiences
 * @var bool $canManage
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('announcements.templates_title');
$activeNav = 'announcements';
$pageSubtitle = __('announcements.templates_subtitle');

ob_start(); ?>
<a href="/announcements" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('arrow-forward') ?><span><?= e(__('announcements.back_to_board')) ?></span>
</a>
<?php if ($canManage): ?>
  <a href="/announcements/templates/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('plus') ?><span><?= e(__('announcements.template_new')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
$isAr = currentLocale() === 'ar';
?>

<?php if ($rows === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('copy', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('announcements.templates_empty_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('announcements.templates_empty_body')) ?></p>
    <?php if ($canManage): ?>
      <a href="/announcements/templates/create" class="btn btn-primary"><?= e(__('announcements.template_new')) ?></a>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="row g-3">
    <?php foreach ($rows as $row): ?>
      <div class="col-12 col-lg-6">
        <article class="card card-body h-100">
          <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
            <div>
              <h2 class="h6 mb-1"><?= e((string) ($isAr ? $row['name_ar'] : $row['name_en'])) ?></h2>
              <div class="small text-muted" dir="ltr"><?= e((string) $row['code']) ?></div>
            </div>
            <span class="badge text-bg-<?= (int) $row['is_active'] === 1 ? 'success' : 'secondary' ?>">
              <?= e((int) $row['is_active'] === 1 ? __('announcements.template_active') : __('announcements.template_inactive')) ?>
            </span>
          </div>

          <div class="small mb-2">
            <div class="fw-semibold"><?= e((string) $row['title_en']) ?></div>
            <div dir="rtl" lang="ar"><?= e((string) $row['title_ar']) ?></div>
          </div>
          <div class="small text-muted mb-3">
            <?= e(__('announcements.audience.' . $row['audience'])) ?>
          </div>

          <div class="d-flex gap-2 mt-auto">
            <a href="/announcements/create?template=<?= (int) $row['id'] ?>" class="btn btn-sm btn-outline-primary"><?= e(__('announcements.template_use')) ?></a>
            <?php if ($canManage): ?>
              <form method="post" action="/announcements/templates/<?= (int) $row['id'] ?>/toggle" class="ms-auto">
                <?= CsrfMiddleware::field() ?>
                <input type="hidden" name="active" value="<?= (int) $row['is_active'] === 1 ? '0' : '1' ?>">
                <button type="submit" class="btn btn-sm btn-outline-secondary">
                  <?= e((int) $row['is_active'] === 1 ? __('announcements.template_deactivate') : __('announcements.template_activate')) ?>
                </button>
              </form>
            <?php endif; ?>
          </div>
        </article>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
