<?php
/** @var array $positions @var array $departments @var array $memberships @var array $users @var array $teachers @var int $activeMembers @var int $departmentsCount @var array $chart */
use App\Middleware\CsrfMiddleware;
$pageTitle = __('executive.config.title');
$activeNav = 'executive-configuration';
ob_start(); ?><p class="n-hero-sub"><?= e(__('executive.config.description')) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';

$configured = count($positions) > 0 && $departmentsCount > 0 && $activeMembers > 0;
?>
<div class="alert alert-<?= $configured ? 'success' : 'warning' ?> d-flex gap-2 align-items-start">
  <?= icon($configured ? 'check-circle' : 'alert-triangle', 'flex-shrink-0') ?>
  <div>
    <strong><?= e($configured ? __('executive.config.ready') : __('executive.config.not_ready')) ?></strong>
    <p class="mb-0 small"><?= e($configured ? __('executive.config.ready_hint') : __('executive.config.not_ready_hint')) ?></p>
    <p class="mb-0 small"><?= e(__('executive.config.counts', ['positions' => (string) count($positions), 'departments' => (string) $departmentsCount, 'members' => (string) $activeMembers])) ?></p>
    <a class="btn btn-sm btn-primary mt-2" href="/executive/setup"><?= icon('check-circle') ?><?= e(__('executive.setup.open')) ?></a>
  </div>
</div>

<?php require dirname(__DIR__) . '/executive/partials/org-chart.php'; ?>

<section class="card mb-3" id="positions" aria-labelledby="positions-title">  <div class="card-header"><?= icon('layers') ?><span id="positions-title"><?= e(__('executive.config.positions')) ?></span><span class="badge text-bg-secondary ms-auto"><?= count($positions) ?></span></div>
  <div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th><?= e(__('executive.config.name')) ?></th><th><?= e(__('executive.config.code')) ?></th><th><?= e(__('executive.config.rank')) ?></th><th><?= e(__('executive.status')) ?></th></tr></thead>
    <tbody>
    <?php foreach ($positions as $position): ?>
      <tr>
        <td><details><summary style="cursor:pointer"><strong><?= e(currentLocale() === 'ar' ? $position['name_ar'] : $position['name_en']) ?></strong></summary>
          <form method="post" action="/executive/configuration/positions" class="row g-2 mt-2">
            <?= CsrfMiddleware::field() ?><input type="hidden" name="id" value="<?= (int) $position['id'] ?>">
            <div class="col-md-6"><label class="form-label" for="p-en-<?= (int) $position['id'] ?>"><?= e(__('executive.config.name_en')) ?></label><input class="form-control" id="p-en-<?= (int) $position['id'] ?>" name="name_en" value="<?= e($position['name_en']) ?>" required></div>
            <div class="col-md-6"><label class="form-label" for="p-ar-<?= (int) $position['id'] ?>"><?= e(__('executive.config.name_ar')) ?></label><input class="form-control" id="p-ar-<?= (int) $position['id'] ?>" name="name_ar" value="<?= e($position['name_ar']) ?>" required></div>
            <div class="col-md-4"><label class="form-label" for="p-code-<?= (int) $position['id'] ?>"><?= e(__('executive.config.code')) ?></label><input class="form-control" id="p-code-<?= (int) $position['id'] ?>" name="code" value="<?= e($position['code']) ?>" required pattern="[a-z][a-z0-9_]{1,39}"></div>
            <div class="col-md-2"><label class="form-label" for="p-rank-<?= (int) $position['id'] ?>"><?= e(__('executive.config.rank')) ?></label><input class="form-control" type="number" id="p-rank-<?= (int) $position['id'] ?>" name="rank" min="1" max="999" value="<?= (int) $position['position_rank'] ?>"></div>
            <div class="col-md-3"><label class="form-check mt-4"><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= (int) $position['is_active'] === 1 ? 'checked' : '' ?>><?= e(__('executive.config.active')) ?></label><label class="form-check"><input class="form-check-input" type="checkbox" name="is_executive" value="1" <?= (int) $position['is_executive'] === 1 ? 'checked' : '' ?>><?= e(__('executive.config.executive')) ?></label></div>
            <div class="col-md-3 d-grid align-self-end"><button class="btn btn-sm btn-primary" type="submit"><?= e(__('common.save')) ?></button></div>
          </form>
        </details></td>
        <td dir="ltr"><code><?= e($position['code']) ?></code></td>
        <td dir="ltr"><?= (int) $position['position_rank'] ?></td>
        <td><span class="badge text-bg-<?= (int) $position['is_active'] === 1 ? 'success' : 'secondary' ?>"><?= e((int) $position['is_active'] === 1 ? __('executive.config.active') : __('executive.config.inactive')) ?></span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="card-body border-top">
    <details><summary class="fw-semibold" style="cursor:pointer"><?= icon('plus') ?> <?= e(__('executive.config.add_position')) ?></summary>
      <?php $setup = false; require dirname(__DIR__) . '/executive/partials/position-form.php'; ?>
    </details>
  </div>
</section>

<section class="card mb-3" id="departments" aria-labelledby="departments-title">
  <div class="card-header"><?= icon('building') ?><span id="departments-title"><?= e(__('executive.config.departments')) ?></span><span class="badge text-bg-secondary ms-auto"><?= count($departments) ?></span></div>
  <?php if ($departments === []): ?><div class="card-body text-muted"><?= e(__('executive.config.no_departments')) ?></div><?php else: ?>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
      <thead><tr><th><?= e(__('executive.config.name')) ?></th><th><?= e(__('executive.config.code')) ?></th><th><?= e(__('executive.config.parent')) ?></th><th><?= e(__('executive.status')) ?></th></tr></thead>
      <tbody><?php foreach ($departments as $department): ?>
        <tr><td><?= e(currentLocale() === 'ar' ? $department['name_ar'] : $department['name_en']) ?></td><td dir="ltr"><code><?= e($department['code']) ?></code></td><td><?= e($department['parent_name_en'] !== null ? (currentLocale() === 'ar' ? $department['parent_name_ar'] : $department['parent_name_en']) : '—') ?></td><td><span class="badge text-bg-<?= (int) $department['is_active'] === 1 ? 'success' : 'secondary' ?>"><?= e((int) $department['is_active'] === 1 ? __('executive.config.active') : __('executive.config.inactive')) ?></span></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  <?php endif; ?>
  <div class="card-body border-top">
    <details><summary class="fw-semibold" style="cursor:pointer"><?= icon('plus') ?> <?= e(__('executive.config.add_department')) ?></summary>
      <?php $setup = false; require dirname(__DIR__) . '/executive/partials/department-form.php'; ?>
    </details>
  </div>
</section>

<section class="card mb-3" id="members" aria-labelledby="members-title">
  <div class="card-header"><?= icon('users') ?><span id="members-title"><?= e(__('executive.config.members')) ?></span><span class="badge text-bg-secondary ms-auto"><?= count($memberships) ?></span></div>
  <?php if ($memberships === []): ?><div class="card-body text-muted"><?= e(__('executive.config.no_members')) ?></div><?php else: ?>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0 n-table-stack">
      <thead><tr><th><?= e(__('executive.member')) ?></th><th><?= e(__('executive.position')) ?></th><th><?= e(__('executive.department')) ?></th><th><?= e(__('executive.config.period')) ?></th><th><?= e(__('executive.status')) ?></th><th></th></tr></thead>
      <tbody><?php foreach ($memberships as $membership): ?>
        <tr>
          <td data-label="<?= e(__('executive.member')) ?>"><strong><?= e($membership['user_name'] ?? $membership['teacher_name'] ?? '—') ?></strong><small class="d-block text-muted"><?= e($membership['username'] ?? $membership['teacher_code'] ?? '') ?></small></td>
          <td data-label="<?= e(__('executive.position')) ?>"><?= e(currentLocale() === 'ar' ? $membership['position_name_ar'] : $membership['position_name_en']) ?></td>
          <td data-label="<?= e(__('executive.department')) ?>"><?= e($membership['department_name_en'] !== null ? (currentLocale() === 'ar' ? $membership['department_name_ar'] : $membership['department_name_en']) : '—') ?></td>
          <td data-label="<?= e(__('executive.config.period')) ?>" dir="ltr"><?= e($membership['starts_on']) ?> — <?= e($membership['ends_on'] ?? '…') ?></td>
          <td data-label="<?= e(__('executive.status')) ?>"><span class="badge text-bg-<?= e($membership['status'] === 'active' ? 'success' : ($membership['status'] === 'suspended' ? 'warning' : 'secondary')) ?>"><?= e(__('executive.membership_status.' . $membership['status'])) ?></span></td>
          <td class="text-end"><div class="d-inline-flex gap-1">
            <a class="btn btn-sm btn-ghost" href="/executive/configuration/memberships/<?= (int) $membership['id'] ?>/edit"><?= icon('edit') ?><?= e(__('executive.config.edit_member')) ?></a>
            <?php if ($membership['status'] === 'active'): ?><form method="post" action="/executive/configuration/memberships/<?= (int) $membership['id'] ?>/end" data-confirm="<?= e(__('executive.config.confirm_end')) ?>"><?= CsrfMiddleware::field() ?><button class="btn btn-sm btn-ghost text-danger" type="submit"><?= e(__('executive.config.end')) ?></button></form><?php endif; ?>
          </div></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
  <?php endif; ?>
  <div class="card-body border-top">
    <details><summary class="fw-semibold" style="cursor:pointer"><?= icon('plus') ?> <?= e(__('executive.config.add_member')) ?></summary>
      <?php $setup = false; require dirname(__DIR__) . '/executive/partials/member-form.php'; ?>
    </details>
  </div>
</section>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
