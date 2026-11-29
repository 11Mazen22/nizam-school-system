<?php
/**
 * Guided activation of the Executive Office.
 *
 * @var array<string, array{label:string,title:string,description:string,icon:string,gate:bool}> $steps
 * @var string $step
 * @var array<string,mixed> $state
 * @var array<string, array<string,int>> $workflow
 * @var array $positions @var array $departments @var array $memberships @var array $users @var array $teachers
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('executive.setup.title');
$activeNav = 'executive-setup';
ob_start(); ?><p class="n-hero-sub"><?= e(__('executive.setup.description')) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
ob_start(); ?>
<a class="btn btn-outline-secondary" href="/executive/configuration"><?= icon('settings') ?><?= e(__('executive.config.title')) ?></a>
<?php $pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';

$order = array_keys($steps);
$currentIndex = (int) array_search($step, $order, true);
$prev = $currentIndex > 0 ? $order[$currentIndex - 1] : null;
$next = $currentIndex < count($order) - 1 ? $order[$currentIndex + 1] : null;
$gateByStep = [];
foreach ($state['gates'] as $gate) {
    $gateByStep[$gate['step']] = $gate;
}
$gateCount = count($state['gates']);
$gatePassed = $gateCount - count($state['blocking']);
$stepUrl = static fn (string $key): string => '/executive/setup?step=' . $key;
$holderName = static fn (array $holder): string => currentLocale() === 'ar' ? $holder['role_ar'] : $holder['role_en'];
?>

<div class="n-setup-head">
  <div class="n-setup-progress">
    <div class="n-setup-progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="<?= $gateCount ?>" aria-valuenow="<?= $gatePassed ?>" aria-label="<?= e(__('executive.setup.readiness')) ?>">
      <span style="width: <?= $gateCount > 0 ? (int) round($gatePassed / $gateCount * 100) : 0 ?>%"></span>
    </div>
    <p class="n-setup-progress-text">
      <?= e(__('executive.setup.readiness_value', ['passed' => (string) $gatePassed, 'total' => (string) $gateCount])) ?>
      <?php if ($state['ready']): ?><span class="badge text-bg-success"><?= e(__('executive.setup.ready')) ?></span><?php else: ?><span class="badge text-bg-warning"><?= e(__('executive.setup.not_ready')) ?></span><?php endif; ?>
    </p>
  </div>
  <?php if ($state['completed_at'] !== null): ?>
    <p class="n-setup-completed"><?= icon('check-circle') ?><span><?= e(__('executive.setup.completed_on')) ?> <span dir="ltr"><?= e((string) $state['completed_at']) ?></span></span></p>
  <?php endif; ?>
</div>

<nav class="n-setup-steps" aria-label="<?= e(__('executive.setup.steps_label')) ?>">
  <?php foreach ($steps as $key => $meta): ?>
    <?php
    $gate = $gateByStep[$key] ?? null;
    $done = $gate !== null && $gate['passed'];
    $class = 'n-setup-step' . ($key === $step ? ' active' : '') . ($done ? ' is-done' : '');
    ?>
    <a class="<?= $class ?>" href="<?= e($stepUrl($key)) ?>" <?= $key === $step ? 'aria-current="step"' : '' ?>>
      <span class="n-setup-step-index"><?= $done ? icon('check') : (int) (array_search($key, $order, true) + 1) ?></span>
      <span class="n-setup-step-label"><?= e($meta['label']) ?></span>
    </a>
  <?php endforeach; ?>
</nav>

<section class="card n-setup-card" aria-labelledby="setup-stage-title">
  <div class="card-header n-setup-card-head">
    <?= icon($steps[$step]['icon']) ?>
    <span id="setup-stage-title"><?= e($steps[$step]['title']) ?></span>
    <?php if (($gateByStep[$step]['passed'] ?? null) === true): ?><span class="badge text-bg-success ms-auto"><?= e(__('executive.setup.stage_done')) ?></span>
    <?php elseif (($gateByStep[$step]['passed'] ?? null) === false): ?><span class="badge text-bg-warning ms-auto"><?= e(__('executive.setup.stage_open')) ?></span><?php endif; ?>
  </div>
  <div class="card-body">
    <p class="text-muted"><?= e($steps[$step]['description']) ?></p>

    <?php if ($step === 'organisation'): ?>
      <div class="row g-3">
        <div class="col-lg-6">
          <h3 class="h6 d-flex align-items-center gap-2"><?= icon('layers') ?><?= e(__('executive.config.positions')) ?><span class="badge text-bg-light"><?= count($positions) ?></span></h3>
          <?php if ($positions === []): ?>
            <p class="small text-muted"><?= e(__('executive.setup.no_positions')) ?></p>
          <?php else: ?>
            <ul class="n-setup-list">
              <?php foreach ($positions as $position): ?>
                <li><span><?= e(currentLocale() === 'ar' ? $position['name_ar'] : $position['name_en']) ?></span><code dir="ltr"><?= e($position['code']) ?></code></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <details class="mt-2" <?= $positions === [] ? 'open' : '' ?>>
            <summary class="fw-semibold"><?= icon('plus') ?> <?= e(__('executive.config.add_position')) ?></summary>
            <?php $setup = true; require dirname(__DIR__) . '/executive/partials/position-form.php'; ?>
          </details>
        </div>
        <div class="col-lg-6">
          <h3 class="h6 d-flex align-items-center gap-2"><?= icon('building') ?><?= e(__('executive.config.departments')) ?><span class="badge text-bg-light"><?= count($departments) ?></span></h3>
          <?php if ($departments === []): ?>
            <p class="small text-muted"><?= e(__('executive.setup.no_departments')) ?></p>
          <?php else: ?>
            <ul class="n-setup-list">
              <?php foreach ($departments as $department): ?>
                <li><span><?= e(currentLocale() === 'ar' ? $department['name_ar'] : $department['name_en']) ?></span><code dir="ltr"><?= e($department['code']) ?></code></li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <details class="mt-2" <?= $departments === [] ? 'open' : '' ?>>
            <summary class="fw-semibold"><?= icon('plus') ?> <?= e(__('executive.config.add_department')) ?></summary>
            <?php $setup = true; require dirname(__DIR__) . '/executive/partials/department-form.php'; ?>
          </details>
        </div>
      </div>

    <?php elseif ($step === 'members'): ?>
      <div class="row g-3">
        <div class="col-lg-7">
          <h3 class="h6 d-flex align-items-center gap-2"><?= icon('users') ?><?= e(__('executive.config.members')) ?><span class="badge text-bg-light"><?= (int) $state['members'] ?></span></h3>
          <?php if ($memberships === []): ?>
            <p class="small text-muted"><?= e(__('executive.config.no_members')) ?></p>
          <?php else: ?>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0 n-table-stack">
              <thead><tr><th><?= e(__('executive.member')) ?></th><th><?= e(__('executive.position')) ?></th><th><?= e(__('executive.status')) ?></th><th></th></tr></thead>
              <tbody><?php foreach ($memberships as $membership): ?>
                <tr>
                  <td data-label="<?= e(__('executive.member')) ?>"><?= e($membership['user_name'] ?? $membership['teacher_name'] ?? '—') ?></td>
                  <td data-label="<?= e(__('executive.position')) ?>"><?= e(currentLocale() === 'ar' ? $membership['position_name_ar'] : $membership['position_name_en']) ?></td>
                  <td data-label="<?= e(__('executive.status')) ?>"><span class="badge text-bg-<?= $membership['status'] === 'active' ? 'success' : 'secondary' ?>"><?= e(__('executive.membership_status.' . $membership['status'])) ?></span></td>
                  <td class="text-end"><a class="btn btn-sm btn-ghost" href="/executive/configuration/memberships/<?= (int) $membership['id'] ?>/edit?from=setup"><?= icon('edit') ?><?= e(__('executive.config.edit_member')) ?></a></td>
                </tr>
              <?php endforeach; ?></tbody>
            </table></div>
          <?php endif; ?>
          <?php if ((int) $state['members_without_account'] > 0): ?>
            <p class="small text-warning-emphasis mt-2 mb-0"><?= icon('info') ?> <?= e(__('executive.setup.members_without_account', ['count' => (string) $state['members_without_account']])) ?></p>
          <?php endif; ?>
        </div>
        <div class="col-lg-5">
          <h3 class="h6"><?= icon('plus') ?> <?= e(__('executive.config.add_member')) ?></h3>
          <?php $setup = true; require dirname(__DIR__) . '/executive/partials/member-form.php'; ?>
        </div>
      </div>

    <?php elseif ($step === 'responsibilities'): ?>
      <p class="small text-muted"><?= e(__('executive.setup.responsibilities_hint')) ?></p>
      <div class="row row-cols-1 row-cols-md-2 g-3">
        <?php foreach ($state['responsibilities'] as $domain): ?>
          <div class="col">
            <div class="n-setup-domain<?= $domain['holders'] === [] ? ' is-gap' : '' ?>">
              <div class="n-setup-domain-head">
                <?= icon($domain['icon']) ?>
                <a href="<?= e($domain['href']) ?>"><?= e($domain['label']) ?></a>
                <?php if ($domain['holders'] === []): ?><span class="badge text-bg-warning ms-auto"><?= e(__('executive.setup.no_holder')) ?></span>
                <?php else: ?><span class="badge text-bg-success ms-auto"><?= (string) count($domain['holders']) ?></span><?php endif; ?>
              </div>
              <?php if ($domain['holders'] === []): ?>
                <p class="small text-muted mb-0"><?= e(__('executive.setup.no_holder_hint', ['permission' => $domain['permission']])) ?></p>
              <?php else: ?>
                <ul class="n-setup-holders">
                  <?php foreach ($domain['holders'] as $holder): ?>
                    <li><strong><?= e($holder['name']) ?></strong><span class="small text-muted"> · <?= e($holderName($holder)) ?></span></li>
                  <?php endforeach; ?>
                </ul>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <p class="small text-muted mt-3 mb-0"><?= icon('info') ?> <?= e(__('executive.setup.delegations_note', ['count' => (string) $state['delegations']])) ?></p>

    <?php elseif ($step === 'permissions'): ?>
      <p class="small text-muted"><?= e(__('executive.setup.permissions_hint')) ?></p>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead><tr><th><?= e(__('executive.setup.role')) ?></th><th><?= e(__('executive.setup.permission_count')) ?></th><th><?= e(__('executive.setup.permissions_granted')) ?></th></tr></thead>
          <tbody>
          <?php foreach ($state['roles'] as $role): ?>
            <tr>
              <td><strong><?= e(currentLocale() === 'ar' ? $role['role_name_ar'] : $role['role_name_en']) ?></strong><small class="d-block text-muted" dir="ltr"><?= e($role['role_code']) ?></small></td>
              <td dir="ltr"><span class="badge text-bg-light"><?= count($role['permissions']) ?></span></td>
              <td><div class="n-setup-chips"><?php foreach ($role['permissions'] as $code): ?><code><?= e(substr($code, strlen('executive.'))) ?></code><?php endforeach; ?></div></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <a class="btn btn-outline-secondary mt-3" href="/settings/roles"><?= icon('shield-check') ?><?= e(__('executive.setup.manage_roles')) ?></a>

    <?php elseif ($step === 'workflow'): ?>
      <p class="small text-muted"><?= e(__('executive.setup.workflow_hint')) ?></p>
      <?php
      $chains = [
          ['executive.decisions.title', 'decision_status', 'decisions', ['draft', 'review', 'approved', 'issued', 'in_progress', 'implemented', 'verified', 'closed'], '/executive/decisions'],
          ['executive.requests.title', 'request_status', 'requests', ['submitted', 'review', 'approved', 'in_progress', 'completed', 'closed'], '/executive/requests'],
          ['executive.tasks.title', 'task_status', 'tasks', ['new', 'assigned', 'acknowledged', 'in_progress', 'awaiting_review', 'completed'], '/executive/tasks'],
          ['executive.meetings.title', 'meeting_status', 'meetings', ['scheduled', 'held'], '/executive/meetings'],
      ];
      ?>
      <div class="n-setup-chains">
        <?php foreach ($chains as [$titleKey, $prefix, $bucket, $statuses, $href]): ?>
          <div class="n-setup-chain">
            <h3 class="h6"><a href="<?= e($href) ?>"><?= e(__($titleKey)) ?></a></h3>
            <ol class="n-setup-chain-track">
              <?php foreach ($statuses as $status): ?>
                <li>
                  <span class="n-setup-chain-stage"><?= e(__('executive.' . $prefix . '.' . $status, ['default' => $status])) ?></span>
                  <span class="n-setup-chain-count"><?= (int) ($workflow[$bucket][$status] ?? 0) ?></span>
                </li>
              <?php endforeach; ?>
            </ol>
          </div>
        <?php endforeach; ?>
        <div class="n-setup-chain">
          <h3 class="h6"><?= e(__('executive.setup.minutes_chain')) ?></h3>
          <ol class="n-setup-chain-track">
            <?php foreach (['none', 'draft', 'approved'] as $status): ?>
              <li><span class="n-setup-chain-stage"><?= e(__('executive.minutes_status.' . $status)) ?></span><span class="n-setup-chain-count"><?= (int) ($workflow['minutes'][$status] ?? 0) ?></span></li>
            <?php endforeach; ?>
          </ol>
        </div>
      </div>

    <?php elseif ($step === 'settings'): ?>
      <div class="row g-3">
        <div class="col-lg-6">
          <h3 class="h6"><?= icon('bell') ?><?= e(__('executive.setup.reminders_title')) ?></h3>
          <p class="small text-muted"><?= e(__('executive.setup.reminders_hint')) ?></p>
          <form method="post" action="/executive/setup/settings" class="row g-2 align-items-end">
            <?= CsrfMiddleware::field() ?>
            <div class="col-sm-6">
              <label class="form-label" for="reminder_days"><?= e(__('executive.setup.reminder_days')) ?></label>
              <input class="form-control" type="number" id="reminder_days" name="reminder_days" min="1" max="30" value="<?= (int) $state['reminder_days'] ?>" required>
            </div>
            <div class="col-sm-6"><button class="btn btn-primary w-100" type="submit"><?= e(__('executive.save')) ?></button></div>
          </form>
        </div>
        <div class="col-lg-6">
          <h3 class="h6"><?= icon('activity') ?><?= e(__('executive.setup.operational_state')) ?></h3>
          <ul class="n-setup-list">
            <li><span><?= e(__('executive.setup.step_organisation')) ?></span><strong><?= e(__('executive.setup.counts_org', ['positions' => (string) $state['positions'], 'departments' => (string) $state['departments']])) ?></strong></li>
            <li><span><?= e(__('executive.setup.step_members')) ?></span><strong><?= (int) $state['members'] ?></strong></li>
            <li><span><?= e(__('executive.setup.active_delegations')) ?></span><strong><?= (int) $state['delegations'] ?></strong></li>
            <li><span><?= e(__('executive.setup.activated_at')) ?></span><strong dir="ltr"><?= e($state['completed_at'] ?? '—') ?></strong></li>
          </ul>
        </div>
      </div>

    <?php elseif ($step === 'review'): ?>
      <div class="n-setup-gates">
        <?php foreach ($state['gates'] as $gate): ?>
          <div class="n-setup-gate<?= $gate['passed'] ? ' is-passed' : ' is-blocked' ?>">
            <span class="n-setup-gate-icon"><?= icon($gate['passed'] ? 'check-circle' : 'x-circle') ?></span>
            <div>
              <strong><?= e($gate['label']) ?></strong>
              <p class="small mb-0"><?= e($gate['detail']) ?></p>
            </div>
            <a class="btn btn-sm btn-ghost ms-auto" href="<?= e($stepUrl($gate['step'])) ?>"><?= e(__('executive.setup.fix_gate')) ?></a>
          </div>
        <?php endforeach; ?>
      </div>

      <?php if ($state['completed_at'] !== null): ?>
        <div class="alert alert-success mt-3 mb-0">
          <?= icon('check-circle') ?>
          <div><strong><?= e(__('executive.setup.already_active')) ?></strong><p class="mb-0 small"><?= e(__('executive.setup.already_active_hint', ['date' => (string) $state['completed_at']])) ?></p></div>
        </div>
      <?php elseif ($state['ready']): ?>
        <form method="post" action="/executive/setup/complete" class="mt-3" data-confirm="<?= e(__('executive.setup.confirm_activate')) ?>">
          <?= CsrfMiddleware::field() ?>
          <button class="btn btn-primary" type="submit"><?= icon('check-circle') ?><?= e(__('executive.setup.activate')) ?></button>
        </form>
      <?php else: ?>
        <div class="alert alert-warning mt-3 mb-0">
          <?= icon('alert-triangle') ?>
          <div>
            <strong><?= e(__('executive.setup.blocked_title')) ?></strong>
            <ul class="mb-0 small"><?php foreach ($state['blocking'] as $gate): ?><li><?= e($gate['label']) ?></li><?php endforeach; ?></ul>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
  <div class="card-footer n-setup-footer">
    <?php if ($prev !== null): ?><a class="btn btn-ghost" href="<?= e($stepUrl($prev)) ?>"><?= icon('chevron-right') ?><?= e($steps[$prev]['label']) ?></a><?php else: ?><span></span><?php endif; ?>
    <?php if ($next !== null): ?><a class="btn btn-primary" href="<?= e($stepUrl($next)) ?>"><?= e($steps[$next]['label']) ?><?= icon('chevron-left') ?></a><?php endif; ?>
  </div>
</section>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
