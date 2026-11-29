<?php
/**
 * Shared "add department" form.
 *
 * @var array $departments existing departments, offered as possible parents
 * @var bool $setup when true the form returns to the guided setup wizard
 */
use App\Middleware\CsrfMiddleware;

$setup = $setup ?? false;
?>
<form method="post" action="/executive/configuration/departments" class="row g-2 mt-2">
  <?= CsrfMiddleware::field() ?>
  <?php if ($setup): ?><input type="hidden" name="redirect" value="setup"><?php endif; ?>
  <div class="col-md-4"><label class="form-label" for="new-d-en"><?= e(__('executive.config.name_en')) ?></label><input class="form-control" id="new-d-en" name="name_en" required></div>
  <div class="col-md-4"><label class="form-label" for="new-d-ar"><?= e(__('executive.config.name_ar')) ?></label><input class="form-control" id="new-d-ar" name="name_ar" required></div>
  <div class="col-md-4"><label class="form-label" for="new-d-code"><?= e(__('executive.config.code')) ?></label><input class="form-control" id="new-d-code" name="code" required pattern="[a-z][a-z0-9_]{1,39}" placeholder="department_code"></div>
  <div class="col-md-6"><label class="form-label" for="new-d-parent"><?= e(__('executive.config.parent')) ?></label><select class="form-select" id="new-d-parent" name="parent_id"><option value=""><?= e(__('executive.none')) ?></option><?php foreach ($departments as $department): ?><option value="<?= (int) $department['id'] ?>"><?= e(currentLocale() === 'ar' ? $department['name_ar'] : $department['name_en']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-check mt-4"><input class="form-check-input" type="checkbox" name="is_active" value="1" checked><?= e(__('executive.config.active')) ?></label></div>
  <div class="col-md-3 d-grid align-self-end"><button class="btn btn-primary" type="submit"><?= icon('plus') ?><?= e(__('executive.config.add_department')) ?></button></div>
</form>
