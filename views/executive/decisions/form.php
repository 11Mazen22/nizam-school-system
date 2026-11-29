<?php
/** @var array $departments @var array $members @var ?int $meetingId */
use App\Middleware\CsrfMiddleware;
$pageTitle = __('executive.decisions.new');
$activeNav = 'executive-decisions';
ob_start(); ?><p class="n-hero-sub"><?= e(__('executive.decisions.form_subtitle')) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layout/start.php'; ?>

<div class="n-form-card-powerful">
  <div class="n-form-card-header"><span class="n-form-card-icon"><?= icon('shield-check') ?></span><div><h2 class="n-form-card-title"><?= e(__('executive.decisions.new')) ?></h2><p class="n-form-card-subtitle"><?= e(__('executive.decisions.form_subtitle')) ?></p></div></div>
  <form method="post" action="/executive/decisions" class="n-form-powerful" data-unsaved-guard data-loading-submit>
    <?= CsrfMiddleware::field() ?>
    <?php if ($meetingId !== null): ?><input type="hidden" name="source_meeting_id" value="<?= (int) $meetingId ?>"><?php endif; ?>
    <div class="row g-3">
      <div class="col-12"><label class="form-label" for="subject"><?= e(__('executive.decisions.subject')) ?></label><input class="form-control" id="subject" name="subject" maxlength="200" required value="<?= e((string) ($_POST['subject'] ?? '')) ?>"></div>
      <div class="col-12"><label class="form-label" for="body"><?= e(__('executive.decisions.body')) ?></label><textarea class="form-control" id="body" name="body" rows="8" required><?= e((string) ($_POST['body'] ?? '')) ?></textarea></div>
      <div class="col-md-6"><label class="form-label" for="department_id"><?= e(__('executive.department')) ?></label><select class="form-select" id="department_id" name="department_id"><option value=""><?= e(__('executive.none')) ?></option><?php foreach ($departments as $d): ?><option value="<?= (int) $d['id'] ?>"><?= e(currentLocale() === 'ar' ? $d['name_ar'] : $d['name_en']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6"><label class="form-label" for="owner_membership_id"><?= e(__('executive.owner')) ?></label><select class="form-select" id="owner_membership_id" name="owner_membership_id"><option value=""><?= e(__('executive.unassigned')) ?></option><?php foreach ($members as $m): ?><option value="<?= (int) $m['id'] ?>"><?= e($m['person_name']) ?> — <?= e(currentLocale() === 'ar' ? $m['position_name_ar'] : $m['position_name_en']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6"><label class="form-label" for="effective_on"><?= e(__('executive.decisions.effective_on')) ?></label><input class="form-control" type="date" id="effective_on" name="effective_on" value="<?= e((string) ($_POST['effective_on'] ?? '')) ?>"></div>
      <div class="col-md-6"><label class="form-label" for="due_on"><?= e(__('executive.decisions.implementation_deadline')) ?></label><input class="form-control" type="date" id="due_on" name="due_on" value="<?= e((string) ($_POST['due_on'] ?? '')) ?>"></div>
    </div>
    <p class="small text-muted mt-3 mb-0"><?= e(__('executive.decisions.draft_note')) ?></p>
    <div class="n-form-actions"><a class="btn btn-secondary" href="/executive/decisions"><?= e(__('common.cancel')) ?></a><button class="btn btn-primary" type="submit"><?= icon('check') ?><?= e(__('common.save')) ?></button></div>
  </form>
</div>

<?php require dirname(__DIR__, 2) . '/layout/end.php'; ?>
