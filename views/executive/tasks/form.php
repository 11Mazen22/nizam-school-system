<?php
/** @var array $departments @var array $members */
use App\Middleware\CsrfMiddleware;
$pageTitle = __('executive.tasks.new');
$activeNav = 'executive-tasks';
ob_start(); ?><p class="n-hero-sub"><?= e(__('executive.tasks.form_subtitle')) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layout/start.php'; ?>

<div class="n-form-card-powerful">
  <div class="n-form-card-header"><span class="n-form-card-icon"><?= icon('plus') ?></span><div><h2 class="n-form-card-title"><?= e(__('executive.tasks.new')) ?></h2><p class="n-form-card-subtitle"><?= e(__('executive.tasks.form_subtitle')) ?></p></div></div>
  <form method="post" action="/executive/tasks" class="n-form-powerful" data-unsaved-guard data-loading-submit>
    <?= CsrfMiddleware::field() ?>
    <div class="row g-3">
      <div class="col-12"><label class="form-label" for="title"><?= e(__('executive.tasks.title')) ?></label><input class="form-control" id="title" name="title" maxlength="200" required value="<?= e((string) ($_POST['title'] ?? '')) ?>"></div>
      <div class="col-12"><label class="form-label" for="description"><?= e(__('executive.description')) ?></label><textarea class="form-control" id="description" name="description" rows="5"><?= e((string) ($_POST['description'] ?? '')) ?></textarea></div>
      <div class="col-md-4"><label class="form-label" for="priority"><?= e(__('executive.priority')) ?></label><select class="form-select" id="priority" name="priority"><?php foreach (['normal','high','urgent','critical','low'] as $p): ?><option value="<?= e($p) ?>"><?= e(__('executive.priority.' . $p)) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-4"><label class="form-label" for="department_id"><?= e(__('executive.department')) ?></label><select class="form-select" id="department_id" name="department_id"><option value=""><?= e(__('executive.none')) ?></option><?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"><?= e(currentLocale() === 'ar' ? $d['name_ar'] : $d['name_en']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-4"><label class="form-label" for="assignee_membership_id"><?= e(__('executive.assignee')) ?></label><select class="form-select" id="assignee_membership_id" name="assignee_membership_id"><option value=""><?= e(__('executive.unassigned')) ?></option><?php foreach ($members as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['person_name']) ?> — <?= e(currentLocale() === 'ar' ? $m['position_name_ar'] : $m['position_name_en']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6"><label class="form-label" for="start_on"><?= e(__('executive.start_date')) ?></label><input class="form-control" type="date" id="start_on" name="start_on" value="<?= e((string) ($_POST['start_on'] ?? date('Y-m-d'))) ?>"></div>
      <div class="col-md-6"><label class="form-label" for="due_on"><?= e(__('executive.due')) ?></label><input class="form-control" type="date" id="due_on" name="due_on" value="<?= e((string) ($_POST['due_on'] ?? '')) ?>"></div>
    </div>
    <div class="n-form-actions"><a class="btn btn-secondary" href="/executive/tasks"><?= e(__('common.cancel')) ?></a><button class="btn btn-primary" type="submit"><?= icon('check') ?><?= e(__('common.save')) ?></button></div>
  </form>
</div>

<?php require dirname(__DIR__, 2) . '/layout/end.php'; ?>
