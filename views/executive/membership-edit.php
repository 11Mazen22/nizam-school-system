<?php
/**
 * Edit an existing Executive membership.
 *
 * The person and staff record are fixed here on purpose: moving an appointment
 * to a different person is an end-and-appoint decision, not an edit. Position,
 * department, period, status and notes are editable and go through exactly the
 * same validation as the appoint form.
 *
 * @var array<string,mixed> $membership
 * @var array $positions
 * @var array $departments
 * @var bool $fromSetup when true the form returns to the guided setup wizard
 */
use App\Middleware\CsrfMiddleware;

$pageTitle = __('executive.config.edit_member');
$activeNav = $fromSetup ? 'executive-setup' : 'executive-configuration';
$identity = $membership['user_name'] ?? $membership['teacher_name'] ?? '—';
$identityMeta = $membership['username'] ?? $membership['teacher_code'] ?? '';
$backHref = $fromSetup ? '/executive/setup?step=members' : '/executive/configuration#members';
$userId = $membership['user_id'] === null ? '' : (string) (int) $membership['user_id'];
$teacherId = $membership['teacher_id'] === null ? '' : (string) (int) $membership['teacher_id'];
$suffix = 'edit';

ob_start(); ?><p class="n-hero-sub"><?= e(__('executive.config.edit_hint')) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>
<section class="card n-membership-edit" aria-labelledby="membership-edit-title">
  <div class="card-header">
    <?= icon('edit') ?><span id="membership-edit-title"><?= e(__('executive.config.edit_member')) ?></span>
    <a class="btn btn-sm btn-ghost ms-auto" href="<?= e($backHref) ?>"><?= icon('chevron-right') ?><?= e(__('executive.config.members')) ?></a>
  </div>
  <div class="card-body">
    <p class="mb-3"><strong><?= e($identity) ?></strong><?php if ($identityMeta !== ''): ?><span class="small text-muted" dir="ltr"> · <?= e($identityMeta) ?></span><?php endif; ?></p>
    <?php if ($positions === []): ?>
      <p class="text-danger mb-0"><?= e(__('executive.config.need_position')) ?></p>
    <?php else: ?>
    <form method="post" action="/executive/configuration/memberships" class="row g-2">
      <?= CsrfMiddleware::field() ?>
      <input type="hidden" name="id" value="<?= (int) $membership['id'] ?>">
      <input type="hidden" name="user_id" value="<?= e($userId) ?>">
      <input type="hidden" name="teacher_id" value="<?= e($teacherId) ?>">
      <?php if ($fromSetup): ?><input type="hidden" name="redirect" value="setup"><?php endif; ?>
      <?php require __DIR__ . '/partials/membership-fields.php'; ?>
      <div class="col-12 mt-2"><button class="btn btn-primary" type="submit"><?= icon('check') ?><?= e(__('common.save')) ?></button></div>
    </form>
    <?php endif; ?>
  </div>
</section>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
