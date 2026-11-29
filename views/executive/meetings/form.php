<?php
/** @var array $members */
use App\Middleware\CsrfMiddleware;
$pageTitle = __('executive.meetings.new');
$activeNav = 'executive-meetings';
ob_start(); ?><p class="n-hero-sub"><?= e(__('executive.meetings.form_subtitle')) ?></p><?php $pageSubtitleHtml = (string) ob_get_clean();
require dirname(__DIR__, 2) . '/layout/start.php'; ?>

<div class="n-form-card-powerful">
  <div class="n-form-card-header"><span class="n-form-card-icon"><?= icon('calendar') ?></span><div><h2 class="n-form-card-title"><?= e(__('executive.meetings.new')) ?></h2><p class="n-form-card-subtitle"><?= e(__('executive.meetings.form_subtitle')) ?></p></div></div>
  <form method="post" action="/executive/meetings" class="n-form-powerful" data-unsaved-guard data-loading-submit>
    <?= CsrfMiddleware::field() ?>
    <div class="row g-3">
      <div class="col-md-8"><label class="form-label" for="title"><?= e(__('executive.meetings.title')) ?></label><input class="form-control" id="title" name="title" maxlength="200" required></div>
      <div class="col-md-4"><label class="form-label" for="type"><?= e(__('executive.meetings.type')) ?></label><select class="form-select" id="type" name="type"><?php foreach (['executive','departmental','emergency','review','other'] as $t): ?><option value="<?= e($t) ?>"><?= e(__('executive.meeting_type.' . $t)) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6"><label class="form-label" for="scheduled_at"><?= e(__('executive.meetings.when')) ?></label><input class="form-control" type="datetime-local" id="scheduled_at" name="scheduled_at" required></div>
      <div class="col-md-6"><label class="form-label" for="location"><?= e(__('executive.meetings.location')) ?></label><input class="form-control" id="location" name="location" maxlength="150"></div>
      <div class="col-12"><label class="form-label" for="purpose"><?= e(__('executive.meetings.purpose')) ?></label><textarea class="form-control" id="purpose" name="purpose" rows="3"></textarea></div>
      <div class="col-12">
        <fieldset><legend class="form-label"><?= e(__('executive.meetings.attendees')) ?></legend>
          <?php if ($members === []): ?><p class="text-muted"><?= e(__('executive.meetings.no_members')) ?></p><?php else: ?>
            <div class="row row-cols-1 row-cols-md-2 g-2">
              <?php foreach ($members as $m): ?>
                <div class="col"><label class="form-check border rounded p-2 ps-4"><input class="form-check-input" type="checkbox" name="attendees[]" value="<?= (int) $m['id'] ?>"><span class="form-check-label"><?= e($m['person_name']) ?><small class="d-block text-muted"><?= e(currentLocale() === 'ar' ? $m['position_name_ar'] : $m['position_name_en']) ?></small></span></label></div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </fieldset>
      </div>
    </div>
    <div class="n-form-actions"><a class="btn btn-secondary" href="/executive/meetings"><?= e(__('common.cancel')) ?></a><button class="btn btn-primary" type="submit"><?= icon('check') ?><?= e(__('common.save')) ?></button></div>
  </form>
</div>

<?php require dirname(__DIR__, 2) . '/layout/end.php'; ?>
