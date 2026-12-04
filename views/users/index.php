<?php
/** @var array $users @var array $roles */
$recoveryStatuses ??= [];
$recoveryAvailable ??= false;
$siteCode ??= '';
$pageTitle = __('users.title');
$activeNav = 'users';
$pageScripts = ['/assets/js/users.js'];
$activeUsers = array_filter($users, fn ($u) => (int) $u['is_active'] === 1);
ob_start(); ?>
<p class="n-hero-sub"><?= e(__('users.description')) ?></p>
<?php $pageSubtitleHtml = (string) ob_get_clean(); ob_start(); ?>
<div class="n-grades-stats-mini">
        <div class="n-stat-mini">
          <span class="n-stat-mini-value"><?= count($users) ?></span>
          <span class="n-stat-mini-label"><?= e(__('users.stat_total')) ?></span>
        </div>
        <div class="n-stat-mini">
          <span class="n-stat-mini-value"><?= count($activeUsers) ?></span>
          <span class="n-stat-mini-label"><?= e(__('users.stat_active')) ?></span>
        </div>
      </div>
      <a href="/users/onboarding" class="btn btn-outline-primary d-flex align-items-center gap-2">
        <?= icon("users") ?>
        <span><?= e(__("users.onboarding.button")) ?></span>
      </a>
      <button type="button" class="btn btn-outline-secondary d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#importModal">
        <?= icon("upload") ?>
        <span><?= e(__("app.import")) ?></span>
      </button>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
use App\Middleware\CsrfMiddleware;

?>

<!-- POWERFUL PAGE HEADER -->


<!-- TABS NAVIGATION -->
<ul class="nav nav-tabs n-tabs-powerful mb-4" role="tablist">
  <li class="nav-item" role="presentation">
    <button class="nav-link active" id="list-tab" data-bs-toggle="tab" data-bs-target="#list-panel" type="button" role="tab">
      <?= icon('list', 'n-icon-sm') ?>
      <span><?= e(__('users.tab_list')) ?></span>
      <span class="badge"><?= count($users) ?></span>
    </button>
  </li>
  <li class="nav-item" role="presentation">
    <button class="nav-link" id="add-tab" data-bs-toggle="tab" data-bs-target="#add-panel" type="button" role="tab">
      <?= icon('plus', 'n-icon-sm') ?>
      <span><?= e(__('users.tab_add')) ?></span>
    </button>
  </li>
  <li class="nav-item d-none" role="presentation" id="edit-tab-wrapper">
    <button class="nav-link" id="edit-tab" data-bs-toggle="tab" data-bs-target="#edit-panel" type="button" role="tab">
      <?= icon('edit', 'n-icon-sm') ?>
      <span><?= e(__('users.tab_edit')) ?></span>
    </button>
  </li>
</ul>

<!-- TAB CONTENT -->
<div class="tab-content">

  <!-- LIST TAB -->
  <div class="tab-pane fade show active" id="list-panel" role="tabpanel">
    <?php $users = filterRowsBySearch($users, (string) ($_GET['q'] ?? ''), ['username', 'full_name', 'email', 'role_name_ar', 'role_name_en', 'role_code']); ?>
    <?php if (!empty($users)) { $listSearchTarget = '#users-table'; $listSearchAction = '/users'; require dirname(__DIR__) . '/partials/list-search.php'; } ?>
    <?php if (empty($users)): ?>
      <div class="card">
        <div class="card-body">
          <div class="n-empty py-4">
            <div class="n-empty-icon"><?= icon('users-cog') ?></div>
            <p class="mb-0"><?= e(__('common.no_results')) ?></p>
          </div>
        </div>
      </div>
    <?php else: ?>
      <div class="card">
        <div class="card-body p-0">
          <div class="table-responsive">
            <table id="users-table" class="table table-hover align-middle mb-0 n-table-stack">
              <thead>
                <tr>
                  <th><?= e(__('users.username')) ?></th>
                  <th><?= e(__('users.full_name')) ?></th>
                  <th><?= e(__('users.email')) ?></th>
                  <th><?= e(__('users.role')) ?></th>
                  <th><?= e(__('users.last_login')) ?></th>
                  <th><?= e(__('academic_years.status')) ?></th>
                  <th><?= e(__('users.recovery_status')) ?></th>
                  <th class="text-end n-stack-hide"><?= e(__('common.actions')) ?></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($users as $user): ?>
                  <tr>
                    <td data-label="<?= e(__('users.username')) ?>" class="mono"><?= e($user['username']) ?></td>
                    <td data-label="<?= e(__('users.full_name')) ?>">
                      <div class="d-flex align-items-center gap-2">
                        <div class="n-avatar" style="width: 32px; height: 32px; font-size: 0.7rem;">
                          <?= e(mb_substr($user['full_name'], 0, 1)) ?>
                        </div>
                        <span><?= e($user['full_name']) ?></span>
                      </div>
                    </td>
                    <td data-label="<?= e(__('users.email')) ?>" class="text-muted small">
                      <?= e($user['email'] ?? 'â€”') ?>
                    </td>
                    <td data-label="<?= e(__('users.role')) ?>">
                      <?= e(currentLocale() === 'ar' ? $user['role_name_ar'] : $user['role_name_en']) ?>
                    </td>
                    <td data-label="<?= e(__('users.last_login')) ?>" class="text-muted small">
                      <?= e($user['last_login_at'] ?? __('users.never_logged_in')) ?>
                    </td>
                    <td data-label="<?= e(__('academic_years.status')) ?>">
                      <?php if (!empty($user['activated_at'])): ?>
                        <span class="badge text-bg-success"><?= e(__('common.status_active')) ?></span>
                      <?php else: ?>
                        <span class="badge text-bg-warning" title="<?= e(__('users.pending_activation_help')) ?>"><?= e(__('users.pending_activation')) ?></span>
                      <?php endif; ?>
                      <?php if ((int) $user['is_active'] !== 1): ?>
                        <span class="badge text-bg-secondary"><?= e(__('common.status_archived')) ?></span>
                      <?php endif; ?>
                    </td>
                    <td data-label="<?= e(__('users.recovery_status')) ?>">
                      <?php $card = $recoveryStatuses[(int) $user['id']] ?? null; ?>
                      <?php if (!$recoveryAvailable): ?>
                        <span class="badge text-bg-warning" title="<?= e(__('users.error.recovery_unavailable')) ?>"><?= e(__('users.card_unavailable')) ?></span>
                      <?php elseif ($card !== null): ?>
                        <span class="badge text-bg-success" dir="ltr"><?= e($card['key_prefix']) ?></span>
                      <?php else: ?>
                        <span class="badge text-bg-light text-muted"><?= e(__('users.card_none')) ?></span>
                      <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap" data-label="<?= e(__('common.actions')) ?>">
                      <button type="button" class="btn btn-sm btn-outline-secondary"
                         data-user-edit
                         data-user-id="<?= (int) $user['id'] ?>"
                         data-user-username="<?= e($user['username']) ?>"
                         data-user-full-name="<?= e($user['full_name']) ?>"
                         data-user-email="<?= e($user['email'] ?? '') ?>"
                         data-user-role="<?= e($user['role_code']) ?>"
                         aria-label="<?= e(__('common.edit') . ' â€” ' . $user['username']) ?>"
                         title="<?= e(__('common.edit')) ?>">
                        <?= icon('edit') ?>
                        <span class="d-none d-xxl-inline ms-1"><?= e(__('common.edit')) ?></span>
                      </button>
                      <?php if ((int) $user['is_active'] === 1): ?>
                        <form method="post" action="/users/<?= (int) $user['id'] ?>/archive" class="d-inline"
                              data-confirm="<?= e(__('common.confirm_archive')) ?>">
                          <?= CsrfMiddleware::field() ?>
                          <button type="submit" class="btn btn-sm btn-outline-danger"
                                  aria-label="<?= e(__('common.archive') . ' â€” ' . $user['username']) ?>"
                                  title="<?= e(__('common.archive')) ?>">
                            <?= icon('archive') ?>
                            <span class="d-none d-xxl-inline ms-1"><?= e(__('common.archive')) ?></span>
                          </button>
                        </form>
                      <?php else: ?>
                        <form method="post" action="/users/<?= (int) $user['id'] ?>/restore" class="d-inline"
                              data-confirm="<?= e(__('common.confirm_restore')) ?>">
                          <?= CsrfMiddleware::field() ?>
                          <button type="submit" class="btn btn-sm btn-outline-success"
                                  aria-label="<?= e(__('common.restore') . ' â€” ' . $user['username']) ?>"
                                  title="<?= e(__('common.restore')) ?>">
                            <?= icon('unarchive') ?>
                            <span class="d-none d-xxl-inline ms-1"><?= e(__('common.restore')) ?></span>
                          </button>
                        </form>
                      <?php endif; ?>
                      <div class="dropdown d-inline-block">
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown"
                                data-bs-boundary="viewport" aria-expanded="false"
                                aria-label="<?= e(__('users.security_actions')) ?>">
                          <?= icon('shield') ?>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                          <li><h6 class="dropdown-header"><?= e(__('users.security_actions')) ?></h6></li>
                          <li>
                            <form method="post" action="/users/<?= (int) $user['id'] ?>/reset-password"
                                  data-confirm="<?= e(__('users.confirm_reset_password')) ?>">
                              <?= CsrfMiddleware::field() ?>
                              <button type="submit" class="dropdown-item d-flex align-items-center gap-2">
                                <?= icon('refresh', 'n-icon-sm') ?>
                                <span><?= e(__('users.reset_password')) ?></span>
                              </button>
                            </form>
                          </li>
                          <?php if ($recoveryAvailable): ?>
                            <li>
                              <form method="post" action="/users/<?= (int) $user['id'] ?>/recovery-card"
                                    data-confirm="<?= e($card !== null ? __('users.confirm_replace_card') : __('users.confirm_issue_card')) ?>">
                                <?= CsrfMiddleware::field() ?>
                                <button type="submit" class="dropdown-item d-flex align-items-center gap-2">
                                  <?= icon('shield-check', 'n-icon-sm') ?>
                                  <span><?= e($card !== null ? __('users.replace_card') : __('users.issue_card')) ?></span>
                                </button>
                              </form>
                            </li>
                            <?php if ($card !== null): ?>
                              <li>
                                <form method="post" action="/users/<?= (int) $user['id'] ?>/recovery-card/revoke"
                                      data-confirm="<?= e(__('users.confirm_revoke_card')) ?>">
                                  <?= CsrfMiddleware::field() ?>
                                  <button type="submit" class="dropdown-item d-flex align-items-center gap-2 text-danger">
                                    <?= icon('x-circle', 'n-icon-sm') ?>
                                    <span><?= e(__('users.revoke_card')) ?></span>
                                  </button>
                                </form>
                              </li>
                            <?php endif; ?>
                          <?php endif; ?>
                        </ul>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <!-- ADD TAB -->
  <div class="tab-pane fade" id="add-panel" role="tabpanel">
    <div class="n-form-card-powerful">
      <div class="n-form-card-header">
        <div class="n-form-card-icon">
          <?= icon('plus', 'n-icon-lg') ?>
        </div>
        <div>
          <h2 class="n-form-card-title"><?= e(__('users.tab_add')) ?></h2>
          <p class="n-form-card-subtitle"><?= e(__('users.form_add_subtitle')) ?></p>
        </div>
      </div>

      <form method="post" action="/users" class="n-form-powerful">
        <?= CsrfMiddleware::field() ?>

        <div class="n-form-group-powerful">
          <label class="n-label-powerful" for="person_new"><span><?= e(__('users.person')) ?></span></label>
          <select class="form-select n-input-powerful" id="person_new" name="person" required>
            <option value=""><?= e(__('users.person_placeholder')) ?></option>
            <?php foreach (['teacher', 'student', 'guardian'] as $personType): ?>
              <?php if (!empty($personChoices[$personType])): ?>
                <optgroup label="<?= e(__('users.person_type.' . $personType) . ' (' . count($personChoices[$personType]) . ')') ?>">
                  <?php foreach ($personChoices[$personType] as $person): ?>
                    <option value="<?= e($personType . ':' . $person['id']) ?>">
                      <?= e($person['code'] . ' — ' . $person['full_name']) ?>
                    </option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endif; ?>
            <?php endforeach; ?>
          </select>
          <div class="form-text"><?= e(__('users.person_help')) ?></div>
        </div>

        <div class="n-form-group-powerful">
          <label class="n-label-powerful" for="role_code_new"><span><?= e(__('users.role')) ?></span></label>
          <select class="form-select n-input-powerful" id="role_code_new" name="role_code" required>
            <?php foreach ($roles as $role): ?>
              <option value="<?= e($role['code']) ?>">
                <?= e(currentLocale() === 'ar' ? $role['name_ar'] : $role['name_en']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <div class="form-text"><?= e(__('users.role_help')) ?></div>
        </div>

        <div class="n-form-group-powerful">
          <label class="n-label-powerful" for="username_new"><span><?= e(__('users.username')) ?> (<?= e(__('common.optional')) ?>)</span></label>
          <input type="text" class="form-control n-input-powerful" id="username_new" name="username"
                 pattern="[a-zA-Z0-9_.\-]{3,50}">
          <div class="form-text"><?= e(__('users.username_help')) ?></div>
        </div>

        <div class="n-form-group-powerful">
          <label class="n-label-powerful" for="email_new"><span><?= e(__('users.email')) ?> (<?= e(__('common.optional')) ?>)</span></label>
          <input type="email" class="form-control n-input-powerful" id="email_new" name="email">
          <div class="form-text"><?= e(__('users.email_help')) ?></div>
        </div>

        <div class="n-form-actions">
          <button type="button" class="btn btn-secondary n-btn-powerful-secondary" data-tab-switch="list-tab">
            <?= icon('close') ?>
            <span><?= e(__('common.cancel')) ?></span>
          </button>
          <button type="submit" class="btn btn-primary n-btn-powerful">
            <?= icon('check') ?>
            <span><?= e(__('users.provision_submit')) ?></span>
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- EDIT TAB -->
  <div class="tab-pane fade" id="edit-panel" role="tabpanel">
    <div class="n-form-card-powerful">
      <div class="n-form-card-header">
        <div class="n-form-card-icon">
          <?= icon('edit', 'n-icon-lg') ?>
        </div>
        <div>
          <h2 class="n-form-card-title"><?= e(__('users.tab_edit')) ?></h2>
          <p class="n-form-card-subtitle"><?= e(__('users.form_edit_subtitle')) ?></p>
        </div>
      </div>

      <form method="post" action="/users/" id="editUserForm" class="n-form-powerful">
        <?= CsrfMiddleware::field() ?>

        <div class="n-form-group-powerful">
          <label class="n-label-powerful" for="username_edit"><span><?= e(__('users.username')) ?></span></label>
          <input type="text" class="form-control n-input-powerful" id="username_edit" name="username"
                 pattern="[a-zA-Z0-9_.\-]{3,50}" required>
        </div>

        <div class="n-form-group-powerful">
          <label class="n-label-powerful" for="full_name_edit"><span><?= e(__('users.full_name')) ?></span></label>
          <input type="text" class="form-control n-input-powerful" id="full_name_edit" name="full_name" required>
        </div>

        <div class="n-form-group-powerful">
          <label class="n-label-powerful" for="email_edit"><span><?= e(__('users.email')) ?> (<?= e(__('common.optional')) ?>)</span></label>
          <input type="email" class="form-control n-input-powerful" id="email_edit" name="email">
          <div class="form-text"><?= e(__('users.email_help')) ?></div>
        </div>

        <div class="n-form-group-powerful">
          <label class="n-label-powerful" for="role_code_edit"><span><?= e(__('users.role')) ?></span></label>
          <select class="form-select n-input-powerful" id="role_code_edit" name="role_code" required>
            <?php foreach ($roles as $role): ?>
              <option value="<?= e($role['code']) ?>">
                <?= e(currentLocale() === 'ar' ? $role['name_ar'] : $role['name_en']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="alert alert-light border small mb-0">
          <?= e(__('users.password_not_editable')) ?>
        </div>

        <div class="n-form-actions">
          <button type="button" class="btn btn-secondary n-btn-powerful-secondary" data-tab-switch="list-tab">
            <?= icon('close') ?>
            <span><?= e(__('common.cancel')) ?></span>
          </button>
          <button type="submit" class="btn btn-primary n-btn-powerful">
            <?= icon('check') ?>
            <span><?= e(__('common.update')) ?></span>
          </button>
        </div>
      </form>
    </div>
  </div>

</div>

<?php
ob_start();
$title = __("app.import");
$action = "/import/users";
$templateUrl = "/import/users/template";
require dirname(__DIR__) . "/partials/import_modal.php";
$pageModals = ob_get_clean();
require dirname(__DIR__) . '/layout/end.php';
?>
