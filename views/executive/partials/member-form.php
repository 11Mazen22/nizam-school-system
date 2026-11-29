<?php
/**
 * Shared "appoint an executive member" form.
 *
 * @var array $positions
 * @var array $departments
 * @var array $users
 * @var array $teachers
 * @var bool $setup when true the form returns to the guided setup wizard
 */
use App\Middleware\CsrfMiddleware;

$setup = $setup ?? false;
$suffix = $setup ? 'setup' : 'config';
?>
<?php if ($positions === []): ?>
  <p class="text-danger mt-2 mb-0"><?= e(__('executive.config.need_position')) ?></p>
<?php else: ?>
<form method="post" action="/executive/configuration/memberships" class="row g-2 mt-2">
  <?= CsrfMiddleware::field() ?>
  <?php if ($setup): ?><input type="hidden" name="redirect" value="setup"><?php endif; ?>
  <div class="col-md-6"><label class="form-label" for="member-user-<?= e($suffix) ?>"><?= e(__('executive.config.user_account')) ?></label><select class="form-select" id="member-user-<?= e($suffix) ?>" name="user_id"><option value=""><?= e(__('executive.none')) ?></option><?php foreach ($users as $user): ?><option value="<?= (int) $user['id'] ?>"><?= e($user['full_name']) ?> (<?= e($user['username']) ?>)</option><?php endforeach; ?></select></div>
  <div class="col-md-6"><label class="form-label" for="member-teacher-<?= e($suffix) ?>"><?= e(__('executive.config.teacher_record')) ?></label><select class="form-select" id="member-teacher-<?= e($suffix) ?>" name="teacher_id"><option value=""><?= e(__('executive.none')) ?></option><?php foreach ($teachers as $teacher): ?><option value="<?= (int) $teacher['id'] ?>"><?= e($teacher['full_name']) ?> (<?= e($teacher['teacher_code'] ?? '') ?>)</option><?php endforeach; ?></select></div>
  <?php $membership = null; require __DIR__ . '/membership-fields.php'; ?>
  <div class="col-12"><p class="small text-muted"><?= e(__('executive.config.identity_hint')) ?></p><button class="btn btn-primary" type="submit"><?= icon('plus') ?><?= e(__('executive.config.add_member')) ?></button></div>
</form>
<?php endif; ?>
