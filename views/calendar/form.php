<?php
/**
 * Add or correct a school calendar entry. These are the dates that no other
 * module owns: holidays, closures, events, notes. Everything else on the
 * calendar is edited in its own module.
 *
 * @var array<string,mixed>|null $event
 * @var list<array<string,mixed>> $classes
 * @var list<array<string,mixed>> $grades
 * @var list<string> $types
 * @var list<string> $audiences
 * @var string $today
 * @var string $preset
 */
use App\Middleware\CsrfMiddleware;

$isEdit = $event !== null;
$pageTitle = $isEdit ? __('calendar.edit') : __('calendar.new');
$activeNav = 'calendar';
$pageSubtitle = $isEdit ? __('calendar.edit_subtitle') : __('calendar.new_subtitle');
$formAction = $isEdit ? '/calendar/' . (int) $event['id'] : '/calendar';

$startsOn = $isEdit
    ? (string) $event['starts_on']
    : (preg_match('/^\d{4}-\d{2}-\d{2}$/', $preset) === 1 ? $preset : $today);
$endsOn = $isEdit && $event['ends_on'] !== null ? (string) $event['ends_on'] : '';

ob_start(); ?>
<a href="/calendar" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
  <?= icon('chevron-left', 'n-flip-rtl') ?>
  <span><?= e(__('calendar.title')) ?></span>
</a>
<?php
$pageActions = (string) ob_get_clean();
require dirname(__DIR__) . '/layout/start.php';
?>

<div class="alert alert-secondary d-flex gap-2 align-items-start" role="status">
  <?= icon('info-circle', 'n-icon-lg flex-shrink-0') ?>
  <div class="small"><?= e(__('calendar.form_note')) ?></div>
</div>

<form method="post" action="<?= e($formAction) ?>" class="n-form-panel">
  <?= CsrfMiddleware::field() ?>

  <h2 class="h6 mb-3"><?= e(__('calendar.details')) ?></h2>
  <div class="row g-3">
    <div class="col-md-6">
      <label class="form-label" for="calTitleEn"><?= e(__('calendar.title_en')) ?></label>
      <input type="text" id="calTitleEn" name="title_en" class="form-control" maxlength="180" required
             value="<?= e((string) ($event['title_en'] ?? '')) ?>">
    </div>
    <div class="col-md-6">
      <label class="form-label" for="calTitleAr"><?= e(__('calendar.title_ar')) ?></label>
      <input type="text" id="calTitleAr" name="title_ar" class="form-control" maxlength="180" required dir="rtl"
             value="<?= e((string) ($event['title_ar'] ?? '')) ?>">
    </div>

    <div class="col-md-4">
      <label class="form-label" for="calType"><?= e(__('calendar.type')) ?></label>
      <select id="calType" name="event_type" class="form-select">
        <?php foreach ($types as $type): ?>
          <option value="<?= e($type) ?>" <?= (string) ($event['event_type'] ?? 'event') === $type ? 'selected' : '' ?>>
            <?= e(__('calendar.type_' . $type)) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4">
      <label class="form-label" for="calAudience"><?= e(__('calendar.audience')) ?></label>
      <select id="calAudience" name="audience" class="form-select">
        <?php foreach ($audiences as $audience): ?>
          <option value="<?= e($audience) ?>" <?= (string) ($event['audience'] ?? 'all') === $audience ? 'selected' : '' ?>>
            <?= e(__('calendar.audience_' . $audience)) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4">
      <label class="form-label" for="calClass"><?= e(__('classes.class')) ?></label>
      <select id="calClass" name="class_id" class="form-select">
        <option value=""><?= e(__('calendar.class_any')) ?></option>
        <?php foreach ($classes as $class): ?>
          <option value="<?= (int) $class['id'] ?>" <?= (int) ($event['class_id'] ?? 0) === (int) $class['id'] ? 'selected' : '' ?>>
            <?= e((string) $class['name']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-4">
      <label class="form-label" for="calGrade"><?= e(__('calendar.grade')) ?></label>
      <select id="calGrade" name="grade_id" class="form-select">
        <option value=""><?= e(__('calendar.grade_any')) ?></option>
        <?php foreach ($grades as $grade): ?>
          <option value="<?= (int) $grade['id'] ?>" <?= (int) ($event['grade_id'] ?? 0) === (int) $grade['id'] ? 'selected' : '' ?>>
            <?= e(currentLocale() === 'ar' ? (string) $grade['name_ar'] : (string) $grade['name_en']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4">
      <label class="form-label" for="calStarts"><?= e(__('calendar.starts_on')) ?></label>
      <input type="date" id="calStarts" name="starts_on" class="form-control" required value="<?= e($startsOn) ?>">
    </div>
    <div class="col-md-4">
      <label class="form-label" for="calEnds"><?= e(__('calendar.ends_on')) ?></label>
      <input type="date" id="calEnds" name="ends_on" class="form-control" value="<?= e($endsOn) ?>">
      <div class="form-text"><?= e(__('calendar.ends_on_hint')) ?></div>
    </div>

    <div class="col-12">
      <div class="form-check">
        <input class="form-check-input" type="checkbox" id="calAllDay" name="all_day" value="1"
               <?= !$isEdit || (int) ($event['all_day'] ?? 1) === 1 ? 'checked' : '' ?>>
        <label class="form-check-label" for="calAllDay"><?= e(__('calendar.all_day')) ?></label>
      </div>
    </div>

    <div class="col-md-6">
      <label class="form-label" for="calDescEn"><?= e(__('calendar.description_en')) ?></label>
      <textarea id="calDescEn" name="description_en" class="form-control" rows="3" maxlength="2000"><?= e((string) ($event['description_en'] ?? '')) ?></textarea>
    </div>
    <div class="col-md-6">
      <label class="form-label" for="calDescAr"><?= e(__('calendar.description_ar')) ?></label>
      <textarea id="calDescAr" name="description_ar" class="form-control" rows="3" maxlength="2000" dir="rtl"><?= e((string) ($event['description_ar'] ?? '')) ?></textarea>
    </div>
  </div>

  <div class="d-flex flex-wrap gap-2 mt-4">
    <button type="submit" class="btn btn-primary"><?= icon('check') ?><?= e($isEdit ? __('common.save_changes') : __('calendar.create')) ?></button>
    <a href="/calendar" class="btn btn-light"><?= e(__('common.cancel')) ?></a>
  </div>
</form>

<?php if ($isEdit): ?>
  <form method="post" action="/calendar/<?= (int) $event['id'] ?>/delete" class="mt-3 no-print"
        data-confirm="<?= e(__('calendar.confirm_delete')) ?>">
    <?= CsrfMiddleware::field() ?>
    <button type="submit" class="btn btn-sm btn-outline-danger"><?= icon('trash') ?><?= e(__('calendar.delete')) ?></button>
  </form>
<?php endif; ?>

<?php require dirname(__DIR__) . '/layout/end.php'; ?>
