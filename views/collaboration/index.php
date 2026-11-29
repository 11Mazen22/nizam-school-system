<?php
/**
 * Shared planning spaces list.
 *
 * @var list<array<string,mixed>> $spaces
 * @var array{q:string,active:string} $filters
 * @var array{spaces:int,active:int,notes:int,replies:int} $summary
 */
$pageTitle = __('collaboration.title');
$activeNav = 'collaboration';
$pageSubtitle = __('collaboration.subtitle');

ob_start(); ?>
<?php if (hasPermission('collaboration.manage')): ?>
  <a href="/collaboration/create" class="btn btn-primary d-inline-flex align-items-center gap-2">
    <?= icon('plus') ?><span><?= e(__('collaboration.new')) ?></span>
  </a>
<?php endif; ?>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card stat-card h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['spaces'] ?></div>
      <div class="text-muted small"><?= e(__('collaboration.spaces')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-teal h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['active'] ?></div>
      <div class="text-muted small"><?= e(__('collaboration.active_spaces')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card stat-amber h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['notes'] ?></div>
      <div class="text-muted small"><?= e(__('collaboration.notes')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $summary['replies'] ?></div>
      <div class="text-muted small"><?= e(__('collaboration.replies')) ?></div>
    </div></div>
  </div>
</div>

<form method="get" action="/collaboration" class="n-filter-panel p-3 mb-3">
  <div class="row g-2 align-items-end">
    <div class="col-12 col-md-6">
      <label class="form-label" for="f-q"><?= e(__('collaboration.search')) ?></label>
      <input class="form-control" id="f-q" name="q" value="<?= e($filters['q']) ?>">
    </div>
    <div class="col-6 col-md-3">
      <label class="form-label" for="f-active"><?= e(__('common.status')) ?></label>
      <select class="form-select" id="f-active" name="active">
        <option value=""><?= e(__('common.all')) ?></option>
        <option value="1" <?= $filters['active'] === '1' ? 'selected' : '' ?>><?= e(__('collaboration.status.active')) ?></option>
        <option value="0" <?= $filters['active'] === '0' ? 'selected' : '' ?>><?= e(__('collaboration.status.inactive')) ?></option>
      </select>
    </div>
    <div class="col-6 col-md-3 d-flex gap-2">
      <button type="submit" class="btn btn-primary"><?= e(__('common.apply')) ?></button>
      <a href="/collaboration" class="btn btn-outline-secondary"><?= e(__('common.reset')) ?></a>
    </div>
  </div>
</form>

<?php if ($spaces === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('book-open', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('collaboration.empty_title')) ?></h2>
    <p class="n-empty-description"><?= e(__('collaboration.empty_body')) ?></p>
    <?php if (hasPermission('collaboration.manage')): ?>
      <a href="/collaboration/create" class="btn btn-primary"><?= e(__('collaboration.new')) ?></a>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="table-responsive card">
    <table class="table align-middle mb-0">
      <thead>
        <tr>
          <th><?= e(__('collaboration.code')) ?></th>
          <th><?= e(__('collaboration.space_name')) ?></th>
          <th><?= e(__('collaboration.subject')) ?></th>
          <th><?= e(__('collaboration.notes')) ?></th>
          <th><?= e(__('collaboration.replies')) ?></th>
          <th><?= e(__('collaboration.last_note')) ?></th>
          <th><?= e(__('common.status')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($spaces as $space): ?>
          <tr>
            <td dir="ltr"><a href="/collaboration/<?= (int) $space['id'] ?>"><?= e((string) $space['code']) ?></a></td>
            <td><?= e(currentLocale() === 'ar' ? (string) $space['name_ar'] : (string) $space['name_en']) ?></td>
            <td><?= e((string) ($space['subject_name'] ?? '—')) ?></td>
            <td dir="ltr"><?= (int) $space['note_count'] ?></td>
            <td dir="ltr"><?= (int) $space['reply_count'] ?></td>
            <td dir="ltr"><?= e($space['last_note_at'] === null ? '—' : (string) $space['last_note_at']) ?></td>
            <td>
              <span class="badge text-bg-<?= (int) $space['is_active'] === 1 ? 'success' : 'secondary' ?>">
                <?= e((int) $space['is_active'] === 1 ? __('collaboration.status.active') : __('collaboration.status.inactive')) ?>
              </span>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
