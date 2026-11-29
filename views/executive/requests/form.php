<?php
/** @var array $departments @var array $categories */
use App\Middleware\CsrfMiddleware;
$pageTitle = __('executive.requests.new');
$activeNav = 'executive-requests';
ob_start(); ?><p class="n-hero-sub"><?= e(__('executive.requests.form_subtitle')) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layout/start.php'; ?>

<div class="n-form-card-powerful">
  <div class="n-form-card-header"><span class="n-form-card-icon"><?= icon('inbox') ?></span><div><h2 class="n-form-card-title"><?= e(__('executive.requests.new')) ?></h2><p class="n-form-card-subtitle"><?= e(__('executive.requests.form_subtitle')) ?></p></div></div>
  <form method="post" action="/executive/requests" class="n-form-powerful" data-unsaved-guard data-loading-submit>
    <?= CsrfMiddleware::field() ?>
    <div class="row g-3">
      <div class="col-md-8"><label class="form-label" for="subject"><?= e(__('executive.requests.subject')) ?></label><input class="form-control" id="subject" name="subject" maxlength="200" required></div>
      <div class="col-md-4"><label class="form-label" for="category"><?= e(__('executive.requests.category')) ?></label><select class="form-select" id="category" name="category"><?php foreach ($categories as $c): ?><option value="<?= e($c) ?>"><?= e(__('executive.request_category.' . $c)) ?></option><?php endforeach; ?></select></div>
      <div class="col-12"><label class="form-label" for="description"><?= e(__('executive.description')) ?></label><textarea class="form-control" id="description" name="description" rows="5"></textarea></div>
      <div class="col-md-4"><label class="form-label" for="department_id"><?= e(__('executive.department')) ?></label><select class="form-select" id="department_id" name="department_id"><option value=""><?= e(__('executive.none')) ?></option><?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"><?= e(currentLocale() === 'ar' ? $d['name_ar'] : $d['name_en']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-4"><label class="form-label" for="priority"><?= e(__('executive.priority')) ?></label><select class="form-select" id="priority" name="priority"><?php foreach (['normal','high','urgent','low'] as $p): ?><option value="<?= e($p) ?>"><?= e(__('executive.priority.' . $p)) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-4"><label class="form-label" for="due_on"><?= e(__('executive.due')) ?></label><input class="form-control" type="date" id="due_on" name="due_on"></div>
    </div>
    <div class="n-form-actions"><a class="btn btn-secondary" href="/executive/requests"><?= e(__('common.cancel')) ?></a><button class="btn btn-primary" type="submit"><?= icon('check') ?><?= e(__('common.save')) ?></button></div>
  </form>
</div>

<?php require dirname(__DIR__, 2) . '/layout/end.php'; ?>
