<?php
/**
 * Batch onboarding: provision the next eligible people from the roster and
 * print their one-time activation codes.
 *
 * @var array $coverage
 * @var array $types
 * @var array|null $results
 * @var array|null $requested
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('users.onboarding.title');
$activeNav = 'users';
$pageSubtitleHtml = '<p class="n-hero-sub">' . e(__('users.onboarding.description')) . '</p>';
ob_start(); ?>
<a href="/users" class="btn btn-outline-secondary">
  <?= icon('chevron-right', 'n-icon-sm') ?>
  <span><?= e(__('users.back_to_list')) ?></span>
</a>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="n-page-shell">
  <div class="alert alert-info d-flex gap-2 align-items-start mb-4">
    <?= icon('shield-check', 'n-icon-sm') ?>
    <div>
      <strong><?= e(__('users.onboarding.policy_title')) ?></strong>
      <div class="small"><?= e(__('users.onboarding.policy_body')) ?></div>
    </div>
  </div>

  <div class="row g-3 mb-4">
    <?php foreach (['student', 'teacher'] as $type): $c = $coverage[$type]; ?>
      <div class="col-12 col-lg-6">
        <div class="card h-100">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-start mb-3">
              <div>
                <div class="text-muted small"><?= e(__('users.person_type.' . $type)) ?></div>
                <div class="fs-3 fw-bold"><?= number_format($c['eligible']) ?></div>
                <div class="small text-muted"><?= e(__('users.onboarding.eligible')) ?></div>
              </div>
              <span class="badge text-bg-light"><?= number_format($c['total']) ?> <?= e(__('users.onboarding.on_roster')) ?></span>
            </div>
            <dl class="row small mb-0">
              <dt class="col-7 fw-normal text-muted"><?= e(__('users.onboarding.linked')) ?></dt>
              <dd class="col-5 text-end mb-1"><?= number_format($c['linked']) ?></dd>
              <dt class="col-7 fw-normal text-muted"><?= e(__('users.onboarding.missing_code')) ?></dt>
              <dd class="col-5 text-end mb-1"><?= number_format($c['missing_code']) ?></dd>
            </dl>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($results !== null): ?>
    <?php if (!empty($results['provisioned'])): ?>
      <div class="card mb-4" id="slips">
        <div class="card-body">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
              <h2 class="h5 mb-1"><?= e(__('users.onboarding.slips_title', ['count' => count($results['provisioned'])])) ?></h2>
              <p class="small text-muted mb-0"><?= e(__('users.onboarding.slips_help')) ?></p>
            </div>
            <button type="button" class="btn btn-primary no-print" data-print-temp>
              <?= icon('printer', 'n-icon-sm') ?>
              <span><?= e(__('users.temp_password_print')) ?></span>
            </button>
          </div>

          <div class="row g-3">
            <?php foreach ($results['provisioned'] as $slip): ?>
              <div class="col-12 col-md-6 col-xl-4">
                <div class="border rounded p-3 h-100">
                  <div class="small text-muted mb-1"><?= e(__('users.onboarding.slip_school')) ?></div>
                  <div class="fw-semibold mb-2"><?= e($slip['full_name']) ?></div>
                  <div class="small text-muted"><?= e(__('users.username')) ?></div>
                  <div class="mb-2" dir="ltr"><?= e($slip['username']) ?></div>
                  <div class="small text-muted"><?= e(__('users.code_label')) ?></div>
                  <code class="d-block mb-2" dir="ltr" style="font-size:1.05rem;letter-spacing:.04em"><?= e($slip['code']) ?></code>
                  <div class="small text-muted"><?= e(__('users.code_expires', ['time' => $slip['expires_at']])) ?></div>
                  <div class="small text-muted mt-2"><?= e(__('users.code_steps')) ?></div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <?php if (!empty($results['failed'])): ?>
      <div class="card mb-4">
        <div class="card-body">
          <h2 class="h5 mb-1"><?= e(__('users.onboarding.failed_title')) ?></h2>
          <p class="small text-muted"><?= e(__('users.onboarding.failed_help')) ?></p>
          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead>
                <tr>
                  <th scope="col"><?= e(__('users.username')) ?></th>
                  <th scope="col"><?= e(__('users.onboarding.reason')) ?></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($results['failed'] as $row): ?>
                  <tr>
                    <td dir="ltr"><?= e($row['code']) ?></td>
                    <td><code><?= e($row['reason']) ?></code></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <div class="alert alert-secondary no-print">
      <?= e(__('users.onboarding.remaining_after', ['count' => number_format($results['remaining'])])) ?>
    </div>
  <?php endif; ?>

  <div class="row g-3 no-print">
    <div class="col-12 col-lg-6">
      <div class="card h-100">
        <div class="card-body">
          <h2 class="h5 mb-1"><?= e(__('users.onboarding.students_title')) ?></h2>
          <p class="small text-muted"><?= e(__('users.onboarding.students_help')) ?></p>
          <form method="post" action="/users/onboarding" class="row g-2 align-items-end">
            <?= CsrfMiddleware::field() ?>
            <input type="hidden" name="person_type" value="student">
            <input type="hidden" name="role_code" value="student">
            <div class="col-7">
              <label class="form-label small" for="student_limit"><?= e(__('users.onboarding.limit')) ?></label>
              <input type="number" class="form-control" id="student_limit" name="limit" min="1" max="<?= (int) \App\Services\BulkAccountProvisioningService::MAX_BATCH ?>" value="25" required>
            </div>
            <div class="col-5 d-grid">
              <button type="submit" class="btn btn-primary" <?= $coverage['student']['eligible'] === 0 ? 'disabled' : '' ?>>
                <?= e(__('users.onboarding.provision')) ?>
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>

    <div class="col-12 col-lg-6">
      <div class="card h-100">
        <div class="card-body">
          <h2 class="h5 mb-1"><?= e(__('users.onboarding.teachers_title')) ?></h2>
          <p class="small text-muted"><?= e(__('users.onboarding.teachers_help')) ?></p>
          <form method="post" action="/users/onboarding" class="row g-2 align-items-end">
            <?= CsrfMiddleware::field() ?>
            <input type="hidden" name="person_type" value="teacher">
            <div class="col-12 col-sm-4">
              <label class="form-label small" for="teacher_role"><?= e(__('users.role')) ?></label>
              <select class="form-select" id="teacher_role" name="role_code">
                <?php foreach ($types['teacher']['roles'] as $role): ?>
                  <option value="<?= e($role) ?>" <?= $role === 'teacher' ? 'selected' : '' ?>><?= e(__('roles.' . $role)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-6 col-sm-3">
              <label class="form-label small" for="teacher_limit"><?= e(__('users.onboarding.limit')) ?></label>
              <input type="number" class="form-control" id="teacher_limit" name="limit" min="1" max="<?= (int) \App\Services\BulkAccountProvisioningService::MAX_BATCH ?>" value="25" required>
            </div>
            <div class="col-6 col-sm-5 d-grid">
              <button type="submit" class="btn btn-primary" <?= $coverage['teacher']['eligible'] === 0 ? 'disabled' : '' ?>>
                <?= e(__('users.onboarding.provision')) ?>
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
</div>

<style>
#slips code { color: var(--n-ink); }
@media print {
  .no-print, .n-sidebar, .n-topbar, .n-mobile-bar, footer { display: none !important; }
  .n-main { margin: 0 !important; padding: 0 !important; }
  #slips .col-12 { flex: 0 0 50%; max-width: 50%; }
}
</style>
