<?php
/**
 * Shared "add/define position" form.
 *
 * @var bool $setup when true the form returns to the guided setup wizard
 */
use App\Middleware\CsrfMiddleware;

$setup = $setup ?? false;
?>
<form method="post" action="/executive/configuration/positions" class="row g-2 mt-2">
  <?= CsrfMiddleware::field() ?>
  <?php if ($setup): ?><input type="hidden" name="redirect" value="setup"><?php endif; ?>
  <div class="col-md-4"><label class="form-label" for="new-p-en"><?= e(__('executive.config.name_en')) ?></label><input class="form-control" id="new-p-en" name="name_en" required></div>
  <div class="col-md-4"><label class="form-label" for="new-p-ar"><?= e(__('executive.config.name_ar')) ?></label><input class="form-control" id="new-p-ar" name="name_ar" required></div>
  <div class="col-md-2"><label class="form-label" for="new-p-code"><?= e(__('executive.config.code')) ?></label><input class="form-control" id="new-p-code" name="code" required pattern="[a-z][a-z0-9_]{1,39}" placeholder="new_role"></div>
  <div class="col-md-2"><label class="form-label" for="new-p-rank"><?= e(__('executive.config.rank')) ?></label><input class="form-control" type="number" id="new-p-rank" name="rank" value="100" min="1" max="999"></div>
  <div class="col-md-6"><label class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" checked><?= e(__('executive.config.active')) ?></label><label class="form-check"><input class="form-check-input" type="checkbox" name="is_executive" value="1" checked><?= e(__('executive.config.executive')) ?></label></div>
  <div class="col-md-6 d-grid align-self-end"><button class="btn btn-primary" type="submit"><?= icon('plus') ?><?= e(__('executive.config.add_position')) ?></button></div>
</form>
