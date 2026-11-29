<?php
/**
 * Committees list.
 *
 * @var list<array<string,mixed>> $committees
 * @var int $active_count
 * @var int $open_actions
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('committees.title');
$activeNav = 'committees';
$pageSubtitle = __('committees.subtitle');
$canManage = hasPermission('committees.manage');
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-4">
    <div class="card stat-card h-100"><div class="card-body">
      <div class="stat-value"><?= count($committees) ?></div>
      <div class="text-muted small"><?= e(__('committees.total')) ?></div>
    </div></div>
  </div>
  <div class="col-6 col-lg-4">
    <div class="card stat-card stat-teal h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $active_count ?></div>
      <div class="text-muted small"><?= e(__('committees.active_count')) ?></div>
    </div></div>
  </div>
  <div class="col-12 col-lg-4">
    <div class="card stat-card <?= $open_actions > 0 ? 'stat-amber' : '' ?> h-100"><div class="card-body">
      <div class="stat-value"><?= (int) $open_actions ?></div>
      <div class="text-muted small"><?= e(__('committees.open_actions')) ?></div>
    </div></div>
  </div>
</div>

<?php if ($canManage): ?>
  <form method="post" action="/committees" class="card card-body mb-4">
    <?= CsrfMiddleware::field() ?>
    <h2 class="h5 mb-3"><?= e(__('committees.new')) ?></h2>
    <div class="row g-2 align-items-end">
      <div class="col-6 col-md-2">
        <label class="form-label" for="c-code"><?= e(__('committees.code')) ?></label>
        <input class="form-control" id="c-code" name="code" required maxlength="30" dir="ltr" placeholder="academic">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label" for="c-en"><?= e(__('committees.name_en')) ?></label>
        <input class="form-control" id="c-en" name="name_en" required maxlength="150" dir="ltr">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label" for="c-ar"><?= e(__('committees.name_ar')) ?></label>
        <input class="form-control" id="c-ar" name="name_ar" required maxlength="150" dir="rtl">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label" for="c-kind"><?= e(__('committees.kind')) ?></label>
        <select class="form-select" id="c-kind" name="kind">
          <option value="standing"><?= e(__('committees.kind.standing')) ?></option>
          <option value="ad_hoc"><?= e(__('committees.kind.ad_hoc')) ?></option>
        </select>
      </div>
      <div class="col-12 col-md-2 d-grid">
        <button type="submit" class="btn btn-primary"><?= e(__('common.add')) ?></button>
      </div>
      <div class="col-12">
        <label class="form-label" for="c-purpose"><?= e(__('committees.purpose')) ?></label>
        <textarea class="form-control" id="c-purpose" name="purpose" rows="2" maxlength="1000"></textarea>
      </div>
    </div>
  </form>
<?php endif; ?>

<?php if ($committees === []): ?>
  <div class="n-empty-state">
    <div class="n-empty-icon"><?= icon('users', 'n-icon-xl') ?></div>
    <h2 class="n-empty-title"><?= e(__('committees.empty')) ?></h2>
    <p class="n-empty-description"><?= e(__('committees.empty_hint')) ?></p>
  </div>
<?php else: ?>
  <div class="table-responsive card">
    <table class="table align-middle mb-0">
      <thead>
        <tr>
          <th><?= e(__('committees.code')) ?></th>
          <th><?= e(__('committees.name')) ?></th>
          <th><?= e(__('committees.chair')) ?></th>
          <th><?= e(__('committees.members')) ?></th>
          <th><?= e(__('committees.planned_meetings')) ?></th>
          <th><?= e(__('committees.open_actions')) ?></th>
          <th><?= e(__('common.status')) ?></th>
          <th class="text-end"><?= e(__('common.actions')) ?></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($committees as $committee): ?>
          <tr>
            <td dir="ltr"><code><?= e((string) $committee['code']) ?></code></td>
            <td>
              <a href="/committees/<?= (int) $committee['id'] ?>" class="fw-semibold text-decoration-none">
                <?= e(currentLocale() === 'ar' ? (string) $committee['name_ar'] : (string) $committee['name_en']) ?>
              </a>
              <div class="small text-muted"><?= e(__('committees.kind.' . $committee['kind'])) ?></div>
            </td>
            <td><?= e((string) ($committee['chair_name'] ?? '—')) ?></td>
            <td dir="ltr"><?= (int) $committee['member_count'] ?></td>
            <td dir="ltr"><?= (int) $committee['planned_meetings'] ?></td>
            <td dir="ltr"><?= (int) $committee['open_actions'] ?></td>
            <td>
              <span class="badge text-bg-<?= (int) $committee['is_active'] === 1 ? 'success' : 'secondary' ?>">
                <?= e((int) $committee['is_active'] === 1 ? __('common.active') : __('common.inactive')) ?>
              </span>
            </td>
            <td class="text-end">
              <a href="/committees/<?= (int) $committee['id'] ?>" class="btn btn-sm btn-outline-secondary"><?= e(__('common.view')) ?></a>
              <?php if ($canManage): ?>
                <form method="post" action="/committees/<?= (int) $committee['id'] ?>/toggle" class="d-inline">
                  <?= CsrfMiddleware::field() ?>
                  <button type="submit" class="btn btn-sm btn-outline-secondary">
                    <?= e((int) $committee['is_active'] === 1 ? __('common.deactivate') : __('common.activate')) ?>
                  </button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
