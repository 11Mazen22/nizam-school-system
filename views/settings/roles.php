<?php
/**
 * @var list<array<string,mixed>> $roles
 * @var array<string,mixed>|null $selected
 * @var list<array<string,mixed>> $permissions
 * @var array<string,list<array<string,mixed>>> $groupedPermissions
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('settings.tab.roles');
$pageSubtitle = __('roles.subtitle');
$activeNav = 'settings';
$activeSettingsTab = 'roles';
$settingsWide = true;
require dirname(__DIR__) . '/layout/start.php';
require __DIR__ . '/_nav.php';

$selectedIds = array_fill_keys(array_map('intval', $selected['permission_ids'] ?? []), true);
$adminLocked = ($selected['code'] ?? '') === 'admin';
?>

<div class="n-settings-card">
  <div class="n-settings-card-head">
    <div>
      <h2><?= e(__('roles.title')) ?></h2>
      <p><?= e(__('roles.description')) ?></p>
    </div>
    <div class="n-role-summary">
      <span><strong dir="ltr"><?= count($roles) ?></strong><?= e(__('roles.total_roles')) ?></span>
      <span><strong dir="ltr"><?= count($permissions) ?></strong><?= e(__('roles.total_permissions')) ?></span>
    </div>
  </div>
  <div class="n-settings-card-body">
    <div class="n-role-layout">
      <aside class="n-role-list" aria-label="<?= e(__('roles.title')) ?>">
        <?php foreach ($roles as $role): ?>
          <a class="n-role-item<?= (int) ($selected['id'] ?? 0) === (int) $role['id'] ? ' active' : '' ?>" href="/settings/roles?role=<?= (int) $role['id'] ?>">
            <span class="n-role-item-icon"><?= icon((string) $role['code'] === 'admin' ? 'shield-check' : 'users') ?></span>
            <span class="n-role-item-copy">
              <strong><?= e(currentLocale() === 'ar' ? (string) $role['name_ar'] : (string) $role['name_en']) ?></strong>
              <small dir="ltr"><?= e((string) $role['code']) ?></small>
            </span>
            <span class="n-role-item-count" title="<?= e(__('roles.permission_count')) ?>" dir="ltr"><?= (int) $role['permission_count'] ?></span>
          </a>
        <?php endforeach; ?>
        <a class="n-role-new-link" href="#new-role"><?= icon('plus') ?><span><?= e(__('roles.add')) ?></span></a>
      </aside>

      <div class="n-role-editor">
        <?php if ($selected === null): ?>
          <div class="n-empty py-5"><p class="text-muted mb-0"><?= e(__('roles.empty')) ?></p></div>
        <?php else: ?>
          <form method="post" action="/settings/roles/<?= (int) $selected['id'] ?>">
            <?= CsrfMiddleware::field() ?>
            <div class="n-role-editor-head">
              <div>
                <span class="n-hero-eyebrow"><?= e(__('roles.access_profile')) ?></span>
                <h3><?= e(currentLocale() === 'ar' ? (string) $selected['name_ar'] : (string) $selected['name_en']) ?></h3>
                <code dir="ltr"><?= e((string) $selected['code']) ?></code>
              </div>
              <div class="n-role-editor-stats">
                <span><strong dir="ltr"><?= (int) $selected['user_count'] ?></strong><?= e(__('roles.assigned_users')) ?></span>
                <span><strong dir="ltr"><?= count($selectedIds) ?></strong><?= e(__('roles.permission_count')) ?></span>
              </div>
            </div>

            <div class="row g-3 mb-4">
              <div class="col-md-6"><label class="form-label" for="role-name-en"><?= e(__('roles.name_en')) ?></label><input class="form-control" id="role-name-en" name="name_en" maxlength="60" value="<?= e((string) $selected['name_en']) ?>" required></div>
              <div class="col-md-6"><label class="form-label" for="role-name-ar"><?= e(__('roles.name_ar')) ?></label><input class="form-control" id="role-name-ar" name="name_ar" maxlength="60" value="<?= e((string) $selected['name_ar']) ?>" required></div>
            </div>

            <?php if ($adminLocked): ?>
              <div class="alert alert-info d-flex gap-2 align-items-start"><?= icon('lock') ?><div><strong><?= e(__('roles.admin_locked')) ?></strong><p class="small mb-0"><?= e(__('roles.admin_locked_hint')) ?></p></div></div>
            <?php endif; ?>

            <div class="n-permission-head">
              <div><h3 class="h5 mb-1"><?= e(__('roles.permissions')) ?></h3><p class="text-muted small mb-0"><?= e(__('roles.permissions_hint')) ?></p></div>
              <span class="badge text-bg-light border" dir="ltr"><?= count($selectedIds) ?> / <?= count($permissions) ?></span>
            </div>
            <div class="n-permission-grid">
              <?php foreach ($groupedPermissions as $module => $modulePermissions): ?>
                <fieldset class="n-permission-card">
                  <legend><?= icon('puzzle') ?><span><?= e(permissionGroupLabel((string) $module)) ?></span><small dir="ltr"><?= count($modulePermissions) ?></small></legend>
                  <div class="n-permission-list">
                    <?php foreach ($modulePermissions as $permission): ?>
                      <?php $checked = isset($selectedIds[(int) $permission['id']]); ?>
                      <label class="n-permission-option<?= $checked ? ' is-checked' : '' ?>">
                        <input type="checkbox" name="permissions[]" value="<?= (int) $permission['id'] ?>" <?= $checked ? 'checked' : '' ?> <?= $adminLocked ? 'disabled' : '' ?>>
                        <span><strong><?= e(currentLocale() === 'ar' ? (string) $permission['name_ar'] : (string) $permission['name_en']) ?></strong><code dir="ltr"><?= e((string) $permission['code']) ?></code></span>
                      </label>
                    <?php endforeach; ?>
                  </div>
                </fieldset>
              <?php endforeach; ?>
            </div>
            <div class="n-form-actions mt-4"><button class="btn btn-primary" type="submit"><?= icon('check') ?><span><?= e(__('roles.save_authority')) ?></span></button></div>
          </form>
        <?php endif; ?>

        <section class="n-role-create" id="new-role" aria-labelledby="new-role-title">
          <div><h3 id="new-role-title" class="h5 mb-1"><?= e(__('roles.add')) ?></h3><p class="text-muted small mb-0"><?= e(__('roles.add_hint')) ?></p></div>
          <form method="post" action="/settings/roles" class="row g-3 mt-1">
            <?= CsrfMiddleware::field() ?>
            <div class="col-md-4"><label class="form-label" for="new-role-code"><?= e(__('roles.code')) ?></label><input class="form-control" id="new-role-code" name="code" pattern="[a-z][a-z0-9_]{2,39}" placeholder="custom_role" required></div>
            <div class="col-md-4"><label class="form-label" for="new-role-en"><?= e(__('roles.name_en')) ?></label><input class="form-control" id="new-role-en" name="name_en" maxlength="60" required></div>
            <div class="col-md-4"><label class="form-label" for="new-role-ar"><?= e(__('roles.name_ar')) ?></label><input class="form-control" id="new-role-ar" name="name_ar" maxlength="60" required></div>
            <div class="col-md-8"><label class="form-label" for="copy-role"><?= e(__('roles.copy_from')) ?></label><select class="form-select" id="copy-role" name="copy_role_id"><option value="0"><?= e(__('roles.start_empty')) ?></option><?php foreach ($roles as $role): ?><option value="<?= (int) $role['id'] ?>"><?= e(currentLocale() === 'ar' ? (string) $role['name_ar'] : (string) $role['name_en']) ?></option><?php endforeach; ?></select></div>
            <div class="col-md-4 d-grid align-self-end"><button class="btn btn-outline-primary" type="submit"><?= icon('plus') ?><span><?= e(__('roles.create')) ?></span></button></div>
          </form>
        </section>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/_end.php'; ?>
<?php require dirname(__DIR__) . '/layout/end.php'; ?>
